<?php
/**
 * Shortcode and Gutenberg block placeholder engine for dynamic content.
 *
 * @package GeoScale
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

class GeoScale_Shortcodes {

	/**
	 * Initialize shortcode and block rendering hooks.
	 */
	public function init() {
		add_shortcode( 'geoscale', array( $this, 'render_shortcode' ) );
		add_filter( 'render_block', array( $this, 'interpolate_block_content' ), 10, 2 );
	}

	/**
	 * Render the [geoscale] shortcode.
	 * Example usage: [geoscale field="city_name" default="Anywhere" format="ucwords"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'field'   => '',
				'default' => '',
				'format'  => '',
			),
			$atts,
			'geoscale'
		);

		if ( empty( $atts['field'] ) ) {
			return '';
		}

		$value = $atts['default'];

		// Ensure we are on a virtual route and the payload exists in memory.
		if ( ! empty( GeoScale_Router::$current_route_data ) && ! empty( GeoScale_Router::$current_route_data->payload ) ) {
			$payload = GeoScale_Router::$current_route_data->payload;

			if ( isset( $payload[ $atts['field'] ] ) && '' !== (string) $payload[ $atts['field'] ] ) {
				$value = $payload[ $atts['field'] ];
			}
		}

		$value = $this->apply_format( (string) $value, $atts['format'] );

		return wp_kses_post( $value );
	}

	/**
	 * Apply optional formatting transform to rendered field values.
	 *
	 * @param string $value  Raw value.
	 * @param string $format Format specifier (number, upper, lower, ucwords).
	 * @return string
	 */
	private function apply_format( $value, $format ) {
		switch ( strtolower( trim( (string) $format ) ) ) {
			case 'number':
				return is_numeric( $value ) ? number_format_i18n( (float) $value ) : $value;
			case 'upper':
				return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $value ) : strtoupper( $value );
			case 'lower':
				return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
			case 'ucwords':
				return ucwords( strtolower( $value ) );
			default:
				return $value;
		}
	}

	/**
	 * Interpolate {field_name} tokens and [geoscale] shortcodes in Gutenberg block output on virtual routes.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block array.
	 * @return string
	 */
	public function interpolate_block_content( $block_content, $block ) {
		if ( empty( $block_content ) || ! GeoScale_Router::is_virtual_route() || ! GeoScale_Settings::get( 'enable_block_placeholders' ) ) {
			return $block_content;
		}

		$payload = ! empty( GeoScale_Router::$current_route_data->payload ) && is_array( GeoScale_Router::$current_route_data->payload )
			? GeoScale_Router::$current_route_data->payload
			: array();

		if ( ! empty( $payload ) && false !== strpos( $block_content, '{' ) ) {
			$block_content = preg_replace_callback(
				'/\{([a-zA-Z0-9_-]+)\}/',
				function ( $matches ) use ( $payload ) {
					$key = $matches[1];
					if ( array_key_exists( $key, $payload ) ) {
						return wp_kses_post( (string) $payload[ $key ] );
					}
					return $matches[0];
				},
				$block_content
			);
		}

		if ( false !== strpos( $block_content, '[geoscale' ) ) {
			$block_content = do_shortcode( $block_content );
		}

		return $block_content;
	}
}
