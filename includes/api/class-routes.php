<?php
/**
 * REST API Routes.
 * Registers all custom endpoints under the ai-seo/v1 namespace.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Routes
 *
 * Endpoints:
 *  GET/POST  /ai-seo/v1/analyze         – Run content analysis + score.
 *  POST      /ai-seo/v1/ai-suggest      – Get AI-powered suggestions.
 *  GET/POST  /ai-seo/v1/internal-links  – Fetch internal link suggestions.
 */
class AI_SEO_Routes {

	/** REST namespace. */
	const NAMESPACE = 'ai-seo/v1';

	/**
	 * Register all REST routes.
	 * Called on rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		$instance = new self();

		// ── /analyze ──────────────────────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/analyze',
			[
				'methods'             => WP_REST_Server::CREATABLE, // POST
				'callback'            => [ $instance, 'handle_analyze' ],
				'permission_callback' => [ $instance, 'require_edit_permission' ],
				'args'                => [
					'post_id'         => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => fn( $v ) => $v > 0,
					],
					'primary_keyword' => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		// ── /ai-suggest ──────────────────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/ai-suggest',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $instance, 'handle_ai_suggest' ],
				'permission_callback' => [ $instance, 'require_edit_permission' ],
				'args'                => [
					'post_id'         => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'primary_keyword' => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'type'            => [
						'required'          => true,
						'type'              => 'string',
						'enum'              => [ 'meta_description', 'headings', 'content_improvements' ],
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);

		// ── /internal-links ──────────────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/internal-links',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $instance, 'handle_internal_links' ],
				'permission_callback' => [ $instance, 'require_edit_permission' ],
				'args'                => [
					'post_id'         => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'primary_keyword' => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	// ── Callbacks ─────────────────────────────────────────────────────────────

	/**
	 * Handle POST /ai-seo/v1/analyze
	 *
	 * Runs the content analyzer and score engine for the given post.
	 * Results are cached via transients for 5 minutes.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function handle_analyze( WP_REST_Request $request ): WP_REST_Response {
		$post_id         = $request->get_param( 'post_id' );
		$primary_keyword = $request->get_param( 'primary_keyword' );

		$post = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type && 'page' !== $post->post_type ) {
			return $this->error_response( 'invalid_post', __( 'Post not found.', 'ai-seo-optimizer' ), 404 );
		}

		// Short transient cache: 5 min, keyed by post_id + keyword + modified date.
		$cache_key = "ai_seo_analyze_{$post_id}_" . md5( $primary_keyword . $post->post_modified );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return rest_ensure_response( $cached );
		}

		$analyzer = new AI_SEO_Analyzer();
		$scorer   = new AI_SEO_Score();

		$analysis = $analyzer->analyze( $post->post_content, $primary_keyword );
		$score    = $scorer->calculate( $analysis, $post_id, $primary_keyword );

		$data = [
			'post_id'         => $post_id,
			'primary_keyword' => $primary_keyword,
			'analysis'        => $analysis,
			'score'           => $score,
		];

		set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );

		return rest_ensure_response( $data );
	}

	/**
	 * Handle POST /ai-seo/v1/ai-suggest
	 *
	 * Calls the AI engine for one of three suggestion types.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function handle_ai_suggest( WP_REST_Request $request ): WP_REST_Response {
		$post_id         = $request->get_param( 'post_id' );
		$primary_keyword = $request->get_param( 'primary_keyword' );
		$type            = $request->get_param( 'type' );
		$user_id         = get_current_user_id();

		$post = get_post( $post_id );
		if ( ! $post ) {
			return $this->error_response( 'invalid_post', __( 'Post not found.', 'ai-seo-optimizer' ), 404 );
		}

		$engine = new AI_SEO_AI_Engine();
		$analyzer = new AI_SEO_Analyzer();

		switch ( $type ) {
			case 'meta_description':
				$result = $engine->generate_meta_description( $post->post_content, $primary_keyword, $user_id );
				break;

			case 'headings':
				$result = $engine->suggest_headings( $post->post_content, $primary_keyword, $user_id );
				break;

			case 'content_improvements':
				$analysis = $analyzer->analyze( $post->post_content, $primary_keyword );
				$result   = $engine->suggest_content_improvements( $post->post_content, $analysis['issues'], $user_id );
				break;

			default:
				return $this->error_response( 'invalid_type', __( 'Unknown suggestion type.', 'ai-seo-optimizer' ), 400 );
		}

		if ( ! $result['success'] ) {
			return $this->error_response( 'ai_error', $result['error'], 429 );
		}

		return rest_ensure_response( [
			'type'      => $type,
			'result'    => $result['data'],
			'remaining' => $engine->get_remaining_requests( $user_id ),
		] );
	}

	/**
	 * Handle POST /ai-seo/v1/internal-links
	 *
	 * Returns internal link suggestions for the given post.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function handle_internal_links( WP_REST_Request $request ): WP_REST_Response {
		$post_id         = $request->get_param( 'post_id' );
		$primary_keyword = $request->get_param( 'primary_keyword' );

		$post = get_post( $post_id );
		if ( ! $post ) {
			return $this->error_response( 'invalid_post', __( 'Post not found.', 'ai-seo-optimizer' ), 404 );
		}

		$linker      = new AI_SEO_Internal_Links();
		$suggestions = $linker->get_suggestions( $post_id, $post->post_content, $primary_keyword );

		return rest_ensure_response( [
			'post_id'     => $post_id,
			'suggestions' => $suggestions,
			'count'       => count( $suggestions ),
		] );
	}

	// ── Permission callbacks ───────────────────────────────────────────────────

	/**
	 * Ensure the current user can edit posts.
	 * Used as permission_callback for all endpoints.
	 *
	 * @return bool|WP_Error
	 */
	public function require_edit_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'You must be logged in.', 'ai-seo-optimizer' ),
				[ 'status' => 401 ]
			);
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to use this endpoint.', 'ai-seo-optimizer' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	// ── Helper ────────────────────────────────────────────────────────────────

	/**
	 * Build a standardised WP_REST_Response error.
	 *
	 * @param string $code    Machine-readable error code.
	 * @param string $message Human-readable message.
	 * @param int    $status  HTTP status code.
	 * @return WP_REST_Response
	 */
	private function error_response( string $code, string $message, int $status = 400 ): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => false,
				'code'    => $code,
				'message' => $message,
			],
			$status
		);
	}
}
