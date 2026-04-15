<?php
/**
 * Content Analyzer Engine.
 * Parses raw post content and returns structured metrics.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Analyzer
 *
 * Responsible for:
 *  - Keyword density calculation
 *  - Word count
 *  - Heading structure validation (H1–H6)
 *  - Readability heuristic (average sentence length)
 */
class AI_SEO_Analyzer {

	/** Minimum recommended word count for a post. */
	const MIN_WORD_COUNT = 300;

	/** Ideal keyword density range (percentage). */
	const KW_DENSITY_MIN = 0.5;
	const KW_DENSITY_MAX = 2.5;

	/** Maximum average sentence length before flagging as hard to read. */
	const MAX_AVG_SENTENCE_LENGTH = 20;

	/**
	 * Analyze the given content against an optional primary keyword.
	 *
	 * Returns a structured array with metrics and issue/suggestion lists.
	 *
	 * @param string $content         Raw HTML or plain-text post content.
	 * @param string $primary_keyword The keyword to measure density for.
	 * @return array {
	 *     @type int    $word_count       Total word count.
	 *     @type float  $keyword_density  Density as a percentage (0–100).
	 *     @type array  $headings         Heading tag distribution.
	 *     @type float  $avg_sentence_len Average words per sentence.
	 *     @type array  $issues           List of detected SEO issues.
	 *     @type array  $suggestions      Actionable improvement tips.
	 * }
	 */
	public function analyze( string $content, string $primary_keyword = '' ): array {
		// Strip HTML for text-level analysis, preserving heading structure separately.
		$plain_text = wp_strip_all_tags( $content );
		$plain_text = html_entity_decode( $plain_text, ENT_QUOTES, 'UTF-8' );

		$word_count       = $this->get_word_count( $plain_text );
		$keyword_density  = $this->get_keyword_density( $plain_text, $primary_keyword );
		$headings         = $this->get_heading_structure( $content );
		$avg_sentence_len = $this->get_avg_sentence_length( $plain_text );

		[ $issues, $suggestions ] = $this->build_issues_and_suggestions(
			$word_count,
			$keyword_density,
			$headings,
			$avg_sentence_len,
			$primary_keyword
		);

		return [
			'word_count'       => $word_count,
			'keyword_density'  => round( $keyword_density, 2 ),
			'headings'         => $headings,
			'avg_sentence_len' => round( $avg_sentence_len, 1 ),
			'issues'           => $issues,
			'suggestions'      => $suggestions,
		];
	}

	/**
	 * Count the total number of words in a plain-text string.
	 *
	 * @param string $text Plain text.
	 * @return int
	 */
	public function get_word_count( string $text ): int {
		$text = trim( $text );
		if ( '' === $text ) {
			return 0;
		}
		// Split on any whitespace sequence.
		return count( preg_split( '/\s+/u', $text ) );
	}

	/**
	 * Calculate keyword density as a percentage of total words.
	 *
	 * @param string $text    Plain text.
	 * @param string $keyword Primary keyword (case-insensitive).
	 * @return float Density percentage (e.g., 1.5 = 1.5 %).
	 */
	public function get_keyword_density( string $text, string $keyword ): float {
		if ( '' === $keyword || '' === $text ) {
			return 0.0;
		}

		$word_count = $this->get_word_count( $text );
		if ( 0 === $word_count ) {
			return 0.0;
		}

		// Count whole-word occurrences, case-insensitive, Unicode-safe.
		$escaped = preg_quote( $keyword, '/' );
		$matches = [];
		preg_match_all( '/\b' . $escaped . '\b/iu', $text, $matches );
		$kw_count = count( $matches[0] );

		return ( $kw_count / $word_count ) * 100;
	}

	/**
	 * Extract heading tags (H1–H6) and their text content from HTML.
	 *
	 * @param string $content Raw HTML content.
	 * @return array Keys are h1–h6, values are arrays of heading text strings.
	 */
	public function get_heading_structure( string $content ): array {
		$headings = [ 'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [] ];

		for ( $i = 1; $i <= 6; $i++ ) {
			$tag = "h{$i}";
			if ( preg_match_all( "/<{$tag}[^>]*>(.*?)<\/{$tag}>/is", $content, $matches ) ) {
				// Strip inner HTML tags (e.g., <strong> inside <h2>).
				$headings[ $tag ] = array_map( 'wp_strip_all_tags', $matches[1] );
			}
		}

		return $headings;
	}

	/**
	 * Calculate the average number of words per sentence.
	 * Uses period, exclamation, and question mark as sentence boundaries.
	 *
	 * @param string $text Plain text.
	 * @return float
	 */
	public function get_avg_sentence_length( string $text ): float {
		if ( '' === $text ) {
			return 0.0;
		}

		// Split on sentence-ending punctuation followed by whitespace or end-of-string.
		$sentences = preg_split( '/[.!?]+\s*/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$sentences = array_filter( $sentences, static fn( $s ) => '' !== trim( $s ) );
		$count     = count( $sentences );

		if ( 0 === $count ) {
			return 0.0;
		}

		$total_words = array_reduce(
			$sentences,
			function ( int $carry, string $sentence ): int {
				return $carry + $this->get_word_count( $sentence );
			},
			0
		);

		return $total_words / $count;
	}

	/**
	 * Build human-readable issues and suggestions from metric data.
	 *
	 * @param int    $word_count       Total word count.
	 * @param float  $keyword_density  Keyword density %.
	 * @param array  $headings         Heading structure array.
	 * @param float  $avg_sentence_len Average sentence length.
	 * @param string $primary_keyword  The keyword being analyzed.
	 * @return array [ $issues[], $suggestions[] ]
	 */
	private function build_issues_and_suggestions(
		int $word_count,
		float $keyword_density,
		array $headings,
		float $avg_sentence_len,
		string $primary_keyword
	): array {
		$issues      = [];
		$suggestions = [];

		// ── Word count ────────────────────────────────────────────────────────────
		if ( $word_count < self::MIN_WORD_COUNT ) {
			$issues[]      = sprintf(
				/* translators: %d current word count */
				__( 'Content is too short (%d words). Aim for at least 300 words.', 'ai-seo-optimizer' ),
				$word_count
			);
			$suggestions[] = __( 'Expand your content with more detail, examples, or FAQs.', 'ai-seo-optimizer' );
		}

		// ── Keyword density ───────────────────────────────────────────────────────
		if ( '' !== $primary_keyword ) {
			if ( $keyword_density < self::KW_DENSITY_MIN ) {
				$issues[]      = sprintf(
					/* translators: 1: keyword, 2: density */
					__( 'Keyword "%1$s" density is too low (%.2f%%). Use it more naturally.', 'ai-seo-optimizer' ),
					esc_html( $primary_keyword ),
					$keyword_density
				);
				$suggestions[] = sprintf(
					/* translators: %s: keyword */
					__( 'Include "%s" in your introduction, subheadings, and conclusion.', 'ai-seo-optimizer' ),
					esc_html( $primary_keyword )
				);
			} elseif ( $keyword_density > self::KW_DENSITY_MAX ) {
				$issues[]      = sprintf(
					/* translators: 1: keyword, 2: density */
					__( 'Keyword "%1$s" density is too high (%.2f%%). This may be seen as keyword stuffing.', 'ai-seo-optimizer' ),
					esc_html( $primary_keyword ),
					$keyword_density
				);
				$suggestions[] = __( 'Reduce keyword repetition and use synonyms or related terms.', 'ai-seo-optimizer' );
			}
		}

		// ── H1 heading ───────────────────────────────────────────────────────────
		if ( empty( $headings['h1'] ) ) {
			$issues[]      = __( 'No H1 heading found. Every page should have exactly one H1.', 'ai-seo-optimizer' );
			$suggestions[] = __( 'Add an H1 heading that contains your primary keyword.', 'ai-seo-optimizer' );
		} elseif ( count( $headings['h1'] ) > 1 ) {
			$issues[]      = __( 'Multiple H1 headings detected. Use only one H1 per page.', 'ai-seo-optimizer' );
			$suggestions[] = __( 'Keep a single H1 and use H2–H3 for sub-sections.', 'ai-seo-optimizer' );
		}

		// ── H2 headings ──────────────────────────────────────────────────────────
		if ( empty( $headings['h2'] ) && $word_count >= self::MIN_WORD_COUNT ) {
			$issues[]      = __( 'No H2 subheadings found. Subheadings improve readability and SEO.', 'ai-seo-optimizer' );
			$suggestions[] = __( 'Break long content into sections using H2 headings.', 'ai-seo-optimizer' );
		}

		// ── Readability ───────────────────────────────────────────────────────────
		if ( $avg_sentence_len > self::MAX_AVG_SENTENCE_LENGTH ) {
			$issues[]      = sprintf(
				/* translators: %s average sentence length */
				__( 'Sentences are too long on average (%.1f words). Aim for under 20 words.', 'ai-seo-optimizer' ),
				$avg_sentence_len
			);
			$suggestions[] = __( 'Break long sentences into shorter ones to improve readability.', 'ai-seo-optimizer' );
		}

		return [ $issues, $suggestions ];
	}
}
