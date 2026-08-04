<?php
/**
 * Plugin Name: KRV Stable CSS (anti-break)
 * Description: Never let WP Fastest Cache minify/combine CSS. Broken minify + HTML cache = 404 styles and "layout fell apart".
 *
 * Root cause we hit:
 * 1) WPFC minifies CSS into /cache/wpfc-minified/{hash}/{stamp}.css
 * 2) Full-page HTML cache stores <link> to those files
 * 3) Next purge/rebuild renames minify files
 * 4) HTML still points at old paths → 404 → naked unstyled site (mobile looks "развалилось")
 *
 * Fix: force Minify CSS / Combine CSS OFF forever; theme already serves a stable shell bundle.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Strip dangerous CSS rewrite flags from WPFC options (array or JSON string).
 *
 * @param mixed $raw Option value.
 * @return array{value:mixed,changed:bool}
 */
function krv_stable_css_strip_wpfc_minify( $raw ): array {
	$changed = false;

	if ( is_string( $raw ) ) {
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array( 'value' => $raw, 'changed' => false );
		}
		$out = krv_stable_css_strip_wpfc_minify_array( $decoded );
		if ( $out['changed'] ) {
			return array(
				'value'   => wp_json_encode( $out['value'] ),
				'changed' => true,
			);
		}
		return array( 'value' => $raw, 'changed' => false );
	}

	if ( is_object( $raw ) ) {
		$arr = (array) $raw;
		$out = krv_stable_css_strip_wpfc_minify_array( $arr );
		if ( $out['changed'] ) {
			return array(
				'value'   => (object) $out['value'],
				'changed' => true,
			);
		}
		return array( 'value' => $raw, 'changed' => false );
	}

	if ( is_array( $raw ) ) {
		return krv_stable_css_strip_wpfc_minify_array( $raw );
	}

	return array( 'value' => $raw, 'changed' => false );
}

/**
 * @param array<string,mixed> $o Options.
 * @return array{value:array<string,mixed>,changed:bool}
 */
function krv_stable_css_strip_wpfc_minify_array( array $o ): array {
	$kill = array(
		'wpFastestCacheMinifyCss',
		'wpFastestCacheMinifyCssPowerFul',
		'wpFastestCacheCombineCss',
	);
	$changed = false;
	foreach ( $kill as $key ) {
		if ( array_key_exists( $key, $o ) ) {
			unset( $o[ $key ] );
			$changed = true;
		}
	}
	return array( 'value' => $o, 'changed' => $changed );
}

/** Runtime: every read of WPFC options loses CSS minify. */
add_filter(
	'option_WpFastestCache',
	static function ( $value ) {
		return krv_stable_css_strip_wpfc_minify( $value )['value'];
	},
	1
);

/** Persist: saving settings in WPFC admin cannot turn minify CSS back on. */
add_filter(
	'pre_update_option_WpFastestCache',
	static function ( $value ) {
		return krv_stable_css_strip_wpfc_minify( $value )['value'];
	},
	1
);

/**
 * One-shot: normalize stored option + purge if we just stripped minify flags.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( get_option( 'krv_stable_css_locked_v1' ) ) {
			return;
		}
		$raw = get_option( 'WpFastestCache' );
		$out = krv_stable_css_strip_wpfc_minify( $raw );
		if ( $out['changed'] ) {
			update_option( 'WpFastestCache', $out['value'] );
		}
		update_option( 'krv_stable_css_locked_v1', 1, true );

		// Best-effort cache clear so no stale HTML with dead minify links remains.
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}
	},
	20
);

/**
 * Admin notice if someone looks at WPFC — explain why CSS minify is locked.
 */
add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || strpos( (string) $screen->id, 'wpfastestcache' ) === false ) {
			// Also match common WPFC page slug.
			if ( empty( $_GET['page'] ) || strpos( (string) $_GET['page'], 'wpfastestcache' ) === false ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}
		}
		echo '<div class="notice notice-warning"><p><strong>KRV:</strong> Minify/Combine CSS в WP Fastest Cache принудительно выключены. '
			. 'Иначе HTML-кэш ссылается на удалённые <code>wpfc-minified/*.css</code> → сайт без стилей. '
			. 'Тема уже отдаёт монолитный <code>bundle-shell.css</code>.</p></div>';
	}
);
