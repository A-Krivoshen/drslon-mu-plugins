<?php
/**
 * Plugin Name: KRV legacy blocks
 * Description: Keeps leftover Stackable and Kadence markup inside the content column after those plugins were removed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$path = __DIR__ . '/krv-legacy-blocks.css';
		if ( ! is_readable( $path ) ) {
			return;
		}

		wp_enqueue_style(
			'krv-legacy-blocks',
			content_url( 'mu-plugins/krv-legacy-blocks.css' ),
			array(),
			(string) filemtime( $path )
		);
	},
	30
);
