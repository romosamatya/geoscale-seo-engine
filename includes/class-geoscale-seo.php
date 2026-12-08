<?php
/**
 * On-Page SEO Engine: Titles, Meta Tags, Canonicals, OpenGraph, and JSON-LD Schema.
 *
 * @package GeoScale
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class GeoScale_SEO {

	/**
	 * Register SEO hooks.
	 */
	public function init() {
		// Document & Template Titles.
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
		add_filter( 'document_title_parts', array( $this, 'filter_document_title_parts' ), 20 );
		add_filter( 'the_title', array( $this, 'filter_the_title' ), 10, 2 );

		// Canonical URL.
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical_url' ), 20, 2 );

		// Yoast SEO compatibility.
		add_filter( 'wpseo_title', array( $this, 'filter_seo_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( $this, 'filter_seo_description' ), 20 );
		add_filter( 'wpseo_canonical', array( $this, 'filter_seo_canonical' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( $this, 'filter_seo_title' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( $this, 'filter_seo_description' ), 20 );
		add_filter( 'wpseo_opengraph_url', array( $this, 'filter_seo_canonical' ), 20 );

		// Rank Math SEO compatibility.
		add_filter( 'rank_math/frontend/title', array( $this, 'filter_seo_title' ), 20 );
		add_filter( 'rank_math/frontend/description', array( $this, 'filter_seo_description' ), 20 );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'filter_seo_canonical' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/og_title', array( $this, 'filter_seo_title' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/og_description', array( $this, 'filter_seo_description' ), 20 );
		add_filter( 'rank_math/opengraph/url', array( $this, 'filter_seo_canonical' ), 20 );

		// All in One SEO compatibility.
		add_filter( 'aioseo_title', array( $this, 'filter_seo_title' ), 20 );
		add_filter( 'aioseo_description', array( $this, 'filter_seo_description' ), 20 );
		add_filter( 'aioseo_canonical_url', array( $this, 'filter_seo_canonical' ), 20 );

		// Head tags & structured data.
		add_action( 'wp_head', array( $this, 'output_meta_tags' ), 5 );
		add_action( 'wp_head', array( $this, 'output_schema_json_ld' ), 20 );
		add_action( 'wp_head', array( $this, 'output_breadcrumb_schema_json_ld' ), 21 );
	}

	/**
	 * Retrieve current route payload array safely.
	 *
	 * @return array
	 */
	private function get_payload() {
		if ( ! GeoScale_Router::is_virtual_route() || empty( GeoScale_Router::$current_route_data->payload ) || ! is_array( GeoScale_Router::$current_route_data->payload ) ) {
			return array();
		}

		return GeoScale_Router::$current_route_data->payload;
	}

	/**
	 * Resolve first non-empty key from payload.
	 *
	 * @param array $payload Payload array.
	 * @param array $keys    Candidate keys.
	 * @return string
	 */
	private function first_payload_value( $payload, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && '' !== trim( (string) $payload[ $key ] ) ) {
				return (string) $payload[ $key ];
			}
		}
		return '';
	}

	/**
	 * Build dynamic SEO title for the active virtual route.
	 *
	 * @return string
	 */
	public function get_dynamic_title() {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return '';
		}

		$payload = $this->get_payload();
		$title   = $this->first_payload_value( $payload, array( 'seo_title', 'meta_title', 'page_title' ) );

		if ( '' === $title ) {
			$template = (string) GeoScale_Settings::get( 'default_title_template' );
			if ( '' !== trim( $template ) ) {
				$title = GeoScale_Settings::interpolate( $template, $payload );
			}
		}

		if ( '' === $title ) {
			$city = $this->first_payload_value( $payload, array( 'city_name', 'city' ) );
			if ( '' !== $city ) {
				$template_post = get_post( GeoScale_Router::$current_route_data->template_post_id );
				$base_title    = $template_post ? $template_post->post_title : get_bloginfo( 'name' );
				$state         = $this->first_payload_value( $payload, array( 'state', 'region' ) );
				$location      = '' !== $state ? $city . ', ' . $state : $city;
				$title         = $base_title . ' – ' . $location;
			}
		}

		return trim( wp_strip_all_tags( $title ) );
	}

	/**
	 * Build dynamic meta description for the active virtual route.
	 *
	 * @return string
	 */
	public function get_dynamic_description() {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return '';
		}

		$payload = $this->get_payload();
		$desc    = $this->first_payload_value( $payload, array( 'seo_description', 'meta_description', 'description' ) );

		if ( '' === $desc ) {
			$template = (string) GeoScale_Settings::get( 'default_desc_template' );
			if ( '' !== trim( $template ) ) {
				$desc = GeoScale_Settings::interpolate( $template, $payload );
			}
		}

		return trim( wp_strip_all_tags( $desc ) );
	}

	/**
	 * Filter pre_get_document_title.
	 *
	 * @param string $title Current title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return $title;
		}

		$dynamic_title = $this->get_dynamic_title();
		if ( '' !== $dynamic_title ) {
			return $dynamic_title . ' – ' . get_bloginfo( 'name' );
		}

		return $title;
	}

	/**
	 * Filter document_title_parts as fallback.
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public function filter_document_title_parts( $parts ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return $parts;
		}

		$dynamic_title = $this->get_dynamic_title();
		if ( '' !== $dynamic_title ) {
			$parts['title'] = $dynamic_title;
		}

		return $parts;
	}

	/**
	 * Resolve [geoscale] shortcodes and {field} placeholders inside template post title.
	 *
	 * @param string $title   Post title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public function filter_the_title( $title, $post_id = 0 ) {
		if ( ! GeoScale_Router::is_virtual_route() || ! in_the_loop() ) {
			return $title;
		}

		$template_id = (int) GeoScale_Router::$current_route_data->template_post_id;
		if ( (int) $post_id !== $template_id ) {
			return $title;
		}

		$payload = $this->get_payload();
		$title   = GeoScale_Settings::interpolate( $title, $payload );

		if ( false !== strpos( $title, '[geoscale' ) ) {
			$title = do_shortcode( $title );
		}

		return $title;
	}

	/**
	 * Filter WordPress canonical URL for virtual routes.
	 *
	 * @param string       $canonical_url Existing canonical URL.
	 * @param WP_Post|null $post          Post object.
	 * @return string
	 */
	public function filter_canonical_url( $canonical_url, $post = null ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return $canonical_url;
		}

		$virtual_url = GeoScale_Router::get_current_url();
		return '' !== $virtual_url ? $virtual_url : $canonical_url;
	}

	/**
	 * Compatibility filter for external SEO plugin titles.
	 *
	 * @param string $title Existing SEO title.
	 * @return string
	 */
	public function filter_seo_title( $title ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return $title;
		}

		$dynamic = $this->get_dynamic_title();
		return '' !== $dynamic ? $dynamic : $title;
	}

	/**
	 * Compatibility filter for external SEO plugin descriptions.
	 *
	 * @param string $desc Existing SEO description.
	 * @return string
	 */
	public function filter_seo_description( $desc ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return $desc;
		}

		$dynamic = $this->get_dynamic_description();
		return '' !== $dynamic ? $dynamic : $desc;
	}

	/**
	 * Compatibility filter for external SEO plugin canonical/OG URLs.
	 *
	 * @param string $url Existing URL.
	 * @return string
	 */
	public function filter_seo_canonical( $url ) {
		if ( ! GeoScale_Router::is_virtual_route() ) {
			return $url;
		}

		$virtual_url = GeoScale_Router::get_current_url();
		return '' !== $virtual_url ? $virtual_url : $url;
	}

	/**
	 * Detect whether Yoast SEO, Rank Math, or AIOSEO is active.
	 *
	 * @return bool
	 */
	public function has_external_seo_plugin() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * Output meta description and OpenGraph/Twitter tags in wp_head when no external SEO plugin owns them.
	 */
	public function output_meta_tags() {
		if ( ! GeoScale_Router::is_virtual_route() || $this->has_external_seo_plugin() ) {
			return;
		}

		$title = $this->get_dynamic_title();
		if ( '' === $title ) {
			$title = wp_get_document_title();
		}

		$desc = $this->get_dynamic_description();
		$url  = GeoScale_Router::get_current_url();

		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}

		if ( GeoScale_Settings::get( 'enable_opengraph' ) ) {
			echo '<meta property="og:type" content="website" />' . "\n";
			if ( '' !== $title ) {
				echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
			}
			if ( '' !== $desc ) {
				echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
			}
			if ( '' !== $url ) {
				echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
			}
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
			if ( '' !== $title ) {
				echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
			}
			if ( '' !== $desc ) {
				echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '" />' . "\n";
			}
		}
	}

	/**
	 * Output Schema.org JSON-LD structured data in wp_head.
	 */
	public function output_schema_json_ld() {
		if ( ! GeoScale_Router::is_virtual_route() || ! GeoScale_Settings::get( 'enable_schema' ) ) {
			return;
		}

		$payload     = $this->get_payload();
		$schema_type = $this->first_payload_value( $payload, array( 'schema_type' ) );
		if ( ! in_array( $schema_type, GeoScale_Settings::ALLOWED_SCHEMA_TYPES, true ) ) {
			$schema_type = (string) GeoScale_Settings::get( 'schema_type' );
		}
		if ( ! in_array( $schema_type, GeoScale_Settings::ALLOWED_SCHEMA_TYPES, true ) ) {
			$schema_type = 'LocalBusiness';
		}

		$title   = $this->get_dynamic_title();
		$desc    = $this->get_dynamic_description();
		$url     = GeoScale_Router::get_current_url();
		$city    = $this->first_payload_value( $payload, array( 'city_name', 'city' ) );
		$state   = $this->first_payload_value( $payload, array( 'state', 'region' ) );
		$zip     = $this->first_payload_value( $payload, array( 'zip', 'postal_code' ) );
		$country = $this->first_payload_value( $payload, array( 'country' ) );
		$phone   = $this->first_payload_value( $payload, array( 'local_phone', 'phone' ) );
		$email   = $this->first_payload_value( $payload, array( 'email' ) );
		$lat     = $this->first_payload_value( $payload, array( 'lat', 'latitude' ) );
		$lng     = $this->first_payload_value( $payload, array( 'lng', 'longitude' ) );
		$service = $this->first_payload_value( $payload, array( 'service_name', 'service' ) );
		$price   = $this->first_payload_value( $payload, array( 'price_range' ) );

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => $schema_type,
			'name'     => '' !== $title ? $title : get_bloginfo( 'name' ),
			'url'      => $url,
		);

		if ( '' !== $desc ) {
			$schema['description'] = $desc;
		}

		$address = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'addressLocality' => $city,
				'addressRegion'   => $state,
				'postalCode'      => $zip,
				'addressCountry'  => $country,
			),
			function ( $val ) {
				return '' !== $val;
			}
		);

		if ( count( $address ) > 1 ) {
			if ( 'LocalBusiness' === $schema_type ) {
				$schema['address'] = $address;
			} elseif ( 'Service' === $schema_type ) {
				$schema['areaServed'] = array_filter(
					array(
						'@type' => 'Place',
						'name'  => trim( $city . ( '' !== $state ? ', ' . $state : '' ) ),
					)
				);
			}
		}

		if ( 'LocalBusiness' === $schema_type ) {
			if ( '' !== $phone ) {
				$schema['telephone'] = $phone;
			}
			if ( '' !== $email ) {
				$schema['email'] = $email;
			}
			if ( '' !== $price ) {
				$schema['priceRange'] = $price;
			}
			if ( '' !== $lat && '' !== $lng && is_numeric( $lat ) && is_numeric( $lng ) ) {
				$schema['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $lat,
					'longitude' => (float) $lng,
				);
			}
		} elseif ( 'Service' === $schema_type ) {
			if ( '' !== $service ) {
				$schema['serviceType'] = $service;
			}
			$schema['provider'] = array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => home_url( '/' ),
			);
		}

		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}

	/**
	 * Build Schema.org BreadcrumbList structured data for the active virtual route.
	 *
	 * @return array
	 */
	public function build_breadcrumb_schema() {
		$prefix       = GeoScale_Settings::get_url_prefix();
		$parent_label = trim( (string) GeoScale_Settings::get( 'breadcrumb_parent_label' ) );
		if ( '' === $parent_label ) {
			$parent_label = ucwords( str_replace( array( '-', '_' ), ' ', $prefix ) );
		}

		$parent_url = trim( (string) GeoScale_Settings::get( 'breadcrumb_parent_url' ) );
		if ( '' === $parent_url ) {
			$parent_url = user_trailingslashit( home_url( $prefix ) );
		}

		$payload = $this->get_payload();
		$city    = $this->first_payload_value( $payload, array( 'city_name', 'city' ) );
		$state   = $this->first_payload_value( $payload, array( 'state', 'region' ) );
		if ( '' !== $city ) {
			$current_label = '' !== $state ? $city . ', ' . $state : $city;
		} else {
			$current_label = $this->get_dynamic_title();
		}
		if ( '' === $current_label ) {
			$current_label = ucwords( str_replace( array( '-', '_' ), ' ', GeoScale_Router::$current_route_slug ) );
		}

		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'Home',
					'item'     => home_url( '/' ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => $parent_label,
					'item'     => $parent_url,
				),
				array(
					'@type'    => 'ListItem',
					'position' => 3,
					'name'     => $current_label,
					'item'     => GeoScale_Router::get_current_url(),
				),
			),
		);
	}

	/**
	 * Output Schema.org BreadcrumbList JSON-LD in wp_head.
	 */
	public function output_breadcrumb_schema_json_ld() {
		if ( ! GeoScale_Router::is_virtual_route() || ! GeoScale_Settings::get( 'enable_breadcrumbs_schema' ) ) {
			return;
		}

		$schema = $this->build_breadcrumb_schema();
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}
}
