<?php
/**
 * Plugin Name: KRV Telegram P2TG one link
 * Description: Channel posts get title + excerpt + one permalink. Extra http(s) URLs are stripped from the excerpt only so the Discussion widget can match the page.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Do not keep <a> markup in the Telegram excerpt.
 */
if (function_exists('add_filter')) {
    add_filter('wptelegram_p2tg_post_data_plain_excerpt', '__return_true');
}

/**
 * Strip leftover URLs from the P2TG excerpt only.
 *
 * Caption/text goes through smart_trim → prepare_content with limit_by=chars.
 * That pass contains the already-expanded {full_url}. Stripping there deletes
 * the permalink and can swallow the excerpt date glued to {::excerpt::}.
 *
 * @param string $result  Prepared text.
 * @param string $content Raw text before convert.
 * @param array  $options Prepare options.
 * @return string
 */
function krv_telegram_strip_excerpt_urls($result, $content, $options) {
    if (!krv_telegram_p2tg_should_strip_urls((array) $options)) {
        return $result;
    }
    return krv_telegram_strip_urls_from_text((string) $result);
}

/**
 * Whether this prepare_content call is the excerpt pass.
 *
 * @param array $options Prepare options.
 * @return bool
 */
function krv_telegram_p2tg_should_strip_urls(array $options) {
    if (($options['id'] ?? '') !== 'p2tg') {
        return false;
    }
    return ($options['limit_by'] ?? '') !== 'chars';
}

/**
 * Remove leftover http(s) / www URLs from excerpt text.
 *
 * @param string $text Excerpt text.
 * @return string
 */
function krv_telegram_strip_urls_from_text($text) {
    $text = preg_replace('#https?://[^\s<>"\']+#iu', '', (string) $text);
    $text = preg_replace('#www\.[^\s<>"\']+#iu', '', $text);
    $text = preg_replace('/[ \t]{2,}/u', ' ', $text);
    $text = preg_replace("/\n{3,}/u", "\n\n", $text);
    return trim($text);
}

/**
 * If a caption/text lost the permalink, put it back as the only extra link.
 *
 * @param array   $method_params Telegram method params.
 * @param WP_Post $post          Post being sent.
 * @return array
 */
function krv_telegram_ensure_permalink_in_params($method_params, $post) {
    if (!is_object($post) || empty($post->ID) || !function_exists('get_permalink')) {
        return $method_params;
    }
    $permalink = urldecode((string) get_permalink($post->ID));
    if ($permalink === '') {
        return $method_params;
    }
    foreach (['sendPhoto' => 'caption', 'sendMessage' => 'text'] as $method => $field) {
        if (!isset($method_params[$method][$field]) || $method_params[$method][$field] === '') {
            continue;
        }
        $body = (string) $method_params[$method][$field];
        if (strpos($body, $permalink) === false) {
            $method_params[$method][$field] = rtrim($body) . "\n\n" . $permalink;
        }
    }
    return $method_params;
}

if (function_exists('add_filter')) {
    add_filter('wptelegram_prepare_content', 'krv_telegram_strip_excerpt_urls', 20, 3);
    add_filter('wptelegram_p2tg_method_params', 'krv_telegram_ensure_permalink_in_params', 20, 2);
}
