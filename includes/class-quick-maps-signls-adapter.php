<?php
/**
 * Quick Maps Signls schema-1 product adapter.
 *
 * @package Quick Maps
 */

defined( 'ABSPATH' ) || exit;

/**
 * Produces a closed aggregate snapshot with no map or visitor data.
 */
final class Quick_Maps_Signls_Adapter implements \Signls\Sdk\V1\ProductAdapterInterface {

	private const MAX_POSTS = 1000;

	private const MAX_PLACEMENTS = 10000;

	private const FEATURES = array(
		'shortcode',
		'widget',
		'directions',
		'map_roadmap',
		'map_satellite',
		'map_hybrid',
		'map_terrain',
		'lazy_native',
		'lazy_eager',
		'lazy_click',
		'lazy_scroll',
	);

	/**
	 * Return the registered product slug.
	 */
	public function product_slug(): string {
		return Quick_Maps_Signls_Runtime::PRODUCT;
	}

	/**
	 * Return the bounded plugin version.
	 */
	public function product_version(): string {
		return defined( 'QMAPS_VERSION' ) ? (string) QMAPS_VERSION : 'unknown';
	}

	/**
	 * Read the administrator-controlled sharing state.
	 */
	public function signal_sharing_enabled(): bool {
		return 'enabled' === Quick_Maps_Signls_Runtime::consent_status();
	}

	/**
	 * Return the random product installation ID.
	 */
	public function install_id(): string {
		return Quick_Maps_Signls_Runtime::install_id();
	}

	/**
	 * Return the fixed schema-1 product contract.
	 *
	 * @return array<string, mixed>
	 */
	public function contract(): array {
		return array(
			'snapshot_schema_version'   => 1,
			'snapshot_payload_revision' => 1,
			'integrations'              => array( 'google-maps-embed' ),
			'features'                  => self::FEATURES,
			'operations'                => array(),
			'companions'                => array( 'quick-maps-pro' ),
		);
	}

	/**
	 * Build the bounded aggregate snapshot.
	 *
	 * @return array<string, mixed>
	 */
	public function snapshot(): array {
		if ( ! $this->signal_sharing_enabled() ) {
			return array();
		}

		$usage     = $this->usage_totals();
		$companion = $this->companion_state();
		$features  = array();
		foreach ( self::FEATURES as $slug ) {
			$features[] = array(
				'slug'             => $slug,
				'configured_units' => isset( $usage['features'][ $slug ] ) ? $usage['features'][ $slug ] : 0,
				'source'           => 'lite_config',
			);
		}

		return array(
			'versions'         => array(
				'wordpress' => get_bloginfo( 'version' ),
			),
			'is_multisite'     => is_multisite(),
			'configured_units' => $usage['configured_units'],
			'active_units'     => $usage['active_units'],
			'integrations'     => array(
				array(
					'slug'              => 'google-maps-embed',
					'configured_units'  => $usage['configured_units'],
					'credential_units'  => 0,
					'oauth_units'       => 0,
					'api_key_units'     => 0,
					'destination_units' => $usage['configured_units'],
					'mapping_count'     => 0,
					'attempts'          => 0,
					'successes'         => 0,
					'failures'          => 0,
				),
			),
			'features'         => $features,
			'operation_health' => array(),
			'companions'       => array( $companion ),
		);
	}

	/**
	 * Count configured shortcodes and widgets without retaining their values.
	 *
	 * @return array{configured_units:int, active_units:int, features:array<string, int>}
	 */
	private function usage_totals(): array {
		$totals = array(
			'configured_units' => 0,
			'active_units'     => 0,
			'features'         => array_fill_keys( self::FEATURES, 0 ),
		);

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		$post_ids   = get_posts(
			array(
				'post_type'              => is_array( $post_types ) && ! empty( $post_types ) ? array_values( $post_types ) : array( 'post', 'page' ),
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => self::MAX_POSTS,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => false,
			)
		);

		foreach ( is_array( $post_ids ) ? $post_ids : array() as $post_id ) {
			$content = get_post_field( 'post_content', absint( $post_id ) );
			if ( ! is_string( $content ) || false === strpos( $content, '[quick-maps' ) ) {
				continue;
			}
			$this->count_shortcodes( $content, get_post_status( absint( $post_id ) ) === 'publish', $totals );
			if ( self::MAX_PLACEMENTS <= $totals['configured_units'] ) {
				break;
			}
		}

		$this->count_widgets( $totals );
		$totals['configured_units'] = min( self::MAX_PLACEMENTS, $totals['configured_units'] );
		$totals['active_units']     = min( $totals['configured_units'], $totals['active_units'] );
		foreach ( $totals['features'] as $slug => $count ) {
			$totals['features'][ $slug ] = min( self::MAX_PLACEMENTS, $count );
		}

		return $totals;
	}

	/**
	 * Count only allowlisted configuration modes in shortcode markup.
	 *
	 * @param string                                                                  $content Post content inspected locally.
	 * @param bool                                                                    $active Whether the post is published.
	 * @param array{configured_units:int,active_units:int,features:array<string,int>} $totals Aggregate counters.
	 */
	private function count_shortcodes( string $content, bool $active, array &$totals ): void {
		$pattern = '/' . get_shortcode_regex( array( 'quick-maps' ) ) . '/s';
		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			return;
		}

		foreach ( $matches as $match ) {
			if ( self::MAX_PLACEMENTS <= $totals['configured_units'] ) {
				return;
			}
			$attributes = shortcode_parse_atts( isset( $match[3] ) ? $match[3] : '' );
			$attributes = is_array( $attributes ) ? $attributes : array();
			++$totals['configured_units'];
			++$totals['features']['shortcode'];
			if ( $active ) {
				++$totals['active_units'];
			}

			if ( isset( $attributes['to'] ) && is_scalar( $attributes['to'] ) && '' !== trim( (string) $attributes['to'] ) ) {
				++$totals['features']['directions'];
			}

			$type = isset( $attributes['type'] ) && is_scalar( $attributes['type'] )
				? strtolower( trim( (string) $attributes['type'] ) )
				: 'roadmap';
			if ( ! in_array( $type, array( 'satellite', 'hybrid', 'terrain' ), true ) ) {
				$type = 'roadmap';
			}
			++$totals['features'][ 'map_' . $type ];

			$lazy = isset( $attributes['lazy'] ) && is_scalar( $attributes['lazy'] )
				? strtolower( trim( (string) $attributes['lazy'] ) )
				: 'native';
			if ( ! in_array( $lazy, array( 'eager', 'click', 'scroll' ), true ) ) {
				$lazy = 'native';
			}
			++$totals['features'][ 'lazy_' . $lazy ];
		}
	}

	/**
	 * Count configured widget instances and active sidebar placements.
	 *
	 * @param array{configured_units:int,active_units:int,features:array<string,int>} $totals Aggregate counters.
	 */
	private function count_widgets( array &$totals ): void {
		$widgets    = get_option( 'widget_quick_maps_widget', array() );
		$widgets    = is_array( $widgets ) ? $widgets : array();
		$active     = get_option( 'sidebars_widgets', array() );
		$active     = is_array( $active ) ? $active : array();
		$active_ids = array();
		foreach ( $active as $sidebar_widgets ) {
			foreach ( is_array( $sidebar_widgets ) ? $sidebar_widgets : array() as $widget_id ) {
				if ( is_string( $widget_id ) && 0 === strpos( $widget_id, 'quick_maps_widget-' ) ) {
					$active_ids[ $widget_id ] = true;
				}
			}
		}

		foreach ( $widgets as $number => $settings ) {
			if ( ! is_numeric( $number ) || ! is_array( $settings ) || self::MAX_PLACEMENTS <= $totals['configured_units'] ) {
				continue;
			}
			++$totals['configured_units'];
			++$totals['features']['widget'];
			++$totals['features']['map_roadmap'];
			++$totals['features']['lazy_native'];
			if ( isset( $active_ids[ 'quick_maps_widget-' . (int) $number ] ) ) {
				++$totals['active_units'];
			}
		}
	}

	/**
	 * Return the fixed, bounded Quick Maps Pro companion state.
	 *
	 * @return array<string, mixed>
	 */
	private function companion_state(): array {
		$basename       = 'quick-maps-pro/quick-maps-pro.php';
		$file           = WP_PLUGIN_DIR . '/' . $basename;
		$installed      = is_file( $file );
		$active_plugins = get_option( 'active_plugins', array() );
		$active_plugins = is_array( $active_plugins ) ? $active_plugins : array();
		$network_active = is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array();
		$network_active = is_array( $network_active ) ? $network_active : array();
		$active         = $installed && ( in_array( $basename, $active_plugins, true ) || isset( $network_active[ $basename ] ) );
		$version        = 'unknown';
		if ( $installed ) {
			$data    = get_file_data( $file, array( 'Version' => 'Version' ), 'plugin' );
			$version = isset( $data['Version'] ) && is_string( $data['Version'] ) ? $data['Version'] : 'unknown';
		}
		$runtime_state = \Signls\Sdk\V1\Runtime::state( Quick_Maps_Signls_Runtime::PRODUCT );
		$started_at    = isset( $runtime_state['consent_first_enabled_at'] ) && is_numeric( $runtime_state['consent_first_enabled_at'] )
			? max( 0, (int) $runtime_state['consent_first_enabled_at'] )
			: 0;

		return array(
			'slug'                   => 'quick-maps-pro',
			'installed'              => $installed,
			'active'                 => $active,
			'version'                => $version,
			'license_state'          => $installed ? ( $active ? 'active' : 'inactive' ) : 'not_present',
			'source'                 => 'plugin_state',
			'observation_started_at' => $started_at,
		);
	}
}
