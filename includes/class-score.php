<?php
/**
 * SEO Score Engine.
 * Generates a 0–100 score with weighted breakdown from analysis data and post meta.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Score
 *
 * Scoring weights (sum = 100 points):
 *  - Keyword usage  : 25 pts
 *  - Headings       : 20 pts
 *  - Meta tags      : 25 pts
 *  - Content length : 20 pts
 *  - Readability    : 10 pts
 */
class AI_SEO_Score {

	// ── Weight constants ──────────────────────────────────────────────────────
	const WEIGHT_KEYWORD     = 25;
	const WEIGHT_HEADINGS    = 20;
	const WEIGHT_META        = 25;
	const WEIGHT_CONTENT_LEN = 20;
	const WEIGHT_READABILITY = 10;

	/**
	 * Calculate the overall SEO score and return a detailed breakdown.
	 *
	 * @param array    $analysis        Output from AI_SEO_Analyzer::analyze().
	 * @param int      $post_id         WordPress post ID (used to read meta).
	 * @param string   $primary_keyword Primary keyword entered by user.
	 * @return array {
	 *     @type int   $total     Final score (0–100).
	 *     @type array $breakdown Per-category scores and max values.
	 *     @type string $grade    Letter grade (A–F).
	 * }
	 */
	public function calculate( array $analysis, int $post_id, string $primary_keyword = '' ): array {
		$breakdown = [
			'keyword'     => $this->score_keyword( $analysis, $primary_keyword ),
			'headings'    => $this->score_headings( $analysis ),
			'meta'        => $this->score_meta( $post_id, $primary_keyword ),
			'content_len' => $this->score_content_length( $analysis ),
			'readability' => $this->score_readability( $analysis ),
		];

		$total = array_sum( array_column( $breakdown, 'score' ) );
		$total = min( 100, max( 0, (int) $total ) );

		return [
			'total'     => $total,
			'breakdown' => $breakdown,
			'grade'     => $this->get_grade( $total ),
		];
	}

	// ── Per-category scoring methods ──────────────────────────────────────────

	/**
	 * Score keyword usage (density + presence in H1).
	 *
	 * @param array  $analysis        Analyzer output.
	 * @param string $primary_keyword Primary keyword.
	 * @return array { score, max, label }
	 */
	private function score_keyword( array $analysis, string $primary_keyword ): array {
		$score = 0;
		$max   = self::WEIGHT_KEYWORD;

		if ( '' === $primary_keyword ) {
			// No keyword set — award half marks to avoid penalising blank setups.
			return [ 'score' => (int) ( $max / 2 ), 'max' => $max, 'label' => 'Keyword Usage' ];
		}

		$density = $analysis['keyword_density'];

		// Full marks for density in the ideal 0.5–2.5 % range.
		if ( $density >= 0.5 && $density <= 2.5 ) {
			$score += (int) ( $max * 0.7 ); // 17-18 pts
		} elseif ( $density > 0 ) {
			$score += (int) ( $max * 0.3 ); // 7-8 pts — present but not ideal
		}

		// Bonus: keyword appears in H1.
		$h1_text = implode( ' ', $analysis['headings']['h1'] ?? [] );
		if ( '' !== $h1_text && false !== stripos( $h1_text, $primary_keyword ) ) {
			$score += (int) ( $max * 0.3 ); // 7-8 pts
		}

		return [ 'score' => min( $max, $score ), 'max' => $max, 'label' => 'Keyword Usage' ];
	}

	/**
	 * Score heading structure (H1 presence, H2 usage, hierarchy).
	 *
	 * @param array $analysis Analyzer output.
	 * @return array { score, max, label }
	 */
	private function score_headings( array $analysis ): array {
		$score    = 0;
		$max      = self::WEIGHT_HEADINGS;
		$headings = $analysis['headings'];

		$h1_count = count( $headings['h1'] ?? [] );
		$h2_count = count( $headings['h2'] ?? [] );

		// Exactly one H1 = full H1 points.
		if ( 1 === $h1_count ) {
			$score += (int) ( $max * 0.5 ); // 10 pts
		} elseif ( $h1_count > 1 ) {
			$score += (int) ( $max * 0.2 ); // deduct for multiple H1s
		}

		// At least two H2s = good sub-structure.
		if ( $h2_count >= 2 ) {
			$score += (int) ( $max * 0.5 ); // 10 pts
		} elseif ( 1 === $h2_count ) {
			$score += (int) ( $max * 0.25 ); // 5 pts
		}

		return [ 'score' => min( $max, $score ), 'max' => $max, 'label' => 'Heading Structure' ];
	}

	/**
	 * Score meta tags: title and description presence + keyword inclusion.
	 *
	 * Reads Yoast / RankMath / native WordPress SEO meta if available,
	 * falling back to the post title and excerpt.
	 *
	 * @param int    $post_id         WordPress post ID.
	 * @param string $primary_keyword Primary keyword.
	 * @return array { score, max, label }
	 */
	private function score_meta( int $post_id, string $primary_keyword ): array {
		$score = 0;
		$max   = self::WEIGHT_META;

		// ── Meta title ────────────────────────────────────────────────────────
		$meta_title = $this->get_meta_title( $post_id );
		if ( '' !== $meta_title ) {
			$score += (int) ( $max * 0.3 ); // 7-8 pts — title present
			if ( '' !== $primary_keyword && false !== stripos( $meta_title, $primary_keyword ) ) {
				$score += (int) ( $max * 0.2 ); // 5 pts — keyword in title
			}
		}

		// ── Meta description ─────────────────────────────────────────────────
		$meta_desc = $this->get_meta_description( $post_id );
		if ( '' !== $meta_desc ) {
			$score += (int) ( $max * 0.3 ); // 7-8 pts — description present
			// Bonus for ideal length (50–160 chars).
			$len = strlen( $meta_desc );
			if ( $len >= 50 && $len <= 160 ) {
				$score += (int) ( $max * 0.1 ); // 2-3 pts
			}
			if ( '' !== $primary_keyword && false !== stripos( $meta_desc, $primary_keyword ) ) {
				$score += (int) ( $max * 0.1 ); // 2-3 pts — keyword in description
			}
		}

		return [ 'score' => min( $max, $score ), 'max' => $max, 'label' => 'Meta Tags' ];
	}

	/**
	 * Score content length: rewards long-form content up to 1500+ words.
	 *
	 * @param array $analysis Analyzer output.
	 * @return array { score, max, label }
	 */
	private function score_content_length( array $analysis ): array {
		$max        = self::WEIGHT_CONTENT_LEN;
		$word_count = $analysis['word_count'];

		// Graduated scale: 0–300 = 0 pts, 300–600 = 8 pts, 600–900 = 14, 900–1200 = 18, 1200+ = 20.
		if ( $word_count < 300 ) {
			$score = 0;
		} elseif ( $word_count < 600 ) {
			$score = (int) ( $max * 0.4 );
		} elseif ( $word_count < 900 ) {
			$score = (int) ( $max * 0.7 );
		} elseif ( $word_count < 1200 ) {
			$score = (int) ( $max * 0.9 );
		} else {
			$score = $max;
		}

		return [ 'score' => $score, 'max' => $max, 'label' => 'Content Length' ];
	}

	/**
	 * Score readability using average sentence length.
	 *
	 * @param array $analysis Analyzer output.
	 * @return array { score, max, label }
	 */
	private function score_readability( array $analysis ): array {
		$max = self::WEIGHT_READABILITY;
		$avg = $analysis['avg_sentence_len'];

		if ( $avg <= 0 ) {
			return [ 'score' => 0, 'max' => $max, 'label' => 'Readability' ];
		}

		// Ideal <= 15 words/sentence = full marks; > 25 = 0 marks.
		if ( $avg <= 15 ) {
			$score = $max;
		} elseif ( $avg <= 20 ) {
			$score = (int) ( $max * 0.7 );
		} elseif ( $avg <= 25 ) {
			$score = (int) ( $max * 0.4 );
		} else {
			$score = 0;
		}

		return [ 'score' => $score, 'max' => $max, 'label' => 'Readability' ];
	}

	// ── Helper: meta data readers ─────────────────────────────────────────────

	/**
	 * Retrieve the SEO meta title for a post.
	 * Checks Yoast, RankMath, and falls back to the post title.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function get_meta_title( int $post_id ): string {
		// Yoast SEO.
		$title = get_post_meta( $post_id, '_yoast_wpseo_title', true );
		if ( ! empty( $title ) ) {
			return (string) $title;
		}
		// RankMath.
		$title = get_post_meta( $post_id, 'rank_math_title', true );
		if ( ! empty( $title ) ) {
			return (string) $title;
		}
		// Native WP title.
		$post = get_post( $post_id );
		return $post ? get_the_title( $post ) : '';
	}

	/**
	 * Retrieve the SEO meta description for a post.
	 * Checks Yoast, RankMath, and falls back to the excerpt.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_meta_description( int $post_id ): string {
		// Yoast SEO.
		$desc = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
		if ( ! empty( $desc ) ) {
			return (string) $desc;
		}
		// RankMath.
		$desc = get_post_meta( $post_id, 'rank_math_description', true );
		if ( ! empty( $desc ) ) {
			return (string) $desc;
		}
		// AI SEO native.
		$desc = get_post_meta( $post_id, '_ai_seo_meta_description', true );
		if ( ! empty( $desc ) ) {
			return (string) $desc;
		}
		// Excerpt fallback.
		$post = get_post( $post_id );
		return $post ? wp_trim_words( $post->post_excerpt ?: $post->post_content, 30 ) : '';
	}

	// ── Grade helper ─────────────────────────────────────────────────────────

	/**
	 * Convert a numeric score to a letter grade.
	 *
	 * @param int $score 0–100.
	 * @return string A, B, C, D, or F.
	 */
	public function get_grade( int $score ): string {
		if ( $score >= 90 ) {
			return 'A';
		}
		if ( $score >= 75 ) {
			return 'B';
		}
		if ( $score >= 60 ) {
			return 'C';
		}
		if ( $score >= 40 ) {
			return 'D';
		}
		return 'F';
	}
}
