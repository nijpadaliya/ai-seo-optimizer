<?php
/**
 * Handles plugin activation, deactivation, and database setup.
 *
 * @package AI_SEO_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AI_SEO_Install
 *
 * Creates and manages the custom DB table used for AI request throttling.
 * Table: wp_ai_seo_usage
 */
class AI_SEO_Install {

	/** DB schema version — bump when the table structure changes. */
	const DB_VERSION = '1.0';

	/**
	 * Runs on plugin activation.
	 * Creates the database table and stores the schema version.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::create_table();
		update_option( 'ai_seo_db_version', self::DB_VERSION );
		// Flush rewrite rules so our REST routes are immediately available.
		flush_rewrite_rules();
	}

	/**
	 * Runs on plugin deactivation.
	 * We only flush rewrite rules; table/data is preserved for re-activation.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Creates the wp_ai_seo_usage table using dbDelta for safe upgrades.
	 *
	 * Columns:
	 *  - id              INT  Auto-increment primary key.
	 *  - user_id         BIGINT  WordPress user ID.
	 *  - request_count   INT  How many AI requests made today.
	 *  - last_request_date DATE  The date of the last request (for daily reset logic).
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'ai_seo_usage';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			request_count INT UNSIGNED NOT NULL DEFAULT 0,
			last_request_date DATE NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_id (user_id)
		) {$charset_collate};";

		// dbDelta safely handles CREATE vs ALTER depending on existing state.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Checks whether the DB table needs an upgrade and runs it if so.
	 * Called on 'plugins_loaded' to catch version mismatches after updates.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$installed_version = get_option( 'ai_seo_db_version', '0' );
		if ( version_compare( $installed_version, self::DB_VERSION, '<' ) ) {
			self::create_table();
			update_option( 'ai_seo_db_version', self::DB_VERSION );
		}
	}
}

// Check for upgrades on every load (lightweight version_compare only).
add_action( 'plugins_loaded', [ 'AI_SEO_Install', 'maybe_upgrade' ] );
