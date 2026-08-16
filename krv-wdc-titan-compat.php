<?php
/**
 * Plugin Name: KRV WDC Titan→Redux compat
 * Description: Titan stored loading_image as an attachment ID string; WDC 7 expects a Redux media array.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'option_wdc_redux_options',
	static function ( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$img = $value['loading_image'] ?? null;
		if ( is_string( $img ) && ctype_digit( $img ) ) {
			$id  = (int) $img;
			$url = wp_get_attachment_url( $id );
			if ( $url ) {
				$value['loading_image'] = array(
					'id'        => $id,
					'url'       => $url,
					'thumbnail' => $url,
				);
			} else {
				unset( $value['loading_image'] );
			}
		}

		// WDC 7 "custom" integration reads integration_custom_link;
		// the Beget referral still lives in Titan-era additional_button_link.
		$custom = trim( (string) ( $value['integration_custom_link'] ?? '' ) );
		$legacy = trim( (string) ( $value['additional_button_link'] ?? '' ) );
		if ( $custom === '' && $legacy !== '' ) {
			$value['integration_custom_link'] = $legacy;
		}

		return $value;
	}
);

add_filter(
	'wdc_domain_filter',
	static function ( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}

		$link = trim( (string) ( $args['item_id'] ?? '' ) );
		if ( $link !== '' ) {
			return $args;
		}

		$opts = get_option( 'wdc_redux_options' );
		if ( ! is_array( $opts ) ) {
			return $args;
		}

		$fallback = trim( (string) ( $opts['integration_custom_link'] ?? '' ) );
		if ( $fallback === '' ) {
			$fallback = trim( (string) ( $opts['additional_button_link'] ?? '' ) );
		}
		if ( $fallback !== '' ) {
			$args['item_id'] = $fallback;
		}

		return $args;
	}
);
