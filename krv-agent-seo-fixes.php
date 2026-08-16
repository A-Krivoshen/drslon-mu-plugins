<?php
/**
 * Plugin Name: KRV Agent/SEO fixes
 * Description: REST index for agents, honest sitemap, pulse feed MIME, noindex junk pages.
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clearfy blocks rest_route "/" (API index) and 301s it to the homepage.
 * Allow the index so /wp-json/ lists namespaces; keep other namespaces gated.
 */
add_filter(
	'clearfy_rest_api_white_list',
	static function ( $list ) {
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		// preg_match( '/' . $item . '/i', $rest_route ) — match exactly "/".
		$list[] = '^\/$';
		return $list;
	}
);

/**
 * Client CPT singles are logo cards (external URL). They 301 to "/" via redirect_manager.
 * Do not advertise those URLs in the sitemap (soft-404).
 */
add_filter(
	'the_seo_framework_sitemap_supported_post_types',
	static function ( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}
		return array_values( array_diff( $post_types, array( 'client' ) ) );
	}
);

/**
 * Pulse feed is often served from cache without a MIME type.
 */
add_action(
	'template_redirect',
	static function () {
		if ( ! is_feed() ) {
			return;
		}
		$feed = get_query_var( 'feed' );
		if ( $feed === 'drslon-pulse-feed' || $feed === 'mihdan-mailru-pulse-feed' ) {
			header( 'Content-Type: application/rss+xml; charset=UTF-8', true );
		}
	},
	1
);
