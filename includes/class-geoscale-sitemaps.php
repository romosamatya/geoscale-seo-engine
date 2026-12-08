<?php
/**
 * Native WordPress XML Sitemaps Integration for Virtual Routes.
 *
 * @package GeoScale
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class GeoScale_Sitemaps {

	/**
	 * Hook sitemap registration.
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_provider' ), 15 );
	}

	/**
	 * Register the GeoScale provider with WordPress Core Sitemaps.
	 */
	public function register_provider() {
		if ( ! GeoScale_Settings::get( 'enable_sitemap' ) ) {
			return;
		}

		if ( function_exists( 'wp_register_sitemap_provider' ) && class_exists( 'WP_Sitemaps_Provider' ) ) {
			wp_register_sitemap_provider( 'geoscale', new GeoScale_Sitemaps_Provider() );
		}
	}
}

if ( class_exists( 'WP_Sitemaps_Provider' ) ) {

	class GeoScale_Sitemaps_Provider extends WP_Sitemaps_Provider {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->name        = 'geoscale';
			$this->object_type = 'geoscale_route';
		}

		/**
		 * Check whether the routes database table exists.
		 *
		 * @return bool
		 */
		private function table_exists() {
			global $wpdb;
			$table_name = GeoScale_DB::get_table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name;
		}

		/**
		 * Return a paginated list of sitemap entries for active routes.
		 *
		 * @param int    $page_num       Page of results.
		 * @param string $object_subtype Optional subtype.
		 * @return array
		 */
		public function get_url_list( $page_num, $object_subtype = '' ) {
			if ( ! $this->table_exists() ) {
				return array();
			}

			global $wpdb;
			$table_name = GeoScale_DB::get_table_name();
			$safe_table = esc_sql( $table_name );
			$max_urls   = wp_sitemaps_get_max_urls( $this->object_type );
			$offset     = max( 0, ( (int) $page_num - 1 ) * $max_urls );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$slugs = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT route_slug FROM `{$safe_table}` WHERE is_active = 1 ORDER BY id ASC LIMIT %d OFFSET %d",
					$max_urls,
					$offset
				)
			);

			$url_list = array();
			if ( ! empty( $slugs ) ) {
				foreach ( $slugs as $slug ) {
					$url_list[] = array(
						'loc' => GeoScale_Router::get_route_url( $slug ),
					);
				}
			}

			return $url_list;
		}

		/**
		 * Return maximum number of sitemap pages for active routes.
		 *
		 * @param string $object_subtype Optional subtype.
		 * @return int
		 */
		public function get_max_num_pages( $object_subtype = '' ) {
			if ( ! $this->table_exists() ) {
				return 0;
			}

			global $wpdb;
			$table_name = GeoScale_DB::get_table_name();
			$safe_table = esc_sql( $table_name );
			$max_urls   = wp_sitemaps_get_max_urls( $this->object_type );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = (int) $wpdb->get_var( "SELECT COUNT(id) FROM `{$safe_table}` WHERE is_active = 1" );

			if ( $total <= 0 || $max_urls <= 0 ) {
				return 0;
			}

			return (int) ceil( $total / $max_urls );
		}
	}
}
