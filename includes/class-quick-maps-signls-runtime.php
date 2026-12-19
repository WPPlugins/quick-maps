<?php
/**
 * Quick Maps Signls lifecycle and consent integration.
 *
 * @package Quick Maps
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates product consent with the collision-safe Signls SDK.
 */
final class Quick_Maps_Signls_Runtime {

	public const PRODUCT = 'quick-maps';

	public const NOTICE_VERSION = 1;

	private const MIGRATION_VERSION = 1;

	private const MIGRATION_OPTION = 'quick_maps_signls_migration_version';

	private const INSTALL_ID_OPTION = 'quick_maps_install_id';

	/**
	 * Register this product with the shared SDK loader.
	 */
	public static function init(): void {
		require_once QMAPS_PLUGIN_DIR . 'includes/signls/loader.php';

		$registered = Signls_Sdk_Bridge_1_1_7::register(
			array(
				'product_slug'      => self::PRODUCT,
				'main_file'         => QMAPS_PLUGIN_FILE,
				'sdk_path'          => QMAPS_PLUGIN_DIR . 'includes/signls',
				'sdk_version'       => '1.1.18',
				'adapter_file'      => QMAPS_PLUGIN_DIR . 'includes/class-quick-maps-signls-adapter.php',
				'adapter_class'     => 'Quick_Maps_Signls_Adapter',
				'consent_reader'    => array( __CLASS__, 'consent_status' ),
				'install_id_reader' => array( __CLASS__, 'install_id' ),
			)
		);

		if ( ! $registered ) {
			return;
		}

		add_action( 'update_option_quick_maps_options', array( __CLASS__, 'option_updated' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ), 20 );
		add_action( 'plugins_loaded', array( __CLASS__, 'sync_sdk_consent' ), PHP_INT_MAX );
		self::migrate();
	}

	/**
	 * Return the administrator-controlled product consent state.
	 */
	public static function consent_status(): string {
		$options = get_option( 'quick_maps_options', array() );
		$options = is_array( $options ) ? $options : array();

		return isset( $options['signls_enabled'] ) && self::is_disabled_value( $options['signls_enabled'] )
			? 'disabled'
			: 'enabled';
	}

	/**
	 * Return or create the random product installation ID.
	 *
	 * @throws RuntimeException When the random identifier cannot be persisted.
	 */
	public static function install_id(): string {
		$value = get_option( self::INSTALL_ID_OPTION, '' );
		$value = is_string( $value ) ? strtolower( $value ) : '';
		if ( 1 === preg_match( '/^[a-f0-9]{32}$/D', $value ) ) {
			return $value;
		}

		$value = bin2hex( random_bytes( 16 ) );
		update_option( self::INSTALL_ID_OPTION, $value, false );
		$saved = get_option( self::INSTALL_ID_OPTION, '' );
		if ( ! is_string( $saved ) || $saved !== $value ) {
			throw new RuntimeException( 'Unable to persist Quick Maps installation identity.' );
		}

		return $value;
	}

	/**
	 * Initialize new and previously unconfigured installs as enabled.
	 *
	 * Existing explicit enabled or disabled values are never replaced.
	 */
	public static function migrate(): void {
		$stored = get_option( self::MIGRATION_OPTION, 0 );
		if ( is_scalar( $stored ) && (int) $stored >= self::MIGRATION_VERSION ) {
			return;
		}

		$options = get_option( 'quick_maps_options', array() );
		$options = is_array( $options ) ? $options : array();
		if ( ! array_key_exists( 'signls_enabled', $options ) ) {
			$options['signls_enabled'] = self::legacy_consent_value( $options );
			update_option( 'quick_maps_options', $options );
		}
		update_option( self::MIGRATION_OPTION, self::MIGRATION_VERSION, false );
	}

	/**
	 * Synchronize a saved settings change to the SDK.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New option value.
	 */
	public static function option_updated( $old_value, $new_value ): void {
		$old         = is_array( $old_value ) ? $old_value : array();
		$new         = is_array( $new_value ) ? $new_value : array();
		$was_enabled = ! isset( $old['signls_enabled'] ) || ! self::is_disabled_value( $old['signls_enabled'] );
		$is_enabled  = ! isset( $new['signls_enabled'] ) || ! self::is_disabled_value( $new['signls_enabled'] );
		if ( $was_enabled === $is_enabled ) {
			if ( $is_enabled && class_exists( 'Signls_Sdk_Bridge_1_1_7', false ) ) {
				Signls_Sdk_Bridge_1_1_7::relevant_change( self::PRODUCT );
			}
			return;
		}

		self::apply_sdk_consent( $is_enabled, 'admin_settings_save' );
	}

	/**
	 * Align the SDK state after all vendored candidates have loaded.
	 */
	public static function sync_sdk_consent(): void {
		if ( ! class_exists( 'Signls_Sdk_Bridge_1_1_7', false ) ) {
			return;
		}

		$state   = Signls_Sdk_Bridge_1_1_7::state( self::PRODUCT );
		$sdk     = isset( $state['consent_status'] ) && is_string( $state['consent_status'] )
			? $state['consent_status']
			: 'unset';
		$enabled = 'enabled' === self::consent_status();
		if ( ( $enabled && 'enabled' !== $sdk ) || ( ! $enabled && 'disabled' !== $sdk ) ) {
			self::apply_sdk_consent( $enabled, 'product_state_sync' );
		}
	}

	/**
	 * Plugin activation hook.
	 */
	public static function activate(): void {
		self::migrate();
		self::sync_sdk_consent();
		if ( 'enabled' === self::consent_status() && class_exists( 'Signls_Sdk_Bridge_1_1_7', false ) ) {
			Signls_Sdk_Bridge_1_1_7::relevant_change( self::PRODUCT );
		}
	}

	/**
	 * Plugin deactivation hook. Consent is retained for reactivation.
	 */
	public static function deactivate(): void {
		if ( class_exists( 'Signls_Sdk_Bridge_1_1_7', false ) ) {
			Signls_Sdk_Bridge_1_1_7::deactivate( self::PRODUCT );
			return;
		}
		self::clear_schedules();
	}

	/**
	 * Remove only Quick Maps SDK schedules.
	 */
	public static function clear_schedules(): void {
		$hash = substr( hash( 'sha256', self::PRODUCT ), 0, 12 );
		wp_clear_scheduled_hook( 'signls_sdk_v1_' . $hash . '_routine' );
		wp_clear_scheduled_hook( 'signls_sdk_v1_' . $hash . '_refresh' );
	}

	/**
	 * Add a plain-language WordPress privacy-policy suggestion.
	 */
	public static function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'The “Help improve Quick Maps” setting is enabled by default and can be disabled by an administrator. While enabled, Quick Maps sends a bounded aggregate product snapshot to Signls for product improvement, support, and reliability analysis.', 'quick-maps' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The snapshot contains Quick Maps, WordPress, and PHP versions; multisite status; aggregate counts of configured and published map shortcodes and widgets; fixed map type, directions, and loading-mode counters; and whether the Quick Maps Pro companion is installed and active. It uses random pseudonymous installation and device identifiers.', 'quick-maps' ) . '</p>';
		$content .= '<p>' . esc_html__( 'It excludes addresses, coordinates, searches, shortcode content, field values, post and user identifiers, URLs, query strings, API keys, credentials, raw errors, visitor data, IP addresses, user agents, page journeys, and site content.', 'quick-maps' ) . '</p>';
		wp_add_privacy_policy_content( 'Quick Maps', wp_kses_post( $content ) );
	}

	/**
	 * Add the product heartbeat setting to the existing Quick Maps page.
	 */
	public static function register_settings(): void {
		add_settings_section(
			'quick_maps_signls_div',
			esc_html__( 'Help improve Quick Maps', 'quick-maps' ),
			'__return_false',
			'quick_maps_page'
		);

		add_settings_field(
			'signls_enabled_field',
			esc_html__( 'Help Us Improve', 'quick-maps' ),
			array( __CLASS__, 'render_settings_field' ),
			'quick_maps_page',
			'quick_maps_signls_div'
		);
	}

	/**
	 * Render the active, administrator-controlled heartbeat checkbox.
	 */
	public static function render_settings_field(): void {
		$options = get_option( 'quick_maps_options', array() );
		$options = is_array( $options ) ? $options : array();
		$enabled = ! array_key_exists( 'signls_enabled', $options ) || ! empty( $options['signls_enabled'] );
		printf(
			'<label><input type="checkbox" name="quick_maps_options[signls_enabled]" value="1" %1$s> %2$s</label> <a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a>',
			checked( $enabled, true, false ),
			esc_html__( 'Help us improve the plugin.', 'quick-maps' ),
			esc_url( 'https://quickmaps.io/privacy' ),
			esc_html__( 'Learn about it', 'quick-maps' )
		);
	}

	/**
	 * Apply consent without allowing SDK failures to break settings or activation.
	 *
	 * @param bool   $enabled Desired consent state.
	 * @param string $source  Fixed action source.
	 */
	private static function apply_sdk_consent( bool $enabled, string $source ): bool {
		if ( ! class_exists( 'Signls_Sdk_Bridge_1_1_7', false ) ) {
			if ( ! $enabled ) {
				self::clear_schedules();
			}
			return false;
		}

		try {
			return $enabled
				? Signls_Sdk_Bridge_1_1_7::enable( self::PRODUCT, $source, self::NOTICE_VERSION )
				: Signls_Sdk_Bridge_1_1_7::disable( self::PRODUCT, $source, self::NOTICE_VERSION );
		} catch ( Throwable $error ) {
			unset( $error );
			if ( ! $enabled ) {
				self::clear_schedules();
			}
			return false;
		}
	}

	/**
	 * Convert historic settings to the new checked-by-default value.
	 *
	 * @param array<string, mixed> $options Existing Quick Maps options.
	 */
	private static function legacy_consent_value( array $options ): bool {
		foreach ( array( 'telemetry_enabled', 'heartbeat_enabled' ) as $key ) {
			if ( array_key_exists( $key, $options ) ) {
				return ! self::is_disabled_value( $options[ $key ] );
			}
		}

		return true;
	}

	/**
	 * Recognize explicit disabled representations without loose truthiness.
	 *
	 * @param mixed $value Candidate value.
	 */
	private static function is_disabled_value( $value ): bool {
		return false === $value || 0 === $value || '0' === $value || 'disabled' === $value || 'off' === $value;
	}

	/**
	 * Static utility class.
	 */
	private function __construct() {}
}
