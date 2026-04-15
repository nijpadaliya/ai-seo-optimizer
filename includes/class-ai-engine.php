<?php
/**
 * AI Suggestion Engine.
 * Wraps the OpenAI Chat Completions API with request throttling.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_AI_Engine
 *
 * Provides three AI-powered helpers:
 *  1. generate_meta_description() – concise, keyword-rich meta description.
 *  2. suggest_headings()          – improved H1/H2 alternatives.
 *  3. suggest_content_improvements() – bullet-point editorial tips.
 *
 * Rate limiting: 3 requests per user per calendar day, stored in wp_ai_seo_usage.
 */
class AI_SEO_AI_Engine {

	/** Daily request cap per user (free tier). */
	const DAILY_LIMIT = 3;

	/** OpenAI endpoint. */
	const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

	/** Model to use — swap for gpt-4o if desired. */
	const MODEL = 'gpt-3.5-turbo';

	/** Maximum tokens returned per completion. */
	const MAX_TOKENS = 350;

	/** @var string OpenAI API key from plugin settings. */
	private string $api_key;

	/**
	 * Constructor — loads the API key from wp_options.
	 */
	public function __construct() {
		$this->api_key = (string) get_option( 'ai_seo_openai_key', '' );
	}

	// ── Public generation methods ─────────────────────────────────────────────

	/**
	 * Generate a meta description for the given post content.
	 *
	 * @param string $content         Post content (plain text preferred).
	 * @param string $primary_keyword Primary keyword to include.
	 * @param int    $user_id         Current user ID for rate-limiting.
	 * @return array { success: bool, data: string|null, error: string|null }
	 */
	public function generate_meta_description( string $content, string $primary_keyword, int $user_id ): array {
		$throttle = $this->check_and_increment_usage( $user_id );
		if ( ! $throttle['allowed'] ) {
			return $this->error_response( $throttle['message'] );
		}

		$prompt = sprintf(
			'Write a concise, compelling meta description (max 155 characters) for the following content. ' .
			'Include the keyword "%s" naturally. Content: %s',
			sanitize_text_field( $primary_keyword ),
			$this->truncate_content( $content, 800 )
		);

		return $this->call_openai( $prompt );
	}

	/**
	 * Suggest improved heading alternatives.
	 *
	 * @param string $content         Post content.
	 * @param string $primary_keyword Primary keyword.
	 * @param int    $user_id         Current user ID.
	 * @return array { success: bool, data: string|null, error: string|null }
	 */
	public function suggest_headings( string $content, string $primary_keyword, int $user_id ): array {
		$throttle = $this->check_and_increment_usage( $user_id );
		if ( ! $throttle['allowed'] ) {
			return $this->error_response( $throttle['message'] );
		}

		$prompt = sprintf(
			'Suggest one improved H1 heading and three H2 subheadings for the following content. ' .
			'Include the keyword "%s" in the H1. Return them as a numbered list. Content: %s',
			sanitize_text_field( $primary_keyword ),
			$this->truncate_content( $content, 800 )
		);

		return $this->call_openai( $prompt );
	}

	/**
	 * Provide short content improvement suggestions.
	 *
	 * @param string $content         Post content.
	 * @param array  $issues          Issues array from analyzer.
	 * @param int    $user_id         Current user ID.
	 * @return array { success: bool, data: string|null, error: string|null }
	 */
	public function suggest_content_improvements( string $content, array $issues, int $user_id ): array {
		$throttle = $this->check_and_increment_usage( $user_id );
		if ( ! $throttle['allowed'] ) {
			return $this->error_response( $throttle['message'] );
		}

		$issues_text = implode( '; ', array_map( 'sanitize_text_field', $issues ) );

		$prompt = sprintf(
			'Given these SEO issues: [%s] — provide 3 concise, actionable content improvements ' .
			'for the following post. Be specific and practical. Content: %s',
			$issues_text,
			$this->truncate_content( $content, 600 )
		);

		return $this->call_openai( $prompt );
	}

	// ── Usage / rate-limiting ────────────────────────────────────────────────

	/**
	 * Check whether the user is within the daily limit and, if so, increment their count.
	 * Uses a single upsert to keep DB round-trips to one per call.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array { allowed: bool, remaining: int, message: string }
	 */
	public function check_and_increment_usage( int $user_id ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'ai_seo_usage';
		$today = current_time( 'Y-m-d' );

		// Read current row.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT request_count, last_request_date FROM {$table} WHERE user_id = %d",
			$user_id
		) );

		if ( $row ) {
			// Reset count if it's a new day.
			$count = ( $row->last_request_date !== $today ) ? 0 : (int) $row->request_count;
		} else {
			$count = 0;
		}

		if ( $count >= self::DAILY_LIMIT ) {
			return [
				'allowed'   => false,
				'remaining' => 0,
				'message'   => sprintf(
					/* translators: %d daily limit */
					__( 'Daily AI limit reached (%d requests/day). Try again tomorrow.', 'ai-seo-optimizer' ),
					self::DAILY_LIMIT
				),
			];
		}

		// Upsert: insert new row or update existing.
		$wpdb->replace(
			$table,
			[
				'user_id'           => $user_id,
				'request_count'     => $count + 1,
				'last_request_date' => $today,
			],
			[ '%d', '%d', '%s' ]
		);

		return [
			'allowed'   => true,
			'remaining' => self::DAILY_LIMIT - ( $count + 1 ),
			'message'   => '',
		];
	}

	/**
	 * Return remaining requests for a user today (read-only, no side effects).
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int
	 */
	public function get_remaining_requests( int $user_id ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'ai_seo_usage';
		$today = current_time( 'Y-m-d' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT request_count, last_request_date FROM {$table} WHERE user_id = %d",
			$user_id
		) );

		if ( ! $row || $row->last_request_date !== $today ) {
			return self::DAILY_LIMIT;
		}

		return max( 0, self::DAILY_LIMIT - (int) $row->request_count );
	}

	// ── OpenAI HTTP call ─────────────────────────────────────────────────────

	/**
	 * Send a single-turn prompt to the OpenAI Chat Completions endpoint.
	 * Uses wp_remote_post for native WordPress HTTP handling (respects proxy settings, etc.).
	 *
	 * @param string $prompt The user message to send.
	 * @return array { success: bool, data: string|null, error: string|null }
	 */
	private function call_openai( string $prompt ): array {
		if ( '' === $this->api_key ) {
			return $this->error_response(
				__( 'OpenAI API key is not configured. Add it in Settings → AI SEO Optimizer.', 'ai-seo-optimizer' )
			);
		}

		$body = wp_json_encode( [
			'model'      => self::MODEL,
			'messages'   => [
				[
					'role'    => 'system',
					'content' => 'You are a helpful SEO expert. Be concise and practical.',
				],
				[
					'role'    => 'user',
					'content' => $prompt,
				],
			],
			'max_tokens' => self::MAX_TOKENS,
			'temperature' => 0.6,
		] );

		$response = wp_remote_post(
			self::API_ENDPOINT,
			[
				'headers'     => [
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				],
				'body'        => $body,
				'timeout'     => 20,
				'data_format' => 'body',
			]
		);

		// Network or WordPress HTTP error.
		if ( is_wp_error( $response ) ) {
			return $this->error_response( $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$json   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== (int) $status ) {
			$api_error = $json['error']['message'] ?? __( 'Unknown OpenAI API error.', 'ai-seo-optimizer' );
			return $this->error_response( esc_html( $api_error ) );
		}

		$text = $json['choices'][0]['message']['content'] ?? '';

		if ( '' === $text ) {
			return $this->error_response( __( 'OpenAI returned an empty response.', 'ai-seo-optimizer' ) );
		}

		return [
			'success' => true,
			'data'    => sanitize_textarea_field( $text ),
			'error'   => null,
		];
	}

	// ── Utility helpers ───────────────────────────────────────────────────────

	/**
	 * Truncate content to a safe character length for prompt injection.
	 * Strips HTML first.
	 *
	 * @param string $content Raw content.
	 * @param int    $limit   Max character count.
	 * @return string
	 */
	private function truncate_content( string $content, int $limit ): string {
		$plain = wp_strip_all_tags( $content );
		$plain = preg_replace( '/\s+/', ' ', $plain );
		return mb_substr( trim( $plain ), 0, $limit );
	}

	/**
	 * Build a standardised error response array.
	 *
	 * @param string $message Human-readable error message.
	 * @return array
	 */
	private function error_response( string $message ): array {
		return [
			'success' => false,
			'data'    => null,
			'error'   => $message,
		];
	}
}
