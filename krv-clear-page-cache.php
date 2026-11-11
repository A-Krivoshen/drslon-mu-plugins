<?php
/**
 * Plugin Name: KRV clear page cache
 * Description: Очищает кэш WP Fastest Cache у записи, главной, рубрик и ленты даже при wp --skip-plugins.
 * Author: Dr.Slon
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param int $post_id
 */
function krv_clear_page_cache_for_post($post_id) {
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return;
    }
    if (function_exists('wpfc_clear_post_cache_by_id')) {
        wpfc_clear_post_cache_by_id($post_id);
        return;
    }
    krv_clear_wpfc_files_for_post($post_id);
}

/**
 * Fallback when WP Fastest Cache is not loaded (--skip-plugins).
 *
 * @param int $post_id
 */
function krv_clear_wpfc_files_for_post($post_id) {
    $post = get_post($post_id);
    if (!$post) {
        return;
    }
    $permalink = get_permalink($post);
    if ($permalink) {
        $path = wp_parse_url($permalink, PHP_URL_PATH);
        if (is_string($path) && $path !== '' && $path !== '/') {
            krv_wpfc_delete_cache_path(trim($path, '/'));
        }
    }
    // Homepage
    krv_wpfc_delete_cache_path('index.html');
    krv_wpfc_delete_cache_path('page');
    // Feeds
    $feed = get_feed_link();
    if ($feed) {
        $fpath = wp_parse_url($feed, PHP_URL_PATH);
        if (is_string($fpath) && $fpath !== '') {
            krv_wpfc_delete_cache_path(trim($fpath, '/'));
        }
    }
    $cfeed = get_feed_link('comments_');
    if ($cfeed) {
        $fpath = wp_parse_url($cfeed, PHP_URL_PATH);
        if (is_string($fpath) && $fpath !== '') {
            krv_wpfc_delete_cache_path(trim($fpath, '/'));
        }
    }
    $terms = wp_get_post_terms($post_id, get_object_taxonomies($post->post_type) ?: ['category', 'post_tag']);
    if (is_array($terms)) {
        foreach ($terms as $term) {
            if (!is_object($term) || is_wp_error($term)) {
                continue;
            }
            $link = get_term_link($term);
            if (is_wp_error($link) || !is_string($link)) {
                continue;
            }
            $tpath = wp_parse_url($link, PHP_URL_PATH);
            if (is_string($tpath) && $tpath !== '') {
                $tpath = trim($tpath, '/');
                krv_wpfc_delete_cache_path($tpath);
                krv_wpfc_delete_cache_path($tpath . '/page');
                krv_wpfc_delete_cache_path($tpath . '/feed');
            }
        }
    }
}

/**
 * @param string $relative Path under cache/{all,wpfc-mobile-cache}/
 */
function krv_wpfc_delete_cache_path($relative) {
    $relative = ltrim((string) $relative, '/');
    if ($relative === '' || strpos($relative, '..') !== false) {
        return;
    }
    $base = WP_CONTENT_DIR . '/cache';
    foreach (['all', 'wpfc-mobile-cache'] as $variant) {
        $root = $base . '/' . $variant;
        $path = $root . '/' . $relative;
        krv_wpfc_rm_if_under($path, $root);
        // WPFC sometimes stores a directory (permalink) or a file (index.html)
        if (substr($relative, -10) !== 'index.html') {
            krv_wpfc_rm_if_under($path . '/index.html', $root);
        }
    }
}

/**
 * @param string $path
 * @param string $root
 */
function krv_wpfc_rm_if_under($path, $root) {
    if (!file_exists($path)) {
        return;
    }
    $real = realpath($path);
    $root_real = realpath($root);
    if ($real === false || $root_real === false) {
        return;
    }
    if ($real !== $root_real && strpos($real, $root_real . DIRECTORY_SEPARATOR) !== 0) {
        return;
    }
    if (is_dir($real)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($real);
        return;
    }
    @unlink($real);
}

/**
 * @param string  $new_status
 * @param string  $old_status
 * @param WP_Post $post
 */
function krv_clear_page_cache_on_transition($new_status, $old_status, $post) {
    if (!$post instanceof WP_Post) {
        return;
    }
    if ($new_status !== 'publish') {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (wp_is_post_revision($post->ID) || wp_is_post_autosave($post->ID)) {
        return;
    }
    // Media imports and menus should not flush the site cache.
    if (in_array($post->post_type, ['attachment', 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache'], true)) {
        return;
    }
    // Call WPFC when it is loaded, then also remove leftover files.
    // WP-CLI under drslon used to fail WPFC rename when cache/ was 755 www-data.
    if (function_exists('wpfc_clear_post_cache_by_id')) {
        wpfc_clear_post_cache_by_id((int) $post->ID);
    }
    krv_clear_wpfc_files_for_post((int) $post->ID);
}

add_action('transition_post_status', 'krv_clear_page_cache_on_transition', 20, 3);
