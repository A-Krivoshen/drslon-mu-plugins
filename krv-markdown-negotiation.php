<?php
/**
 * Plugin Name: KRV Markdown Negotiation
 * Description: Serve Accept: text/markdown as text/markdown (Markdown for Agents / isitagentready).
 * Version: 1.0.0
 *
 * When the client prefers text/markdown, returns a markdown representation of the
 * current page (YAML frontmatter + body + optional JSON-LD) with:
 *   Content-Type: text/markdown; charset=utf-8
 *   Vary: Accept
 *   x-markdown-tokens / x-original-tokens (approx)
 * HTML remains the default for browsers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the client prefers text/markdown over HTML.
 *
 * Mirrors Cloudflare Markdown for Agents: if Accept includes text/markdown,
 * serve markdown. Browsers typically do not send text/markdown.
 */
function krv_md_wants_markdown(): bool {
	if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'GET' && ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'HEAD' ) {
		return false;
	}

	$accept = $_SERVER['HTTP_ACCEPT'] ?? '';
	if ( $accept === '' || stripos( $accept, 'text/markdown' ) === false ) {
		return false;
	}

	// */* alone is not a markdown preference (should not match above anyway).
	$md_q   = krv_md_accept_q( $accept, 'text/markdown' );
	$html_q = krv_md_accept_q( $accept, 'text/html' );

	// If HTML is preferred more strongly than markdown, keep HTML.
	if ( $html_q > 0 && $html_q > $md_q ) {
		return false;
	}

	return $md_q > 0;
}

/**
 * Parse q-value for a media type from Accept (0 if absent).
 */
function krv_md_accept_q( string $accept, string $type ): float {
	// Split on commas carefully enough for typical Accept headers.
	$parts = preg_split( '/\s*,\s*/', $accept );
	if ( ! is_array( $parts ) ) {
		return 0.0;
	}
	foreach ( $parts as $part ) {
		if ( $part === '' ) {
			continue;
		}
		// type/subtype;q=0.8
		if ( ! preg_match( '#^' . preg_quote( $type, '#' ) . '(?:\s*;\s*(.*))?$#i', $part, $m ) ) {
			continue;
		}
		$params = $m[1] ?? '';
		if ( $params !== '' && preg_match( '/(?:^|;)\s*q\s*=\s*([0-9.]+)/i', $params, $qm ) ) {
			return (float) $qm[1];
		}
		return 1.0;
	}
	return 0.0;
}

/**
 * Skip admin, feeds, REST, assets, etc.
 */
function krv_md_is_skippable_request(): bool {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return true;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return true;
	}

	$uri = $_SERVER['REQUEST_URI'] ?? '';
	$path = (string) parse_url( $uri, PHP_URL_PATH );

	// Static / discovery files handled by nginx — do not intercept.
	$static_exact = array(
		'/llms.txt',
		'/llms-full.txt',
		'/ai.txt',
		'/agents.md',
		'/humans.txt',
		'/openapi.json',
		'/robots.txt',
		'/favicon.ico',
		'/sitemap.xml',
		'/sitemap_index.xml',
	);
	if ( in_array( $path, $static_exact, true ) ) {
		return true;
	}
	if ( str_starts_with( $path, '/.well-known/' ) ) {
		return true;
	}
	if ( str_starts_with( $path, '/wp-admin' ) || str_starts_with( $path, '/wp-json' ) ) {
		return true;
	}
	if ( preg_match( '#\.(?:css|js|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|pdf|zip|xml|txt|md)$#i', $path ) ) {
		return true;
	}

	return false;
}

/**
 * Approximate token count (~4 chars per token).
 */
function krv_md_token_estimate( string $text ): int {
	$len = strlen( $text );
	if ( $len === 0 ) {
		return 0;
	}
	return max( 1, (int) ceil( $len / 4 ) );
}

/**
 * Convert a limited HTML fragment to Markdown (headings, links, lists, emphasis, code, paragraphs).
 */
function krv_md_html_fragment_to_markdown( string $html ): string {
	if ( $html === '' ) {
		return '';
	}

	// Decode common entities later; normalize newlines.
	$html = preg_replace( '/\r\n?/', "\n", $html ) ?? $html;

	// Remove script/style/noscript/svg/iframe.
	$html = preg_replace( '#<(script|style|noscript|svg|iframe|canvas|video|audio)\b[^>]*>.*?</\1>#is', '', $html ) ?? $html;
	$html = preg_replace( '#<!--.*?-->#s', '', $html ) ?? $html;

	// Images → ![alt](src)
	$html = preg_replace_callback(
		'#<img\b[^>]*>#i',
		static function ( $m ) {
			$tag = $m[0];
			$alt = '';
			$src = '';
			if ( preg_match( '/\balt=["\']([^"\']*)["\']/i', $tag, $a ) ) {
				$alt = $a[1];
			}
			if ( preg_match( '/\bsrc=["\']([^"\']+)["\']/i', $tag, $s ) ) {
				$src = $s[1];
			}
			if ( $src === '' ) {
				return '';
			}
			return '![' . $alt . '](' . $src . ')';
		},
		$html
	) ?? $html;

	// Links → [text](href)
	$html = preg_replace_callback(
		'#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is',
		static function ( $m ) {
			$text = trim( wp_strip_all_tags( $m[2] ) );
			$href = $m[1];
			if ( $text === '' ) {
				$text = $href;
			}
			return '[' . $text . '](' . $href . ')';
		},
		$html
	) ?? $html;

	// Headings.
	for ( $i = 6; $i >= 1; $i-- ) {
		$hashes = str_repeat( '#', $i );
		$html   = preg_replace_callback(
			'#<h' . $i . '\b[^>]*>(.*?)</h' . $i . '>#is',
			static function ( $m ) use ( $hashes ) {
				$t = trim( wp_strip_all_tags( $m[1] ) );
				return "\n\n{$hashes} {$t}\n\n";
			},
			$html
		) ?? $html;
	}

	// Bold / italic / code.
	$html = preg_replace( '#<(strong|b)\b[^>]*>(.*?)</\1>#is', '**$2**', $html ) ?? $html;
	$html = preg_replace( '#<(em|i)\b[^>]*>(.*?)</\1>#is', '*$2*', $html ) ?? $html;
	$html = preg_replace( '#<code\b[^>]*>(.*?)</code>#is', '`$1`', $html ) ?? $html;
	$html = preg_replace( '#<pre\b[^>]*>(.*?)</pre>#is', "\n```\n$1\n```\n", $html ) ?? $html;

	// Lists.
	$html = preg_replace( '#<li\b[^>]*>#i', "\n- ", $html ) ?? $html;
	$html = preg_replace( '#</li>#i', '', $html ) ?? $html;
	$html = preg_replace( '#</?(ul|ol)\b[^>]*>#i', "\n", $html ) ?? $html;

	// Blockquotes.
	$html = preg_replace_callback(
		'#<blockquote\b[^>]*>(.*?)</blockquote>#is',
		static function ( $m ) {
			$t = trim( wp_strip_all_tags( $m[1] ) );
			$lines = preg_split( '/\n+/', $t ) ?: array( $t );
			return "\n\n" . implode( "\n", array_map( static fn( $l ) => '> ' . $l, $lines ) ) . "\n\n";
		},
		$html
	) ?? $html;

	// Paragraphs / breaks / hr.
	$html = preg_replace( '#<br\s*/?>#i', "\n", $html ) ?? $html;
	$html = preg_replace( '#<hr\b[^>]*/?>#i', "\n\n---\n\n", $html ) ?? $html;
	$html = preg_replace( '#</p>#i', "\n\n", $html ) ?? $html;
	$html = preg_replace( '#<p\b[^>]*>#i', '', $html ) ?? $html;
	$html = preg_replace( '#</?(div|section|article|main|header|footer|nav|span|figure|figcaption|table|thead|tbody|tr|td|th)\b[^>]*>#i', "\n", $html ) ?? $html;

	// Strip remaining tags.
	$text = wp_strip_all_tags( $html );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( "/[ \t]+\n/", "\n", $text ) ?? $text;
	$text = preg_replace( "/\n{3,}/", "\n\n", $text ) ?? $text;

	return trim( $text );
}

/**
 * Extract JSON-LD script blocks from raw HTML string.
 *
 * @return list<string>
 */
function krv_md_extract_json_ld( string $html ): array {
	$out = array();
	if ( preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m ) ) {
		foreach ( $m[1] as $raw ) {
			$raw = trim( $raw );
			if ( $raw !== '' ) {
				$out[] = $raw;
			}
		}
	}
	return $out;
}

/**
 * Build YAML frontmatter block.
 */
function krv_md_frontmatter( array $fields ): string {
	$lines = array( '---' );
	foreach ( $fields as $k => $v ) {
		if ( $v === null || $v === '' ) {
			continue;
		}
		$v = (string) $v;
		// Escape YAML double-quoted string if needed.
		if ( preg_match( '/[:#\n"\'{}[\],&*?|>!%@`]/', $v ) || str_starts_with( $v, ' ' ) || str_ends_with( $v, ' ' ) ) {
			$v = '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $v ) . '"';
		}
		$lines[] = $k . ': ' . $v;
	}
	$lines[] = '---';
	return implode( "\n", $lines ) . "\n\n";
}

/**
 * Build markdown document for the current main query.
 */
function krv_md_build_document(): string {
	$home = home_url( '/' );
	$title = wp_get_document_title();
	$description = '';
	if ( function_exists( 'get_bloginfo' ) ) {
		$description = (string) get_bloginfo( 'description', 'display' );
	}

	// Prefer SEO description when available (The SEO Framework / Yoast-style).
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$seo_desc = (string) get_post_meta( $post->ID, '_genesis_description', true );
			if ( $seo_desc === '' ) {
				$seo_desc = (string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
			}
			if ( $seo_desc === '' && has_excerpt( $post ) ) {
				$seo_desc = get_the_excerpt( $post );
			}
			if ( $seo_desc !== '' ) {
				$description = wp_strip_all_tags( $seo_desc );
			}
			if ( $post->post_title ) {
				$title = get_the_title( $post );
			}
		}
	}

	// Homepage: prefer llms.txt (already curated for agents) when present.
	if ( is_front_page() || is_home() ) {
		$llms = ABSPATH . 'llms.txt';
		if ( is_readable( $llms ) ) {
			$body = (string) file_get_contents( $llms );
			// Ensure H1 if missing.
			if ( $body !== '' && ! preg_match( '/^#\s+/m', $body ) ) {
				$body = '# ' . $title . "\n\n" . $body;
			}
			$fm = krv_md_frontmatter(
				array(
					'title'       => $title,
					'description' => $description,
					'url'         => $home,
				)
			);
			return $fm . $body . "\n";
		}
	}

	$parts = array();
	$fm    = krv_md_frontmatter(
		array(
			'title'       => $title,
			'description' => $description,
			'url'         => ( is_singular() ? get_permalink() : $home ),
		)
	);
	$parts[] = rtrim( $fm );

	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$parts[] = '# ' . get_the_title( $post );
			$content = apply_filters( 'the_content', $post->post_content );
			$parts[] = krv_md_html_fragment_to_markdown( (string) $content );

			// Related meta.
			$parts[] = '';
			$parts[] = '---';
			$parts[] = '';
			$parts[] = '- Canonical: ' . get_permalink( $post );
			$parts[] = '- Site: ' . $home;
			if ( $post->post_type === 'post' ) {
				$parts[] = '- Published: ' . get_the_date( 'c', $post );
				$parts[] = '- Modified: ' . get_the_modified_date( 'c', $post );
			}
		}
	} elseif ( is_search() ) {
		$parts[] = '# Search: ' . get_search_query();
		$parts[] = krv_md_list_posts_markdown();
	} elseif ( is_archive() || is_home() ) {
		$parts[] = '# ' . ( $title ?: 'Archive' );
		$parts[] = krv_md_list_posts_markdown();
	} elseif ( is_404() ) {
		$parts[] = '# 404 Not Found';
		$parts[] = 'The requested resource was not found on ' . $home;
	} else {
		// Fallback: brief site index.
		$llms = ABSPATH . 'llms.txt';
		if ( is_readable( $llms ) ) {
			$parts[] = (string) file_get_contents( $llms );
		} else {
			$parts[] = '# ' . get_bloginfo( 'name' );
			$parts[] = get_bloginfo( 'description' );
			$parts[] = 'URL: ' . $home;
		}
	}

	$body = trim( implode( "\n\n", array_filter( $parts, static fn( $p ) => $p !== null && $p !== '' ) ) );

	// Append JSON-LD from singular content if embedded in post content.
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$ld = krv_md_extract_json_ld( $post->post_content );
			if ( $ld ) {
				$body .= "\n\n```json\n" . implode( "\n", $ld ) . "\n```\n";
			}
		}
	}

	return $body . "\n";
}

/**
 * Markdown list of posts in the main query.
 */
function krv_md_list_posts_markdown(): string {
	global $wp_query;
	if ( ! $wp_query instanceof WP_Query || empty( $wp_query->posts ) ) {
		return '_No posts._';
	}
	$lines = array();
	foreach ( $wp_query->posts as $post ) {
		if ( ! $post instanceof WP_Post ) {
			continue;
		}
		$lines[] = '- [' . get_the_title( $post ) . '](' . get_permalink( $post ) . ')';
		$ex = get_the_excerpt( $post );
		if ( $ex ) {
			$lines[] = '  ' . wp_strip_all_tags( $ex );
		}
	}
	return implode( "\n", $lines );
}

/**
 * Emit markdown response and exit.
 */
function krv_md_serve(): void {
	if ( ! krv_md_wants_markdown() || krv_md_is_skippable_request() ) {
		return;
	}

	// Avoid page-cache plugins storing markdown under the HTML key.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
		define( 'DONOTCACHEOBJECT', true );
	}
	nocache_headers();

	// Rough original HTML size estimate from post content when available.
	$original_est = 0;
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$original_est = krv_md_token_estimate( $post->post_content );
		}
	}

	$markdown = krv_md_build_document();
	$tokens   = krv_md_token_estimate( $markdown );

	status_header( is_404() ? 404 : 200 );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'Vary: Accept' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Markdown-Tokens: ' . $tokens );
	if ( $original_est > 0 ) {
		header( 'X-Original-Tokens: ' . $original_est );
	}
	// Preserve content-signal preference when already used site-wide via robots;
	// agents often look at headers too.
	header( 'Content-Signal: search=yes, ai-input=yes, ai-train=yes' );
	header( 'Access-Control-Allow-Origin: *' );
	header( 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS' );
	header( 'Access-Control-Allow-Headers: Accept, Origin' );
	header( 'Cache-Control: public, max-age=300' );

	if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'HEAD' ) {
		exit;
	}

	echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

/**
 * Prevent WP Fastest Cache (and similar) from serving HTML before we can negotiate.
 * Must run on muplugins_loaded so active_plugins is filtered before regular plugins load.
 */
function krv_md_disable_page_caches_for_markdown( $plugins ) {
	if ( ! is_array( $plugins ) ) {
		return $plugins;
	}
	if ( ! krv_md_wants_markdown() ) {
		return $plugins;
	}
	$block = array(
		'wp-fastest-cache/wpFastestCache.php',
		'wp-fastest-cache-premium/wpFastestCachePremium.php',
		'w3-total-cache/w3-total-cache.php',
		'litespeed-cache/litespeed-cache.php',
		'wp-super-cache/wp-cache.php',
		'cache-enabler/cache-enabler.php',
	);
	return array_values(
		array_filter(
			$plugins,
			static function ( $p ) use ( $block ) {
				foreach ( $block as $needle ) {
					if ( str_contains( (string) $p, $needle ) || $p === $needle ) {
						return false;
					}
				}
				// Also match folder name loosely.
				if ( is_string( $p ) && ( str_contains( $p, 'wp-fastest-cache' ) || str_contains( $p, 'wp-super-cache' ) || str_contains( $p, 'litespeed-cache' ) ) ) {
					return false;
				}
				return true;
			}
		)
	);
}

/**
 * Bootstrap: strip page-cache plugins for this request, then serve on template_redirect.
 */
function krv_md_bootstrap(): void {
	if ( ! krv_md_wants_markdown() || krv_md_is_skippable_request() ) {
		return;
	}

	// Stop page-cache plugins from loading (they die() with HTML on construction).
	add_filter( 'option_active_plugins', 'krv_md_disable_page_caches_for_markdown', 0 );
	add_filter( 'site_option_active_sitewide_plugins', static function ( $plugins ) {
		if ( ! is_array( $plugins ) || ! krv_md_wants_markdown() ) {
			return $plugins;
		}
		foreach ( array_keys( $plugins ) as $p ) {
			if ( is_string( $p ) && ( str_contains( $p, 'wp-fastest-cache' ) || str_contains( $p, 'wp-super-cache' ) || str_contains( $p, 'litespeed-cache' ) ) ) {
				unset( $plugins[ $p ] );
			}
		}
		return $plugins;
	}, 0 );

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( ! defined( 'DONOTCACHEDB' ) ) {
		define( 'DONOTCACHEDB', true );
	}
}

// muplugins_loaded: before normal plugins (WPFC) instantiate and die() with HTML cache.
add_action( 'muplugins_loaded', 'krv_md_bootstrap', 0 );

// After main query is ready — emit markdown.
add_action( 'template_redirect', 'krv_md_serve', 0 );

// Safety net if something runs earlier than template_redirect but after wp.
add_action( 'wp', static function () {
	// Only act if still wanting markdown and headers not sent.
	if ( headers_sent() ) {
		return;
	}
	// Defer to template_redirect primarily; no-op here.
}, 0 );
