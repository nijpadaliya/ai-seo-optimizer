<?php
/**
 * Internal Link Suggestion Engine.
 * Matches post keywords to existing published posts and suggests relevant links.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Internal_Links
 *
 * Fetches published posts, scores them by keyword overlap with the current post,
 * and returns an ordered list of link suggestions.
 *
 * Results are cached via WordPress transients (10-minute TTL) to prevent
 * repeated database queries during editor usage.
 */
class AI_SEO_Internal_Links {

	/** Number of posts to fetch from DB in each query. Keep low to avoid memory spikes. */
	const QUERY_BATCH = 100;

	/** Maximum number of link suggestions to return. */
	const MAX_SUGGESTIONS = 10;

	/** Transient TTL in seconds (10 minutes). */
	const CACHE_TTL = 600;

	/**
	 * Return internal link suggestions for a given post.
	 *
	 * @param int    $current_post_id The post being edited (excluded from results).
	 * @param string $content         Post content to extract keywords from.
	 * @param string $primary_keyword User-supplied primary keyword.
	 * @return array Array of suggestion objects: { post_id, title, url, relevance_score, matching_words[] }
	 */
	public function get_suggestions( int $current_post_id, string $content, string $primary_keyword = '' ): array {
		$cache_key = "ai_seo_links_{$current_post_id}_" . md5( $primary_keyword . substr( $content, 0, 200 ) );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		// Extract meaningful keywords from content + primary keyword.
		$keywords = $this->extract_keywords( $content, $primary_keyword );

		if ( empty( $keywords ) ) {
			return [];
		}

		// Fetch candidate posts (paginated to keep memory usage low).
		$candidates = $this->get_candidate_posts( $current_post_id );

		// Score each candidate by keyword overlap.
		$scored = [];
		foreach ( $candidates as $post ) {
			$score   = $this->score_post( $post, $keywords );
			if ( $score > 0 ) {
				$scored[] = [
					'post_id'         => $post->ID,
					'title'           => esc_html( get_the_title( $post ) ),
					'url'             => esc_url( get_permalink( $post ) ),
					'relevance_score' => $score,
					'matching_words'  => $this->get_matching_words( $post, $keywords ),
				];
			}
		}

		// Sort by descending relevance score.
		usort( $scored, static fn( $a, $b ) => $b['relevance_score'] <=> $a['relevance_score'] );

		// Limit results.
		$suggestions = array_slice( $scored, 0, self::MAX_SUGGESTIONS );

		set_transient( $cache_key, $suggestions, self::CACHE_TTL );

		return $suggestions;
	}

	/**
	 * Extract a list of meaningful keywords from content.
	 *
	 * - Strips HTML and punctuation.
	 * - Removes English stop-words.
	 * - Returns unique, lowercase words of 4+ characters.
	 *
	 * @param string $content         Post content.
	 * @param string $primary_keyword User-supplied keyword (always included).
	 * @return string[]
	 */
	public function extract_keywords( string $content, string $primary_keyword = '' ): array {
		$stop_words = $this->get_stop_words();

		// Build text from primary keyword + content.
		$text = strtolower( $primary_keyword . ' ' . wp_strip_all_tags( $content ) );
		$text = preg_replace( '/[^a-z0-9\s]/u', ' ', $text );

		// Tokenise.
		$words = preg_split( '/\s+/', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );

		$keywords = [];
		foreach ( $words as $word ) {
			if ( strlen( $word ) >= 4 && ! isset( $stop_words[ $word ] ) ) {
				$keywords[ $word ] = true; // deduplicate via key.
			}
		}

		// Always keep primary keyword tokens, even if short.
		if ( '' !== $primary_keyword ) {
			$pk_words = preg_split( '/\s+/', strtolower( $primary_keyword ) );
			foreach ( $pk_words as $w ) {
				if ( '' !== $w ) {
					$keywords[ $w ] = true;
				}
			}
		}

		return array_keys( $keywords );
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Fetch published posts to use as link candidates.
	 * Excludes the current post and uses a lean query (IDs + titles only via SELECT).
	 *
	 * @param int $exclude_id Post ID to exclude.
	 * @return WP_Post[]
	 */
	private function get_candidate_posts( int $exclude_id ): array {
		$args = [
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'posts_per_page'         => self::QUERY_BATCH,
			'post__not_in'           => [ $exclude_id ],
			'no_found_rows'          => true,  // Skip COUNT(*) for performance.
			'update_post_term_cache' => false, // Don't need taxonomy data.
			'update_post_meta_cache' => false, // Don't need meta data.
		];

		$query = new WP_Query( $args );
		return $query->posts;
	}

	/**
	 * Score a post based on how many keywords appear in its title and content.
	 * Title matches are weighted 3× to simulate click-worthiness.
	 *
	 * @param WP_Post  $post     Candidate post.
	 * @param string[] $keywords Keywords to look for.
	 * @return int Relevance score.
	 */
	private function score_post( WP_Post $post, array $keywords ): int {
		$title_text   = strtolower( $post->post_title );
		$content_text = strtolower( wp_strip_all_tags( $post->post_content ) );
		$score        = 0;

		foreach ( $keywords as $kw ) {
			$in_title   = substr_count( $title_text, $kw );
			$in_content = substr_count( $content_text, $kw );
			$score += ( $in_title * 3 ) + $in_content;
		}

		return $score;
	}

	/**
	 * Find which keywords actually matched in the post title or content.
	 * Used for display purposes in the UI.
	 *
	 * @param WP_Post  $post     Candidate post.
	 * @param string[] $keywords Keyword list.
	 * @return string[] Matched keywords.
	 */
	private function get_matching_words( WP_Post $post, array $keywords ): array {
		$haystack = strtolower( $post->post_title . ' ' . wp_strip_all_tags( $post->post_content ) );
		$matches  = [];

		foreach ( $keywords as $kw ) {
			if ( false !== strpos( $haystack, $kw ) ) {
				$matches[] = $kw;
				if ( count( $matches ) >= 5 ) {
					break; // Show at most 5 matching words.
				}
			}
		}

		return $matches;
	}

	/**
	 * Returns a hash-map of common English stop-words for fast O(1) lookup.
	 *
	 * @return array<string, true>
	 */
	private function get_stop_words(): array {
		$words = [
			'about', 'above', 'after', 'again', 'against', 'also', 'always', 'another',
			'been', 'before', 'being', 'below', 'between', 'both', 'cannot', 'could',
			'does', 'doing', 'down', 'during', 'each', 'even', 'ever', 'every', 'from',
			'further', 'have', 'having', 'here', 'himself', 'however', 'into', 'itself',
			'just', 'keep', 'know', 'like', 'made', 'make', 'many', 'more', 'most',
			'much', 'must', 'need', 'next', 'once', 'only', 'open', 'other', 'over',
			'same', 'should', 'since', 'some', 'such', 'than', 'that', 'their', 'them',
			'then', 'there', 'these', 'they', 'this', 'those', 'through', 'time', 'under',
			'until', 'very', 'want', 'well', 'were', 'what', 'when', 'where', 'which',
			'while', 'will', 'with', 'would', 'your',
		];

		return array_fill_keys( $words, true );
	}
}
