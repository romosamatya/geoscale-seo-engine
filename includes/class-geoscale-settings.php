<?php
/**
 * Plugin Settings and Placeholder Interpolation Engine.
 *
 * @package GeoScale
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class GeoScale_Settings {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'geoscale_settings';

	/**
	 * Allowed Schema.org types.
	 *
	 * @var array
	 */
	const ALLOWED_SCHEMA_TYPES = array( 'LocalBusiness', 'Service', 'WebPage' );

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'url_prefix'                => 'locations',
			'enable_sitemap'            => true,
			'enable_schema'             => true,
			'schema_type'               => 'LocalBusiness',
			'enable_opengraph'          => true,
			'enable_block_placeholders' => true,
			'enable_breadcrumbs_schema' => true,
			'breadcrumb_parent_label'   => '',
			'breadcrumb_parent_url'     => '',
			'default_title_template'    => '',
			'default_desc_template'     => '',
		);
	}

	/**
	 * Return all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Return a single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed|null
	 */
	public static function get( $key ) {
		$all = self::get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Return sanitized non-empty URL prefix slug.
	 *
	 * @return string
	 */
	public static function get_url_prefix() {
		$prefix = sanitize_title( (string) self::get( 'url_prefix' ) );
		return ! empty( $prefix ) ? $prefix : 'locations';
	}

	/**
	 * Sanitize, save settings, and flush rewrite rules if URL prefix changed.
	 *
	 * @param array $raw Raw input array.
	 * @return array Sanitized settings.
	 */
	public static function update( $raw ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$previous_prefix = self::get_url_prefix();
		$defaults        = self::get_defaults();

		$url_prefix = isset( $raw['url_prefix'] ) ? sanitize_title( $raw['url_prefix'] ) : $defaults['url_prefix'];
		if ( empty( $url_prefix ) ) {
			$url_prefix = 'locations';
		}

		$schema_type = isset( $raw['schema_type'] ) ? sanitize_text_field( $raw['schema_type'] ) : $defaults['schema_type'];
		if ( ! in_array( $schema_type, self::ALLOWED_SCHEMA_TYPES, true ) ) {
			$schema_type = $defaults['schema_type'];
		}

		$sanitized = array(
			'url_prefix'                => $url_prefix,
			'enable_sitemap'            => isset( $raw['enable_sitemap'] ) ? (bool) $raw['enable_sitemap'] : $defaults['enable_sitemap'],
			'enable_schema'             => isset( $raw['enable_schema'] ) ? (bool) $raw['enable_schema'] : $defaults['enable_schema'],
			'schema_type'               => $schema_type,
			'enable_opengraph'          => isset( $raw['enable_opengraph'] ) ? (bool) $raw['enable_opengraph'] : $defaults['enable_opengraph'],
			'enable_block_placeholders' => isset( $raw['enable_block_placeholders'] ) ? (bool) $raw['enable_block_placeholders'] : $defaults['enable_block_placeholders'],
			'enable_breadcrumbs_schema' => isset( $raw['enable_breadcrumbs_schema'] ) ? (bool) $raw['enable_breadcrumbs_schema'] : $defaults['enable_breadcrumbs_schema'],
			'breadcrumb_parent_label'   => isset( $raw['breadcrumb_parent_label'] ) ? sanitize_text_field( $raw['breadcrumb_parent_label'] ) : $defaults['breadcrumb_parent_label'],
			'breadcrumb_parent_url'     => ! empty( $raw['breadcrumb_parent_url'] ) ? esc_url_raw( $raw['breadcrumb_parent_url'] ) : '',
			'default_title_template'    => isset( $raw['default_title_template'] ) ? sanitize_text_field( $raw['default_title_template'] ) : $defaults['default_title_template'],
			'default_desc_template'     => isset( $raw['default_desc_template'] ) ? sanitize_text_field( $raw['default_desc_template'] ) : $defaults['default_desc_template'],
		);

		update_option( self::OPTION_NAME, $sanitized );

		if ( $previous_prefix !== $url_prefix && class_exists( 'GeoScale_Router' ) ) {
			$router = new GeoScale_Router();
			$router->add_rewrite_rules();
			flush_rewrite_rules();
			GeoScale_Router::bump_cache_version();
		}

		return $sanitized;
	}

	/**
	 * Interpolate {field_name} placeholders against a payload array.
	 * Unmatched tokens are preserved untouched.
	 *
	 * @param string $template Template string containing {key} tokens.
	 * @param array  $payload  Associative payload data.
	 * @return string
	 */
	public static function interpolate( $template, $payload ) {
		if ( empty( $template ) || ! is_string( $template ) || ! is_array( $payload ) || empty( $payload ) ) {
			return (string) $template;
		}

		return preg_replace_callback(
			'/\{([a-zA-Z0-9_-]+)\}/',
			function ( $matches ) use ( $payload ) {
				$key = $matches[1];
				if ( array_key_exists( $key, $payload ) ) {
					return (string) $payload[ $key ];
				}
				return $matches[0];
			},
			$template
		);
	}
}
