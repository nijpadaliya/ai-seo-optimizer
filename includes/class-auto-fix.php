<?php
/**
 * Auto-Fix Engine.
 * Provides programmatic fixes for common SEO issues.
 * All public methods are guarded by the AI_SEO_PRO_AUTO_FIX feature flag.
 * In the Lite (free) version the flag is false, so fixes are never applied.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Auto_Fix
 *
 * Available fixes (Pro-only when flag enabled):
 *  1. update_meta_description()   – saves a generated meta description to post meta.
 *  2. add_image_alt_text()        – updates alt text on images missing the attribute.
 *  3. prepare_internal_link_insertion() – returns modified content with links injected
 *                                         (Pro only, not applied automatically).
 */
class AI_SEO_Auto_Fix {

	/**
	 * Check whether the auto-fix feature is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return defined( 'AI_SEO_PRO_AUTO_FIX' ) && AI_SEO_PRO_AUTO_FIX === true;
	}

	/**
	 * Update (or create) the native AI SEO meta description for a post.
	 *
	 * In Pro mode this also attempts to write to Yoast / RankMath meta keys
	 * if those plugins are active, so the value is universally picked up.
	 *
	 * @param int    $post_id     WordPress post ID.
	 * @param string $description The new meta description text.
	 * @return array { success: bool, message: string }
	 */
	public function update_meta_description( int $post_id, string $description ): array {
		if ( ! $this->is_enabled() ) {
			return $this->pro_only_response( __FUNCTION__ );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return [ 'success' => false, 'message' => __( 'Permission denied.', 'ai-seo-optimizer' ) ];
		}

		$clean_desc = sanitize_textarea_field( $description );

		// Always write to our own meta key.
		update_post_meta( $post_id, '_ai_seo_meta_description', $clean_desc );

		// Also write to Yoast if active.
		if ( defined( 'WPSEO_VERSION' ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $clean_desc );
		}

		// Also write to RankMath if active.
		if ( class_exists( 'RankMath' ) ) {
			update_post_meta( $post_id, 'rank_math_description', $clean_desc );
		}

		return [
			'success' => true,
			'message' => __( 'Meta description updated successfully.', 'ai-seo-optimizer' ),
		];
	}

	/**
	 * Scan all images in a post's content and fill missing alt attributes.
	 *
	 * Uses WordPress attachment metadata where possible; falls back to the
	 * post title as a generic alt value.
	 *
	 * @param int $post_id WordPress post ID.
	 * @return array { success: bool, fixed_count: int, message: string }
	 */
	public function add_image_alt_text( int $post_id ): array {
		if ( ! $this->is_enabled() ) {
			return $this->pro_only_response( __FUNCTION__ );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return [ 'success' => false, 'fixed_count' => 0, 'message' => __( 'Permission denied.', 'ai-seo-optimizer' ) ];
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return [ 'success' => false, 'fixed_count' => 0, 'message' => __( 'Post not found.', 'ai-seo-optimizer' ) ];
		}

		$content   = $post->post_content;
		$fixed     = 0;

		// Match <img> tags with empty or absent alt attributes.
		$pattern = '/<img([^>]*?)alt\s*=\s*(["\'])\s*\2([^>]*?)>/i';
		$no_alt  = '/<img(?![^>]*\balt\s*=)([^>]*?)>/i';

		$content = preg_replace_callback(
			$pattern,
			function ( array $matches ) use ( &$fixed, $post ): string {
				$fixed++;
				$alt_text = $this->derive_alt_text( $matches[0], $post );
				// Replace the empty alt value.
				return preg_replace( '/alt\s*=\s*(["\'])\s*\1/i', 'alt="' . esc_attr( $alt_text ) . '"', $matches[0] );
			},
			$content
		);

		$content = preg_replace_callback(
			$no_alt,
			function ( array $matches ) use ( &$fixed, $post ): string {
				$fixed++;
				$alt_text = $this->derive_alt_text( $matches[0], $post );
				// Inject alt before the closing >.
				return rtrim( $matches[0], '>' ) . ' alt="' . esc_attr( $alt_text ) . '">';
			},
			$content
		);

		if ( $fixed > 0 ) {
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $content ] );
		}

		return [
			'success'     => true,
			'fixed_count' => $fixed,
			'message'     => sprintf(
				/* translators: %d number of images fixed */
				_n( 'Fixed %d image alt text.', 'Fixed %d image alt texts.', $fixed, 'ai-seo-optimizer' ),
				$fixed
			),
		];
	}

	/**
	 * Prepare content with internal links injected around keyword occurrences.
	 *
	 * IMPORTANT: This method RETURNS modified content — it does NOT save it.
	 * The caller is responsible for reviewing and saving (Pro UI shows a diff).
	 *
	 * @param string $content     Original post content.
	 * @param array  $suggestions Internal link suggestions from AI_SEO_Internal_Links.
	 * @return array { success: bool, content: string|null, links_added: int }
	 */
	public function prepare_internal_link_insertion( string $content, array $suggestions ): array {
		if ( ! $this->is_enabled() ) {
			return $this->pro_only_response( __FUNCTION__ );
		}

		if ( empty( $suggestions ) ) {
			return [ 'success' => true, 'content' => $content, 'links_added' => 0 ];
		}

		$modified  = $content;
		$added     = 0;

		foreach ( $suggestions as $suggestion ) {
			if ( $added >= 5 ) {
				break; // Cap at 5 auto-inserted links per post.
			}

			$keyword = ! empty( $suggestion['matching_words'] ) ? $suggestion['matching_words'][0] : '';
			$url     = $suggestion['url'] ?? '';
			$title   = $suggestion['title'] ?? '';

			if ( '' === $keyword || '' === $url ) {
				continue;
			}

			// Only inject into plain text nodes — avoid injecting inside existing links or HTML tags.
			$pattern     = '/(?<![<"\'])(\b' . preg_quote( $keyword, '/' ) . '\b)(?![^<]*>)(?![^<]*<\/a>)/iu';
			$replacement = '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $title ) . '">${1}</a>';

			$new_content = preg_replace( $pattern, $replacement, $modified, 1 ); // Replace first occurrence only.

			if ( $new_content !== $modified ) {
				$modified = $new_content;
				$added++;
			}
		}

		return [
			'success'    => true,
			'content'    => $modified,
			'links_added' => $added,
		];
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Derive a sensible alt text for an image tag.
	 * Tries attachment metadata → post title → generic fallback.
	 *
	 * @param string  $img_tag  Full <img> HTML tag.
	 * @param WP_Post $post     Parent post (used for title fallback).
	 * @return string
	 */
	private function derive_alt_text( string $img_tag, WP_Post $post ): string {
		// Try to extract wp-image-{id} class to get attachment.
		if ( preg_match( '/class=["\'][^"\']*wp-image-(\d+)/i', $img_tag, $m ) ) {
			$alt = get_post_meta( (int) $m[1], '_wp_attachment_image_alt', true );
			if ( ! empty( $alt ) ) {
				return (string) $alt;
			}
			$att_post = get_post( (int) $m[1] );
			if ( $att_post && '' !== $att_post->post_title ) {
				return $att_post->post_title;
			}
		}

		// Fall back to parent post title.
		return sanitize_text_field( $post->post_title );
	}

	/**
	 * Return a standardised "Pro only" response.
	 *
	 * @param string $method_name The method that was called.
	 * @return array
	 */
	private function pro_only_response( string $method_name ): array {
		return [
			'success' => false,
			'message' => sprintf(
				/* translators: %s method name */
				__( '"%s" is a Pro feature. Upgrade to AI SEO Optimizer Pro to enable auto-fix.', 'ai-seo-optimizer' ),
				esc_html( $method_name )
			),
		];
	}
}
