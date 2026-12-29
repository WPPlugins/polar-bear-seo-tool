<?php
/**
 * Local SEO for one business location: LocalBusiness structured data
 * (address, geo, phone, opening hours) and a block / shortcode that prints
 * the same details on the page.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\Local;

use PolarBear\SeoTool\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * LocalSeo.
 */
final class LocalSeo {

	/**
	 * Days in schema.org order.
	 */
	const DAYS = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

	/**
	 * Registers the shortcode and block.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Registers the shortcode and block.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'pbseo_business', array( self::class, 'shortcode' ) );
	}

	/**
	 * Business types (schema.org) offered in the settings.
	 *
	 * @return string[]
	 */
	public static function business_types() {
		$types = array(
			'LocalBusiness',
			'ProfessionalService',
			'Store',
			'OnlineStore',
			'Restaurant',
			'CafeOrCoffeeShop',
			'Bakery',
			'BarOrPub',
			'FastFoodRestaurant',
			'Dentist',
			'Physician',
			'MedicalClinic',
			'Pharmacy',
			'Optician',
			'VeterinaryCare',
			'LegalService',
			'Attorney',
			'Notary',
			'AccountingService',
			'FinancialService',
			'InsuranceAgency',
			'RealEstateAgent',
			'AutoRepair',
			'AutoDealer',
			'BeautySalon',
			'HairSalon',
			'DaySpa',
			'HealthClub',
			'Hotel',
			'TravelAgency',
			'ChildCare',
			'HomeAndConstructionBusiness',
			'Electrician',
			'Plumber',
			'GeneralContractor',
			'HVACBusiness',
			'MovingCompany',
			'ClothingStore',
			'ElectronicsStore',
			'FurnitureStore',
			'GroceryStore',
			'HardwareStore',
			'JewelryStore',
			'BookStore',
			'Florist',
			'EntertainmentBusiness',
			'SportsActivityLocation',
			'EmploymentAgency',
			'InternetCafe',
			'Library',
		);
		/**
		 * Filters the business types offered for Local SEO.
		 *
		 * @param string[] $types schema.org LocalBusiness types.
		 */
		return array_values( array_filter( (array) apply_filters( 'pbseo_local_business_types', $types ), 'is_string' ) );
	}

	/**
	 * Cleans the opening hours list.
	 *
	 * @param mixed $value Raw value.
	 * @return array[]
	 */
	public static function sanitize_hours( $value ) {
		$out = array();
		foreach ( array_slice( (array) $value, 0, 20 ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$days   = array_values( array_intersect( self::DAYS, (array) ( isset( $row['days'] ) ? $row['days'] : array() ) ) );
			$opens  = isset( $row['opens'] ) ? (string) $row['opens'] : '';
			$closes = isset( $row['closes'] ) ? (string) $row['closes'] : '';
			if ( ! $days || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $opens ) || ! preg_match( '/^([01]\d|2[0-4]):[0-5]\d$/', $closes ) ) {
				continue;
			}
			$out[] = array(
				'days'   => $days,
				'opens'  => $opens,
				'closes' => $closes,
			);
		}
		return $out;
	}

	/**
	 * Adds the business details to the site's Organization node.
	 *
	 * @param array      $node Organization node.
	 * @param array|null $data Business details in the local_seo settings shape; null = the saved settings.
	 * @return array
	 */
	public static function extend( array $node, $data = null ) {
		$s    = is_array( $data ) ? $data : (array) Settings::get( 'local_seo', array() );
		$type = isset( $s['business_type'] ) && in_array( $s['business_type'], self::business_types(), true ) ? $s['business_type'] : 'LocalBusiness';

		$node['@type'] = array_values( array_unique( array_merge( (array) $node['@type'], array( $type ) ) ) );

		$address = array_filter(
			array(
				'streetAddress'   => isset( $s['street'] ) ? $s['street'] : '',
				'addressLocality' => isset( $s['locality'] ) ? $s['locality'] : '',
				'addressRegion'   => isset( $s['region'] ) ? $s['region'] : '',
				'postalCode'      => isset( $s['postal_code'] ) ? $s['postal_code'] : '',
				'addressCountry'  => isset( $s['country'] ) ? $s['country'] : '',
			),
			'strlen'
		);
		if ( $address ) {
			$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
		}
		if ( isset( $s['latitude'], $s['longitude'] ) && '' !== (string) $s['latitude'] && '' !== (string) $s['longitude'] ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $s['latitude'],
				'longitude' => (float) $s['longitude'],
			);
		}
		foreach ( array(
			'phone'       => 'telephone',
			'email'       => 'email',
			'price_range' => 'priceRange',
		) as $key => $prop ) {
			if ( ! empty( $s[ $key ] ) ) {
				$node[ $prop ] = (string) $s[ $key ];
			}
		}
		$hours = self::sanitize_hours( isset( $s['hours'] ) ? $s['hours'] : array() );
		if ( $hours ) {
			$node['openingHoursSpecification'] = array_map(
				static function ( $row ) {
					return array(
						'@type'     => 'OpeningHoursSpecification',
						'dayOfWeek' => $row['days'],
						'opens'     => $row['opens'],
						'closes'    => '24:00' === $row['closes'] ? '23:59' : $row['closes'],
					);
				},
				$hours
			);
		}
		// Google asks LocalBusiness for an image; reuse the logo.
		if ( isset( $node['logo'] ) && ! isset( $node['image'] ) ) {
			$node['image'] = array( '@id' => $node['logo']['@id'] );
		}
		return $node;
	}

	/**
	 * Shortcode `[pbseo_business show="name,address,phone,email,hours,map"]`.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'show' => 'name,address,phone,email,hours,map' ), $atts, 'pbseo_business' );
		$show = array_map( 'trim', explode( ',', strtolower( (string) $atts['show'] ) ) );
		return self::html( $show, 'class="pbseo-business"' );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$show = array();
		foreach ( array( 'name', 'address', 'phone', 'email', 'hours', 'map' ) as $part ) {
			$key = 'show' . ucfirst( $part );
			if ( ! isset( $attributes[ $key ] ) || $attributes[ $key ] ) {
				$show[] = $part;
			}
		}
		return self::html( $show, get_block_wrapper_attributes( array( 'class' => 'pbseo-business' ) ) );
	}

	/**
	 * Business details as HTML.
	 *
	 * @param string[] $show    Parts to print.
	 * @param string   $wrapper Wrapper attributes (already escaped).
	 * @return string
	 */
	private static function html( array $show, $wrapper ) {
		if ( ! Settings::module_active( 'local_seo' ) ) {
			return '';
		}
		$s     = (array) Settings::get( 'local_seo', array() );
		$parts = array();

		if ( in_array( 'name', $show, true ) ) {
			$name    = (string) Settings::get( 'general.entity_name', '' );
			$name    = '' !== $name ? $name : get_bloginfo( 'name' );
			$parts[] = '<p class="pbseo-business__name"><strong>' . esc_html( $name ) . '</strong></p>';
		}
		if ( in_array( 'address', $show, true ) ) {
			$lines = array_filter(
				array(
					(string) $s['street'],
					trim( implode( ' ', array_filter( array( (string) $s['locality'], (string) $s['region'], (string) $s['postal_code'] ), 'strlen' ) ) ),
					(string) $s['country'],
				),
				'strlen'
			);
			if ( $lines ) {
				$parts[] = '<address class="pbseo-business__address">' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</address>';
			}
		}
		if ( in_array( 'phone', $show, true ) && '' !== (string) $s['phone'] ) {
			$tel     = preg_replace( '/[^0-9+]/', '', (string) $s['phone'] );
			$parts[] = '<p class="pbseo-business__phone"><a href="' . esc_url( 'tel:' . $tel ) . '">' . esc_html( $s['phone'] ) . '</a></p>';
		}
		if ( in_array( 'email', $show, true ) && '' !== (string) $s['email'] ) {
			$parts[] = '<p class="pbseo-business__email"><a href="' . esc_url( 'mailto:' . antispambot( $s['email'] ) ) . '">' . esc_html( antispambot( $s['email'] ) ) . '</a></p>';
		}
		if ( in_array( 'hours', $show, true ) ) {
			$hours = self::sanitize_hours( $s['hours'] );
			if ( $hours ) {
				$rows = '';
				foreach ( $hours as $row ) {
					$names = array_map( array( self::class, 'day_name' ), $row['days'] );
					$rows .= '<tr><th scope="row">' . esc_html( implode( ', ', $names ) ) . '</th><td>' . esc_html( $row['opens'] . ' – ' . $row['closes'] ) . '</td></tr>';
				}
				$parts[] = '<table class="pbseo-business__hours"><caption>' . esc_html__( 'Opening hours', 'polar-bear-seo-tool' ) . '</caption>' . $rows . '</table>';
			}
		}
		if ( in_array( 'map', $show, true ) && '' !== (string) $s['latitude'] && '' !== (string) $s['longitude'] ) {
			$url     = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $s['latitude'] . ',' . $s['longitude'] );
			$parts[] = '<p class="pbseo-business__map"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'polar-bear-seo-tool' ) . '</a></p>';
		}
		if ( ! $parts ) {
			return '';
		}
		return '<div ' . $wrapper . '>' . implode( '', $parts ) . '</div>';
	}

	/**
	 * Translated day name.
	 *
	 * @param string $day English day name.
	 * @return string
	 */
	public static function day_name( $day ) {
		global $wp_locale;
		$index = array_search( $day, self::DAYS, true );
		if ( false === $index || ! $wp_locale ) {
			return $day;
		}
		// WP_Locale counts from Sunday = 0.
		return $wp_locale->get_weekday( ( (int) $index + 1 ) % 7 );
	}
}
