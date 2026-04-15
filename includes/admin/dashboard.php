<?php
/**
 * Admin Dashboard Controller.
 * Handles the WP Admin menu page and asset enqueueing for the React app.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Dashboard
 *
 * Registers the admin menu page and enqueues the compiled React app
 * along with necessary localised data.
 *
 * Also provides a settings sub-page for configuring the OpenAI API key.
 */
class AI_SEO_Dashboard {

	/** Admin page hook suffix (set after add_menu_page). */
	private static string $page_hook = '';

	/**
	 * Add the top-level menu item and settings sub-page.
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		self::$page_hook = add_menu_page(
			__( 'AI SEO Optimizer', 'ai-seo-optimizer' ),  // Page title.
			__( 'AI SEO', 'ai-seo-optimizer' ),            // Menu label.
			'edit_posts',                                   // Capability.
			'ai-seo-optimizer',                             // Menu slug.
			[ static::class, 'render_dashboard' ],         // Callback.
			'dashicons-chart-line',                         // Icon.
			80                                              // Position.
		);

		add_submenu_page(
			'ai-seo-optimizer',
			__( 'Settings', 'ai-seo-optimizer' ),
			__( 'Settings', 'ai-seo-optimizer' ),
			'manage_options',
			'ai-seo-settings',
			[ static::class, 'render_settings' ]
		);

		// Register settings for the API key.
		add_action( 'admin_init', [ static::class, 'register_settings' ] );
	}

	/**
	 * Register the plugin's settings fields via the Settings API.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		register_setting(
			'ai_seo_settings_group',
			'ai_seo_openai_key',
			[
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			]
		);

		add_settings_section(
			'ai_seo_main_section',
			__( 'API Configuration', 'ai-seo-optimizer' ),
			null,
			'ai-seo-settings'
		);

		add_settings_field(
			'ai_seo_openai_key',
			__( 'OpenAI API Key', 'ai-seo-optimizer' ),
			[ static::class, 'render_api_key_field' ],
			'ai-seo-settings',
			'ai_seo_main_section'
		);
	}

	/**
	 * Render the OpenAI API key input field.
	 *
	 * @return void
	 */
	public static function render_api_key_field(): void {
		$key = get_option( 'ai_seo_openai_key', '' );
		// Mask the key after the first 8 characters for display.
		$display = '' !== $key ? substr( $key, 0, 8 ) . str_repeat( '*', max( 0, strlen( $key ) - 8 ) ) : '';
		?>
		<input
			type="password"
			id="ai_seo_openai_key"
			name="ai_seo_openai_key"
			value="<?php echo esc_attr( $key ); ?>"
			class="regular-text"
			autocomplete="off"
			placeholder="sk-..."
		/>
		<p class="description">
			<?php esc_html_e( 'Enter your OpenAI API key. Get one at platform.openai.com', 'ai-seo-optimizer' ); ?>
			<?php if ( '' !== $display ) : ?>
				<br><strong><?php esc_html_e( 'Current:', 'ai-seo-optimizer' ); ?></strong> <?php echo esc_html( $display ); ?>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Enqueue scripts and styles only on our admin page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		// Only load on our specific pages.
		if ( 'toplevel_page_ai-seo-optimizer' !== $hook && 'ai-seo_page_ai-seo-settings' !== $hook ) {
			return;
		}

		// Styles.
		wp_enqueue_style(
			'ai-seo-admin',
			AI_SEO_PLUGIN_URL . 'includes/assets/css/style.css',
			[],
			AI_SEO_VERSION
		);

		// React app bundle.
		wp_enqueue_script(
			'ai-seo-app',
			AI_SEO_PLUGIN_URL . 'includes/assets/js/app.js',
			[ 'wp-api-fetch', 'wp-element' ],
			AI_SEO_VERSION,
			true // Load in footer.
		);

		// Pass config to the script.
		wp_localize_script( 'ai-seo-app', 'aiSeoConfig', [
			'restUrl'      => rest_url( 'ai-seo/v1/' ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'adminNonce'   => wp_create_nonce( 'ai_seo_admin' ),
			'currentUser'  => get_current_user_id(),
			'isPro'        => AI_SEO_PRO_AUTO_FIX,
			'apiKeySet'    => '' !== get_option( 'ai_seo_openai_key', '' ),
			'settingsUrl'  => admin_url( 'admin.php?page=ai-seo-settings' ),
			'dailyLimit'   => AI_SEO_AI_Engine::DAILY_LIMIT,
			'strings'      => [
				'analyze'          => __( 'Analyze', 'ai-seo-optimizer' ),
				'loading'          => __( 'Analyzing…', 'ai-seo-optimizer' ),
				'noKeyWarning'     => __( 'OpenAI API key not set. AI suggestions will be unavailable.', 'ai-seo-optimizer' ),
				'selectPost'       => __( 'Select a post to analyze.', 'ai-seo-optimizer' ),
				'score'            => __( 'SEO Score', 'ai-seo-optimizer' ),
				'issues'           => __( 'Issues', 'ai-seo-optimizer' ),
				'suggestions'      => __( 'Suggestions', 'ai-seo-optimizer' ),
				'internalLinks'    => __( 'Internal Links', 'ai-seo-optimizer' ),
				'aiSuggestions'    => __( 'AI Suggestions', 'ai-seo-optimizer' ),
			],
		] );
	}

	/**
	 * Render the main dashboard page.
	 * The React app mounts into #ai-seo-root.
	 *
	 * @return void
	 */
	public static function render_dashboard(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-seo-optimizer' ) );
		}
		?>
		<div class="wrap ai-seo-wrap">
			<h1 class="ai-seo-page-title">
				<span class="dashicons dashicons-chart-line"></span>
				<?php esc_html_e( 'AI SEO Optimizer', 'ai-seo-optimizer' ); ?>
				<span class="ai-seo-version">v<?php echo esc_html( AI_SEO_VERSION ); ?></span>
			</h1>
			<div id="ai-seo-root">
				<div class="ai-seo-loading-placeholder">
					<p><?php esc_html_e( 'Loading AI SEO Optimizer…', 'ai-seo-optimizer' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the settings sub-page.
	 *
	 * @return void
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-seo-optimizer' ) );
		}
		?>
		<div class="wrap ai-seo-wrap">
			<h1><?php esc_html_e( 'AI SEO Optimizer – Settings', 'ai-seo-optimizer' ); ?></h1>

			<?php settings_errors( 'ai_seo_settings_group' ); ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'ai_seo_settings_group' );
				do_settings_sections( 'ai-seo-settings' );
				submit_button( __( 'Save Settings', 'ai-seo-optimizer' ) );
				?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'How to Get Your OpenAI API Key', 'ai-seo-optimizer' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Go to platform.openai.com and sign in (or create a free account).', 'ai-seo-optimizer' ); ?></li>
				<li><?php esc_html_e( 'Click on your profile → "View API Keys".', 'ai-seo-optimizer' ); ?></li>
				<li><?php esc_html_e( 'Click "Create new secret key", give it a name, and copy it.', 'ai-seo-optimizer' ); ?></li>
				<li><?php esc_html_e( 'Paste the key in the field above and click "Save Settings".', 'ai-seo-optimizer' ); ?></li>
			</ol>
			<p class="description">
				<?php esc_html_e( 'The free tier of the OpenAI API includes enough credits to get started. Each AI SEO suggestion uses one API call.', 'ai-seo-optimizer' ); ?>
			</p>
		</div>
		<?php
	}
}
