<?php
/**
 * Plugin Name: AI SEO Optimizer Lite
 * Plugin URI:  https://example.com/ai-seo-optimizer
 * Description: A modular, high-performance SEO analyzer with AI-powered suggestions, scoring, and internal link recommendations.
 * Version:     1.0.0
 * Author:      Your Name
 * Author URI:  https://example.com
 * License:     GPL-2.0+
 * Text Domain: ai-seo-optimizer
 * Domain Path: /languages
 *
 * @package AI_SEO_Optimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ─── Plugin Constants ──────────────────────────────────────────────────────────
define( 'AI_SEO_VERSION',     '1.0.0' );
define( 'AI_SEO_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'AI_SEO_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'AI_SEO_PLUGIN_FILE', __FILE__ );

// Feature flags: set to true in Pro version.
define( 'AI_SEO_PRO_AUTO_FIX',  false );
define( 'AI_SEO_PRO_BULK_SCAN', false );

/**
 * Main plugin bootstrap class.
 * Loads all modules and wires them together on the correct hooks.
 */
final class AI_SEO_Optimizer {

	/** @var AI_SEO_Optimizer|null Singleton instance */
	private static $instance = null;

	/**
	 * Returns (or creates) the single plugin instance.
	 *
	 * @return AI_SEO_Optimizer
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Private constructor — use ::instance() */
	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Require all class files.
	 * Files are loaded in dependency order.
	 */
	private function load_dependencies(): void {
		require_once AI_SEO_PLUGIN_DIR . 'includes/database/class-install.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/class-analyzer.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/class-score.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/class-ai-engine.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/class-internal-links.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/class-auto-fix.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/admin/dashboard.php';
		require_once AI_SEO_PLUGIN_DIR . 'includes/api/class-routes.php';
	}

	/**
	 * Register all WordPress hooks.
	 */
	private function init_hooks(): void {
		// Activation / deactivation.
		register_activation_hook( AI_SEO_PLUGIN_FILE, [ 'AI_SEO_Install', 'activate' ] );
		register_deactivation_hook( AI_SEO_PLUGIN_FILE, [ 'AI_SEO_Install', 'deactivate' ] );

		// Bootstrap modules on init.
		add_action( 'init',       [ $this, 'load_textdomain' ] );
		add_action( 'rest_api_init', [ 'AI_SEO_Routes', 'register_routes' ] );

		// Admin-only hooks.
		if ( is_admin() ) {
			add_action( 'admin_menu',            [ 'AI_SEO_Dashboard', 'add_menu' ] );
			add_action( 'admin_enqueue_scripts', [ 'AI_SEO_Dashboard', 'enqueue_assets' ] );
			add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_gutenberg_assets' ] );
		}
	}

	/**
	 * Load plugin text domain for translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'ai-seo-optimizer',
			false,
			dirname( plugin_basename( AI_SEO_PLUGIN_FILE ) ) . '/languages'
		);
	}

	/**
	 * Enqueue the Gutenberg sidebar panel script.
	 */
	public function enqueue_gutenberg_assets(): void {
		wp_enqueue_script(
			'ai-seo-gutenberg',
			AI_SEO_PLUGIN_URL . 'includes/assets/js/gutenberg.js',
			[ 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' ],
			AI_SEO_VERSION,
			true
		);

		wp_localize_script( 'ai-seo-gutenberg', 'aiSeoGutenberg', [
			'restUrl' => rest_url( 'ai-seo/v1/' ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		] );
	}
}

// Kick everything off.
AI_SEO_Optimizer::instance();
