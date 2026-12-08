<?php
/**
 * The Virtual Routing Engine
 *
 * @package WP_GeoScale
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

class GeoScale_Router {

	/**
	 * Holds the decoded JSON payload for the current virtual route.
	 *
	 * @var array|null
	 */
	public static $current_route_data = null;

	/**
	 * Holds the active virtual route slug.
	 *
	 * @var string
	 */
	public static $current_route_slug = '';

	/**
	 * Check if the current request is rendering an active GeoScale virtual route.
	 *
	 * @return bool
	 */
	public static function is_virtual_route() {
		return ! empty( self::$current_route_slug ) && ! empty( self::$current_route_data );
	}

	/**
	 * Get the full public URL for the currently active virtual route.
	 *
	 * @return string
	 */
	public static function get_current_url() {
		if ( ! self::is_virtual_route() ) {
			return '';
		}
		return self::get_route_url( self::$current_route_slug );
	}

	/**
	 * Build the full public URL for any route slug using the configured URL prefix.
	 *
	 * @param string $slug Route slug.
	 * @return string
	 */
	public static function get_route_url( $slug ) {
		$prefix = GeoScale_Settings::get_url_prefix();
		return user_trailingslashit( home_url( $prefix . '/' . ltrim( (string) $slug, '/' ) ) );
	}

	/**
	 * Initialize routing hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'intercept_request' ) );
		add_filter( 'template_include', array( $this, 'load_master_template' ) );
		add_action( 'save_post', array( $this, 'purge_cache_on_save' ) );
	}

	/**
	 * Register custom rewrite rule.
	 */
	public function add_rewrite_rules() {
		$prefix = GeoScale_Settings::get_url_prefix();
		add_rewrite_rule(
			'^' . preg_quote( $prefix, '/' ) . '/([^/]+)/?$',
			'index.php?geoscale_route=$matches[1]',
			'top'
		);
	}

	/**
	 * Register custom query variable.
	 */
	public function add_query_vars( $vars ) {
		$vars[] = 'geoscale_route';
		return $vars;
	}

	/**
	 * Perform highly optimized lookup and handle HTTP headers.
	 */
	public function intercept_request() {
		$route_slug = get_query_var( 'geoscale_route' );

		if ( empty( $route_slug ) ) {
			return;
		}

		$route_data = $this->get_route_data( $route_slug );

		if ( ! $route_data ) {
			// If not found, force WordPress 404.
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		// Found! Store slug and payload in memory for shortcodes and SEO tags.
		self::$current_route_slug = $route_slug;
		self::$current_route_data = $route_data;

		// The virtual pages must return a 200 OK HTTP status code.
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
	}

	/**
	 * Retrieve route data from object cache or database.
	 *
	 * @param string $route_slug
	 * @return object|false
	 */
	private function get_route_data( $route_slug ) {
		$cache_key   = 'geoscale_route_' . md5( $route_slug );
		$cache_group = 'geoscale';
		
		$route_data = wp_cache_get( $cache_key, $cache_group );

		if ( false === $route_data ) {
			global $wpdb;
			$table_name = GeoScale_DB::get_table_name();

			// Highly optimized lookup against UNIQUE KEY index
			$safe_table = esc_sql( $table_name );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$sql = $wpdb->prepare( "SELECT task_id, template_post_id, dynamic_data FROM `{$safe_table}` WHERE route_slug = %s AND is_active = 1 LIMIT 1", $route_slug );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
			$route_data = $wpdb->get_row( $sql );

			if ( ! $route_data ) {
				// Cache 'not_found' to bypass MySQL on repeat 404s
				wp_cache_set( $cache_key, 'not_found', $cache_group, 3600 );
			} else {
				// Decode the JSON payload immediately for memory
				$route_data->payload = json_decode( $route_data->dynamic_data, true );
				wp_cache_set( $cache_key, $route_data, $cache_group, 12 * HOUR_IN_SECONDS );
			}
		}

		if ( 'not_found' === $route_data ) {
			return false;
		}

		return $route_data;
	}

	/**
	 * Swap the template to the master template.
	 */
	public function load_master_template( $template ) {
		$route_slug = get_query_var( 'geoscale_route' );

		if ( empty( $route_slug ) || ! self::$current_route_data ) {
			return $template;
		}

		$template_post_id = self::$current_route_data->template_post_id;
		$post = get_post( $template_post_id );

		if ( $post ) {
			// Setup global post data so the template functions correctly
			global $wp_query;
			$wp_query->queried_object = $post;
			$wp_query->queried_object_id = $post->ID;
			$wp_query->post = $post;
			$wp_query->posts = array( $post );
			$wp_query->post_count = 1;
			$wp_query->is_404 = false;
			$wp_query->is_page = ( 'page' === $post->post_type );
			$wp_query->is_single = ( 'post' === $post->post_type );
			$wp_query->is_singular = true;

			// Check for custom assigned template
			$custom_template = get_page_template_slug( $post->ID );
			if ( $custom_template ) {
				$located = locate_template( $custom_template );
				if ( ! empty( $located ) ) {
					return $located;
				}
			}

			// Fallback to standard hierarchy
			if ( 'page' === $post->post_type ) {
				$located = get_query_template( 'page' );
				if ( $located ) {
					return $located;
				}
			} else {
				$located = get_query_template( 'single' );
				if ( $located ) {
					return $located;
				}
			}
		}
		
		return $template;
	}

	/**
	 * Purge object cache for virtual routes when their master template is updated.
	 */
	public function purge_cache_on_save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		global $wpdb;
		$table_name = GeoScale_DB::get_table_name();

		$safe_table = esc_sql( $table_name );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$routes = $wpdb->get_col( $wpdb->prepare( "SELECT route_slug FROM `{$safe_table}` WHERE template_post_id = %d", $post_id ) );

		if ( ! empty( $routes ) ) {
			foreach ( $routes as $slug ) {
				$cache_key = 'geoscale_route_' . md5( $slug );
				wp_cache_delete( $cache_key, 'geoscale' );
			}
		}
	}

	/**
	 * Purge object cache for all routes belonging to a campaign task.
	 *
	 * @param int $task_id Campaign task ID.
	 */
	public static function purge_task_cache( $task_id ) {
		global $wpdb;
		$table_name = GeoScale_DB::get_table_name();
		$safe_table = esc_sql( $table_name );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$routes = $wpdb->get_col( $wpdb->prepare( "SELECT route_slug FROM `{$safe_table}` WHERE task_id = %d", absint( $task_id ) ) );

		if ( ! empty( $routes ) ) {
			foreach ( $routes as $slug ) {
				$cache_key = 'geoscale_route_' . md5( $slug );
				wp_cache_delete( $cache_key, 'geoscale' );
			}
		}

		self::bump_cache_version();
	}

	/**
	 * Retrieve the current object-cache version token for collection queries.
	 *
	 * @return string
	 */
	public static function get_cache_version() {
		return (string) get_option( 'geoscale_cache_version', '1' );
	}

	/**
	 * Bump the collection object-cache version token so cached link lists refresh cleanly.
	 */
	public static function bump_cache_version() {
		update_option( 'geoscale_cache_version', (string) time() . '_' . wp_rand( 100, 999 ) );
	}
}
