<?php
/**
 * Internal Linking Mesh, Nearby Locations (Haversine + Fallback), and Breadcrumbs.
 *
 * @package GeoScale
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class GeoScale_Linking {

	/**
	 * Earth radius constants for Haversine distance calculations.
	 */
	const EARTH_RADIUS_MILES = 3958.8;
	const EARTH_RADIUS_KM    = 6371.0;

	/**
	 * Initialize shortcodes and asset registration.
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
		add_shortcode( 'geoscale_links', array( $this, 'render_links_shortcode' ) );
		add_shortcode( 'geoscale_nearby', array( $this, 'render_nearby_shortcode' ) );
		add_shortcode( 'geoscale_breadcrumbs', array( $this, 'render_breadcrumbs_shortcode' ) );
	}

	/**
	 * Register lightweight frontend stylesheet (enqueued lazily only when a shortcode renders).
	 */
	public function register_frontend_assets() {
		if ( function_exists( 'wp_register_style' ) ) {
			wp_register_style(
				'geoscale-frontend',
				GEOSCALE_PLUGIN_URL . 'includes/css/geoscale-frontend.css',
				array(),
				GEOSCALE_VERSION
			);
		}
	}

	/**
	 * Enqueue frontend stylesheet lazily.
	 */
	private function enqueue_frontend_assets() {
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'geoscale-frontend' );
		}
	}

	/**
	 * Calculate Haversine distance between two lat/lng coordinates.
	 *
	 * @param float  $lat1 Latitude 1.
	 * @param float  $lng1 Longitude 1.
	 * @param float  $lat2 Latitude 2.
	 * @param float  $lng2 Longitude 2.
	 * @param string $unit Distance unit ('mi' or 'km').
	 * @return float
	 */
	public static function haversine_distance( $lat1, $lng1, $lat2, $lng2, $unit = 'mi' ) {
		$radius = ( 'km' === strtolower( (string) $unit ) ) ? self::EARTH_RADIUS_KM : self::EARTH_RADIUS_MILES;

		$lat_from = deg2rad( (float) $lat1 );
		$lng_from = deg2rad( (float) $lng1 );
		$lat_to   = deg2rad( (float) $lat2 );
		$lng_to   = deg2rad( (float) $lng2 );

		$lat_delta = $lat_to - $lat_from;
		$lng_delta = $lng_to - $lng_from;

		$angle = 2 * asin(
			sqrt(
				pow( sin( $lat_delta / 2 ), 2 ) +
				cos( $lat_from ) * cos( $lat_to ) * pow( sin( $lng_delta / 2 ), 2 )
			)
		);

		return $angle * $radius;
	}

	/**
	 * Extract numeric latitude and longitude coordinates from a route payload.
	 *
	 * @param array $payload Route payload.
	 * @return array|null Indexed array array( $lat, $lng ) or null if unavailable.
	 */
	private function extract_coordinates( $payload ) {
		if ( ! is_array( $payload ) ) {
			return null;
		}

		$lat = null;
		foreach ( array( 'lat', 'latitude' ) as $key ) {
			if ( isset( $payload[ $key ] ) && is_numeric( $payload[ $key ] ) ) {
				$lat = (float) $payload[ $key ];
				break;
			}
		}

		$lng = null;
		foreach ( array( 'lng', 'longitude', 'lon' ) as $key ) {
			if ( isset( $payload[ $key ] ) && is_numeric( $payload[ $key ] ) ) {
				$lng = (float) $payload[ $key ];
				break;
			}
		}

		if ( null === $lat || null === $lng ) {
			return null;
		}

		return array( $lat, $lng );
	}

	/**
	 * Format an accessible display label for a route link.
	 *
	 * @param string $slug           Route slug.
	 * @param array  $payload        Route payload.
	 * @param string $label_field    Explicit CSV field name.
	 * @param string $label_template Explicit template string using {tokens}.
	 * @return string
	 */
	private function format_route_label( $slug, $payload, $label_field = '', $label_template = '' ) {
		if ( ! is_array( $payload ) ) {
			$payload = array();
		}

		if ( '' !== trim( (string) $label_template ) ) {
			$resolved = trim( wp_strip_all_tags( GeoScale_Settings::interpolate( $label_template, $payload ) ) );
			if ( '' !== $resolved ) {
				return $resolved;
			}
		}

		if ( '' !== trim( (string) $label_field ) && isset( $payload[ $label_field ] ) && '' !== trim( (string) $payload[ $label_field ] ) ) {
			return trim( wp_strip_all_tags( (string) $payload[ $label_field ] ) );
		}

		$city = '';
		foreach ( array( 'city_name', 'city' ) as $key ) {
			if ( ! empty( $payload[ $key ] ) ) {
				$city = trim( (string) $payload[ $key ] );
				break;
			}
		}

		if ( '' !== $city ) {
			$state = '';
			foreach ( array( 'state', 'region' ) as $key ) {
				if ( ! empty( $payload[ $key ] ) ) {
					$state = trim( (string) $payload[ $key ] );
					break;
				}
			}
			return '' !== $state ? $city . ', ' . $state : $city;
		}

		foreach ( array( 'seo_title', 'meta_title', 'page_title' ) as $key ) {
			if ( ! empty( $payload[ $key ] ) ) {
				return trim( wp_strip_all_tags( (string) $payload[ $key ] ) );
			}
		}

		return ucwords( str_replace( array( '-', '_' ), ' ', (string) $slug ) );
	}

	/**
	 * Fetch active candidate routes with versioned object-cache backing.
	 *
	 * @param int $task_id  Optional campaign task ID filter (0 = all campaigns).
	 * @param int $max_rows Maximum candidate rows to load.
	 * @return array
	 */
	private function fetch_candidate_routes( $task_id = 0, $max_rows = 2000 ) {
		$task_id   = absint( $task_id );
		$max_rows  = max( 1, min( 5000, absint( $max_rows ) ) );
		$cache_ver = GeoScale_Router::get_cache_version();
		$cache_key = 'geoscale_candidates_' . $cache_ver . '_' . $task_id . '_' . $max_rows;

		$cached = wp_cache_get( $cache_key, 'geoscale' );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$table_name = GeoScale_DB::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
			return array();
		}

		$safe_table = esc_sql( $table_name );
		if ( $task_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, task_id, route_slug, dynamic_data FROM `{$safe_table}` WHERE is_active = 1 AND task_id = %d ORDER BY id ASC LIMIT %d",
					$task_id,
					$max_rows
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, task_id, route_slug, dynamic_data FROM `{$safe_table}` WHERE is_active = 1 ORDER BY id ASC LIMIT %d",
					$max_rows
				)
			);
		}

		if ( ! is_array( $rows ) ) {
			$rows = array();
		}

		foreach ( $rows as $row ) {
			if ( ! isset( $row->payload ) || ! is_array( $row->payload ) ) {
				$decoded      = ! empty( $row->dynamic_data ) ? json_decode( $row->dynamic_data, true ) : array();
				$row->payload = is_array( $decoded ) ? $decoded : array();
			}
		}

		wp_cache_set( $cache_key, $rows, 'geoscale', HOUR_IN_SECONDS );

		return $rows;
	}

	/**
	 * Normalize shortcode layout and column attributes.
	 *
	 * @param string $layout  Raw layout name.
	 * @param int    $columns Raw columns count.
	 * @return array Array of ( $layout, $columns ).
	 */
	private function normalize_layout_atts( $layout, $columns ) {
		$allowed = array( 'grid', 'list', 'pills' );
		$layout  = strtolower( trim( (string) $layout ) );
		if ( ! in_array( $layout, $allowed, true ) ) {
			$layout = 'grid';
		}

		$columns = max( 1, min( 6, absint( $columns ) ) );
		return array( $layout, $columns );
	}

	/**
	 * Render internal link mesh list HTML.
	 *
	 * @param array  $items   Array of objects/arrays with slug, label, and optional distance_label.
	 * @param array  $options Display options: layout, columns, heading, extra_class, payload.
	 * @return string
	 */
	private function render_links_markup( $items, $options ) {
		if ( empty( $items ) ) {
			return '';
		}

		$this->enqueue_frontend_assets();

		list( $layout, $columns ) = $this->normalize_layout_atts( $options['layout'], $options['columns'] );
		$extra_class              = ! empty( $options['extra_class'] ) ? ' ' . sanitize_html_class( $options['extra_class'] ) : '';

		$heading = trim( (string) $options['heading'] );
		if ( '' !== $heading && ! empty( $options['payload'] ) && is_array( $options['payload'] ) ) {
			$heading = GeoScale_Settings::interpolate( $heading, $options['payload'] );
		}

		$html = '<nav class="geoscale-links-section' . $extra_class . '" aria-label="' . esc_attr( '' !== $heading ? $heading : 'Related Locations' ) . '">';
		if ( '' !== $heading ) {
			$html .= '<h3 class="geoscale-links-heading">' . esc_html( $heading ) . '</h3>';
		}

		$list_style = ( 'grid' === $layout ) ? ' style="--geoscale-cols:' . (int) $columns . ';"' : '';
		$html      .= '<ul class="geoscale-links-list is-layout-' . esc_attr( $layout ) . '"' . $list_style . '>';

		foreach ( $items as $item ) {
			$url   = GeoScale_Router::get_route_url( $item['slug'] );
			$html .= '<li class="geoscale-link-item">';
			$html .= '<a class="geoscale-link-card" href="' . esc_url( $url ) . '">';
			$html .= '<span class="geoscale-link-label">' . esc_html( $item['label'] ) . '</span>';
			if ( ! empty( $item['distance_label'] ) ) {
				$html .= '<span class="geoscale-distance">' . esc_html( $item['distance_label'] ) . '</span>';
			}
			$html .= '</a>';
			$html .= '</li>';
		}

		$html .= '</ul></nav>';

		return $html;
	}

	/**
	 * Shortcode: [geoscale_links]
	 * Renders a deterministic internal-link directory across campaigns or filtered segments.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_links_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'           => 12,
				'columns'         => 3,
				'layout'          => 'grid',
				'task_id'         => 0,
				'scope'           => 'auto',
				'filter_field'    => '',
				'filter_value'    => '',
				'label_field'     => '',
				'label_template'  => '',
				'orderby'         => 'random',
				'exclude_current' => 'true',
				'heading'         => '',
			),
			$atts,
			'geoscale_links'
		);

		$limit           = max( 1, min( 200, absint( $atts['limit'] ) ) );
		$is_virtual      = GeoScale_Router::is_virtual_route();
		$current_slug    = $is_virtual ? GeoScale_Router::$current_route_slug : '';
		$current_payload = ( $is_virtual && ! empty( GeoScale_Router::$current_route_data->payload ) && is_array( GeoScale_Router::$current_route_data->payload ) )
			? GeoScale_Router::$current_route_data->payload
			: array();

		$scope = strtolower( trim( (string) $atts['scope'] ) );
		if ( absint( $atts['task_id'] ) > 0 ) {
			$effective_task_id = absint( $atts['task_id'] );
		} elseif ( 'all' === $scope ) {
			$effective_task_id = 0;
		} elseif ( ( 'campaign' === $scope || 'auto' === $scope ) && $is_virtual && ! empty( GeoScale_Router::$current_route_data->task_id ) ) {
			$effective_task_id = absint( GeoScale_Router::$current_route_data->task_id );
		} else {
			$effective_task_id = 0;
		}

		$filter_field = trim( (string) $atts['filter_field'] );
		$filter_value = trim( (string) $atts['filter_value'] );
		if ( '' !== $filter_field && 'current' === strtolower( $filter_value ) ) {
			if ( isset( $current_payload[ $filter_field ] ) && '' !== trim( (string) $current_payload[ $filter_field ] ) ) {
				$filter_value = trim( (string) $current_payload[ $filter_field ] );
			} else {
				return '';
			}
		}

		$exclude_current = filter_var( $atts['exclude_current'], FILTER_VALIDATE_BOOLEAN );
		$candidates      = $this->fetch_candidate_routes( $effective_task_id, 2000 );
		if ( empty( $candidates ) ) {
			return '';
		}

		$filtered = array();
		foreach ( $candidates as $row ) {
			if ( $exclude_current && '' !== $current_slug && $row->route_slug === $current_slug ) {
				continue;
			}
			if ( '' !== $filter_field && '' !== $filter_value ) {
				$row_val = isset( $row->payload[ $filter_field ] ) ? trim( (string) $row->payload[ $filter_field ] ) : '';
				if ( 0 !== strcasecmp( $row_val, $filter_value ) ) {
					continue;
				}
			}
			$filtered[] = $row;
		}

		if ( empty( $filtered ) ) {
			return '';
		}

		$orderby = strtolower( trim( (string) $atts['orderby'] ) );
		$seed    = '' !== $current_slug ? $current_slug : 'global';

		usort(
			$filtered,
			function ( $a, $b ) use ( $orderby, $seed ) {
				if ( 'slug' === $orderby ) {
					return strcmp( (string) $a->route_slug, (string) $b->route_slug );
				}
				if ( 'id' === $orderby ) {
					return (int) $a->id <=> (int) $b->id;
				}
				return strcmp( md5( $seed . ':' . $a->route_slug ), md5( $seed . ':' . $b->route_slug ) );
			}
		);

		$sliced = array_slice( $filtered, 0, $limit );
		$items  = array();
		foreach ( $sliced as $row ) {
			$items[] = array(
				'slug'  => $row->route_slug,
				'label' => $this->format_route_label( $row->route_slug, $row->payload, $atts['label_field'], $atts['label_template'] ),
			);
		}

		return $this->render_links_markup(
			$items,
			array(
				'layout'      => $atts['layout'],
				'columns'     => $atts['columns'],
				'heading'     => $atts['heading'],
				'extra_class' => 'geoscale-directory-section',
				'payload'     => $current_payload,
			)
		);
	}

	/**
	 * Shortcode: [geoscale_nearby]
	 * Renders geographically nearest routes via Haversine distance, falling back cleanly to same state/region.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_nearby_shortcode( $atts ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'limit'          => 6,
				'radius'         => 0,
				'unit'           => 'mi',
				'show_distance'  => 'true',
				'layout'         => 'grid',
				'columns'        => 3,
				'scope'          => 'campaign',
				'label_template' => '',
				'heading'        => '',
				'fallback_field' => 'state',
			),
			$atts,
			'geoscale_nearby'
		);

		$limit           = max( 1, min( 50, absint( $atts['limit'] ) ) );
		$radius          = max( 0, (float) $atts['radius'] );
		$unit            = ( 'km' === strtolower( trim( (string) $atts['unit'] ) ) ) ? 'km' : 'mi';
		$show_distance   = filter_var( $atts['show_distance'], FILTER_VALIDATE_BOOLEAN );
		$current_slug    = GeoScale_Router::$current_route_slug;
		$current_payload = ( ! empty( GeoScale_Router::$current_route_data->payload ) && is_array( GeoScale_Router::$current_route_data->payload ) )
			? GeoScale_Router::$current_route_data->payload
			: array();

		$scope             = strtolower( trim( (string) $atts['scope'] ) );
		$effective_task_id = ( 'campaign' === $scope && ! empty( GeoScale_Router::$current_route_data->task_id ) )
			? absint( GeoScale_Router::$current_route_data->task_id )
			: 0;

		$candidates = $this->fetch_candidate_routes( $effective_task_id, 2000 );
		if ( empty( $candidates ) ) {
			return '';
		}

		$current_coords = $this->extract_coordinates( $current_payload );
		$items          = array();

		if ( null !== $current_coords ) {
			$with_distance = array();
			foreach ( $candidates as $row ) {
				if ( $row->route_slug === $current_slug ) {
					continue;
				}
				$coords = $this->extract_coordinates( $row->payload );
				if ( null === $coords ) {
					continue;
				}
				$dist = self::haversine_distance( $current_coords[0], $current_coords[1], $coords[0], $coords[1], $unit );
				if ( $radius > 0 && $dist > $radius ) {
					continue;
				}
				$row->_distance  = $dist;
				$with_distance[] = $row;
			}

			if ( ! empty( $with_distance ) ) {
				usort(
					$with_distance,
					function ( $a, $b ) {
						return $a->_distance <=> $b->_distance;
					}
				);

				foreach ( array_slice( $with_distance, 0, $limit ) as $row ) {
					$items[] = array(
						'slug'           => $row->route_slug,
						'label'          => $this->format_route_label( $row->route_slug, $row->payload, '', $atts['label_template'] ),
						'distance_label' => $show_distance ? ( number_format( $row->_distance, 1 ) . ' ' . $unit ) : '',
					);
				}
			}
		}

		// Graceful fallback when coordinates are missing or yield no matches.
		if ( empty( $items ) ) {
			$fallback_field = trim( (string) $atts['fallback_field'] );
			$fallback_val   = ( '' !== $fallback_field && isset( $current_payload[ $fallback_field ] ) )
				? trim( (string) $current_payload[ $fallback_field ] )
				: '';

			$same_group = array();
			$others     = array();
			foreach ( $candidates as $row ) {
				if ( $row->route_slug === $current_slug ) {
					continue;
				}
				$row_val = ( '' !== $fallback_field && isset( $row->payload[ $fallback_field ] ) )
					? trim( (string) $row->payload[ $fallback_field ] )
					: '';
				if ( '' !== $fallback_val && 0 === strcasecmp( $row_val, $fallback_val ) ) {
					$same_group[] = $row;
				} else {
					$others[] = $row;
				}
			}

			$deterministic_sort = function ( &$arr ) use ( $current_slug ) {
				usort(
					$arr,
					function ( $a, $b ) use ( $current_slug ) {
						return strcmp( md5( $current_slug . ':' . $a->route_slug ), md5( $current_slug . ':' . $b->route_slug ) );
					}
				);
			};

			$deterministic_sort( $same_group );
			$deterministic_sort( $others );

			$fallback_rows = array_slice( array_merge( $same_group, $others ), 0, $limit );
			foreach ( $fallback_rows as $row ) {
				$items[] = array(
					'slug'  => $row->route_slug,
					'label' => $this->format_route_label( $row->route_slug, $row->payload, '', $atts['label_template'] ),
				);
			}
		}

		return $this->render_links_markup(
			$items,
			array(
				'layout'      => $atts['layout'],
				'columns'     => $atts['columns'],
				'heading'     => $atts['heading'],
				'extra_class' => 'geoscale-nearby-section',
				'payload'     => $current_payload,
			)
		);
	}

	/**
	 * Shortcode: [geoscale_breadcrumbs]
	 * Renders semantic breadcrumb navigation for the active virtual route.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_breadcrumbs_shortcode( $atts ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'home_label'    => 'Home',
				'parent_label'  => '',
				'parent_url'    => '',
				'separator'     => '/',
				'group_field'   => '',
				'current_label' => '',
			),
			$atts,
			'geoscale_breadcrumbs'
		);

		$this->enqueue_frontend_assets();

		$current_slug    = GeoScale_Router::$current_route_slug;
		$current_payload = ( ! empty( GeoScale_Router::$current_route_data->payload ) && is_array( GeoScale_Router::$current_route_data->payload ) )
			? GeoScale_Router::$current_route_data->payload
			: array();

		$prefix       = GeoScale_Settings::get_url_prefix();
		$parent_label = trim( (string) $atts['parent_label'] );
		if ( '' === $parent_label ) {
			$parent_label = trim( (string) GeoScale_Settings::get( 'breadcrumb_parent_label' ) );
		}
		if ( '' === $parent_label ) {
			$parent_label = ucwords( str_replace( array( '-', '_' ), ' ', $prefix ) );
		}

		$parent_url = trim( (string) $atts['parent_url'] );
		if ( '' === $parent_url ) {
			$parent_url = trim( (string) GeoScale_Settings::get( 'breadcrumb_parent_url' ) );
		}
		if ( '' === $parent_url ) {
			$parent_url = user_trailingslashit( home_url( $prefix ) );
		}

		$current_label = trim( (string) $atts['current_label'] );
		if ( '' !== $current_label ) {
			$current_label = trim( wp_strip_all_tags( GeoScale_Settings::interpolate( $current_label, $current_payload ) ) );
		}
		if ( '' === $current_label ) {
			$current_label = $this->format_route_label( $current_slug, $current_payload );
		}

		$crumbs = array(
			array(
				'label' => '' !== trim( (string) $atts['home_label'] ) ? trim( (string) $atts['home_label'] ) : 'Home',
				'url'   => home_url( '/' ),
			),
			array(
				'label' => $parent_label,
				'url'   => $parent_url,
			),
		);

		$group_field = trim( (string) $atts['group_field'] );
		if ( '' !== $group_field && ! empty( $current_payload[ $group_field ] ) ) {
			$crumbs[] = array(
				'label' => trim( wp_strip_all_tags( (string) $current_payload[ $group_field ] ) ),
				'url'   => '',
			);
		}

		$crumbs[] = array(
			'label'   => $current_label,
			'url'     => '',
			'current' => true,
		);

		$separator = trim( (string) $atts['separator'] );
		if ( '' === $separator ) {
			$separator = '/';
		}

		$html  = '<nav class="geoscale-breadcrumbs" aria-label="Breadcrumb">';
		$html .= '<ol class="geoscale-breadcrumb-list">';
		$total = count( $crumbs );

		foreach ( $crumbs as $idx => $crumb ) {
			$is_current = ! empty( $crumb['current'] );
			$html      .= '<li class="geoscale-breadcrumb-item' . ( $is_current ? ' is-current' : '' ) . '">';

			if ( $is_current ) {
				$html .= '<span aria-current="page">' . esc_html( $crumb['label'] ) . '</span>';
			} elseif ( ! empty( $crumb['url'] ) ) {
				$html .= '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['label'] ) . '</a>';
			} else {
				$html .= '<span>' . esc_html( $crumb['label'] ) . '</span>';
			}

			if ( $idx < $total - 1 ) {
				$html .= '<span class="geoscale-breadcrumb-separator" aria-hidden="true">' . esc_html( $separator ) . '</span>';
			}

			$html .= '</li>';
		}

		$html .= '</ol></nav>';

		return $html;
	}
}
