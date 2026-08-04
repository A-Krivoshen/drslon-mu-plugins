<?php
/**
 * Plugin Name: VK RSS Feed (krivoshein.site)
 * Description: Native RSS 2.0 for VK. Cache, exclude, cover check, UTM. No Dzen.
 *
 * Stable URL (do not rename without updating VK):
 *   https://krivoshein.site/feed/drslon-pulse-feed/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Feed path — must stay stable for VK subscription. */
const KRV_VK_FEED_SLUG = 'drslon-pulse-feed';

/** Post meta: exclude from VK feed when = '1'. */
const KRV_VK_FEED_EXCLUDE_META = '_krv_vk_feed_exclude';

/** Transient key for cached XML. */
const KRV_VK_FEED_CACHE_KEY = 'krv_vk_feed_xml_v1';

/**
 * Default settings (overridable via Settings → VK RSS).
 *
 * @return array<string, mixed>
 */
function krv_vk_feed_defaults(): array {
	return array(
		'max_posts'       => 50,
		'cache_ttl'       => 600, // seconds
		'post_types'      => array( 'post', 'project' ),
		'title'           => '',
		'description'     => '',
		'image'           => home_url( '/wp-content/uploads/2024/02/logochanel.png' ),
		'min_cover_w'     => 400,
		'min_cover_h'     => 300,
		'truncate_chars'  => 0, // 0 = full text
		'utm_source'      => 'vk',
		'utm_medium'      => 'rss',
		'utm_campaign'    => 'site_feed',
	);
}

/**
 * Merged settings.
 *
 * @return array<string, mixed>
 */
function krv_vk_feed_settings(): array {
	$saved = get_option( 'krv_vk_feed_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$out = array_merge( krv_vk_feed_defaults(), $saved );

	$out['max_posts']      = max( 1, min( 500, (int) $out['max_posts'] ) );
	$out['cache_ttl']      = max( 0, min( 86400, (int) $out['cache_ttl'] ) );
	$out['min_cover_w']    = max( 0, (int) $out['min_cover_w'] );
	$out['min_cover_h']    = max( 0, (int) $out['min_cover_h'] );
	$out['truncate_chars'] = max( 0, (int) $out['truncate_chars'] );

	$types = $out['post_types'];
	if ( is_string( $types ) ) {
		$types = array_filter( array_map( 'trim', explode( ',', $types ) ) );
	}
	if ( ! is_array( $types ) || $types === array() ) {
		$types = array( 'post' );
	}
	$out['post_types'] = array_values( array_unique( array_map( 'sanitize_key', $types ) ) );

	return $out;
}

/* --------------------------------------------------------------------------
 * Bootstrap: feed registration
 * -------------------------------------------------------------------------- */

add_action(
	'init',
	static function () {
		add_feed( KRV_VK_FEED_SLUG, 'krv_vk_feed_render' );

		if ( get_option( 'krv_vk_feed_flush_rewrites' ) ) {
			flush_rewrite_rules( false );
			delete_option( 'krv_vk_feed_flush_rewrites' );
		}
	},
	5
);

if ( ! get_option( 'krv_vk_feed_installed' ) ) {
	update_option( 'krv_vk_feed_installed', 1, true );
	update_option( 'krv_vk_feed_flush_rewrites', 1, true );
}

/* --------------------------------------------------------------------------
 * Cache bust
 * -------------------------------------------------------------------------- */

/**
 * Drop cached feed XML.
 */
function krv_vk_feed_bust_cache(): void {
	delete_transient( KRV_VK_FEED_CACHE_KEY );
}

add_action( 'save_post', 'krv_vk_feed_bust_cache' );
add_action( 'deleted_post', 'krv_vk_feed_bust_cache' );
add_action( 'trashed_post', 'krv_vk_feed_bust_cache' );
add_action( 'untrashed_post', 'krv_vk_feed_bust_cache' );
add_action( 'edited_term', 'krv_vk_feed_bust_cache' );
add_action( 'update_option_krv_vk_feed_settings', 'krv_vk_feed_bust_cache' );

/* --------------------------------------------------------------------------
 * Exclude meta + cover size warning (admin only, no external notify)
 * -------------------------------------------------------------------------- */

add_action(
	'init',
	static function () {
		$settings = krv_vk_feed_settings();
		foreach ( $settings['post_types'] as $pt ) {
			register_post_meta(
				$pt,
				KRV_VK_FEED_EXCLUDE_META,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
					'sanitize_callback' => static function ( $v ) {
						return ( $v === '1' || $v === 1 || $v === true || $v === 'true' ) ? '1' : '';
					},
				)
			);
		}
	}
);

add_action(
	'add_meta_boxes',
	static function () {
		$settings = krv_vk_feed_settings();
		foreach ( $settings['post_types'] as $pt ) {
			add_meta_box(
				'krv_vk_feed_box',
				'VK RSS',
				'krv_vk_feed_meta_box',
				$pt,
				'side',
				'default'
			);
		}
	}
);

/**
 * Sidebar: exclude + cover size hint.
 *
 * @param WP_Post $post Post.
 */
function krv_vk_feed_meta_box( WP_Post $post ): void {
	wp_nonce_field( 'krv_vk_feed_meta', 'krv_vk_feed_meta_nonce' );
	$exclude = get_post_meta( $post->ID, KRV_VK_FEED_EXCLUDE_META, true ) === '1';
	$check   = krv_vk_feed_cover_check( (int) $post->ID );
	?>
	<p>
		<label>
			<input type="checkbox" name="krv_vk_feed_exclude" value="1" <?php checked( $exclude ); ?> />
			Не публиковать в VK-фид
		</label>
	</p>
	<?php if ( $check['ok'] ) : ?>
		<p class="description" style="color:#007017;">Обложка: <?php echo esc_html( $check['w'] . '×' . $check['h'] ); ?> — ок</p>
	<?php elseif ( $check['message'] !== '' ) : ?>
		<p class="description" style="color:#b32d2e;"><?php echo esc_html( $check['message'] ); ?></p>
	<?php endif; ?>
	<p class="description">
		Фид: <code>/feed/<?php echo esc_html( KRV_VK_FEED_SLUG ); ?>/</code>
	</p>
	<?php
}

add_action(
	'save_post',
	static function ( int $post_id ): void {
		if ( ! isset( $_POST['krv_vk_feed_meta_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['krv_vk_feed_meta_nonce'] ) ), 'krv_vk_feed_meta' )
		) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$exclude = ! empty( $_POST['krv_vk_feed_exclude'] ) ? '1' : '';
		if ( $exclude === '1' ) {
			update_post_meta( $post_id, KRV_VK_FEED_EXCLUDE_META, '1' );
		} else {
			delete_post_meta( $post_id, KRV_VK_FEED_EXCLUDE_META );
		}
	}
);

/**
 * Cover dimension check (admin UI only).
 *
 * @return array{ok:bool,w:int,h:int,message:string}
 */
function krv_vk_feed_cover_check( int $post_id ): array {
	$settings = krv_vk_feed_settings();
	$min_w    = (int) $settings['min_cover_w'];
	$min_h    = (int) $settings['min_cover_h'];

	if ( ! has_post_thumbnail( $post_id ) ) {
		return array(
			'ok'      => false,
			'w'       => 0,
			'h'       => 0,
			'message' => 'Нет обложки (featured image) — в VK лучше с обложкой.',
		);
	}

	$thumb_id = (int) get_post_thumbnail_id( $post_id );
	$meta     = wp_get_attachment_metadata( $thumb_id );
	$w        = (int) ( $meta['width'] ?? 0 );
	$h        = (int) ( $meta['height'] ?? 0 );

	if ( $w <= 0 || $h <= 0 ) {
		return array(
			'ok'      => false,
			'w'       => $w,
			'h'       => $h,
			'message' => 'Не удалось прочитать размер обложки.',
		);
	}

	if ( $min_w > 0 && $w < $min_w ) {
		return array(
			'ok'      => false,
			'w'       => $w,
			'h'       => $h,
			'message' => sprintf( 'Обложка узкая: %d×%d (рекомендуется ≥ %d×%d).', $w, $h, $min_w, $min_h ),
		);
	}
	if ( $min_h > 0 && $h < $min_h ) {
		return array(
			'ok'      => false,
			'w'       => $w,
			'h'       => $h,
			'message' => sprintf( 'Обложка низкая: %d×%d (рекомендуется ≥ %d×%d).', $w, $h, $min_w, $min_h ),
		);
	}

	return array(
		'ok'      => true,
		'w'       => $w,
		'h'       => $h,
		'message' => '',
	);
}

/** Admin list notice on post edit screen after save (in-admin only). */
add_action(
	'admin_notices',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' || empty( $screen->post_type ) ) {
			return;
		}
		$settings = krv_vk_feed_settings();
		if ( ! in_array( $screen->post_type, $settings['post_types'], true ) ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id <= 0 ) {
			return;
		}
		if ( get_post_meta( $post_id, KRV_VK_FEED_EXCLUDE_META, true ) === '1' ) {
			return;
		}
		$check = krv_vk_feed_cover_check( $post_id );
		if ( $check['ok'] || $check['message'] === '' ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>VK RSS:</strong> '
			. esc_html( $check['message'] )
			. '</p></div>';
	}
);

/* --------------------------------------------------------------------------
 * Settings page (no outbound alerts)
 * -------------------------------------------------------------------------- */

add_action(
	'admin_menu',
	static function () {
		add_options_page(
			'VK RSS',
			'VK RSS',
			'manage_options',
			'krv-vk-rss',
			'krv_vk_feed_settings_page'
		);
	}
);

add_action(
	'admin_init',
	static function () {
		register_setting(
			'krv_vk_feed',
			'krv_vk_feed_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'krv_vk_feed_sanitize_settings',
				'default'           => krv_vk_feed_defaults(),
			)
		);
	}
);

/**
 * @param mixed $input Raw form.
 * @return array<string, mixed>
 */
function krv_vk_feed_sanitize_settings( $input ): array {
	$defaults = krv_vk_feed_defaults();
	if ( ! is_array( $input ) ) {
		return $defaults;
	}
	$out = $defaults;

	$out['max_posts']      = max( 1, min( 500, (int) ( $input['max_posts'] ?? $defaults['max_posts'] ) ) );
	$out['cache_ttl']      = max( 0, min( 86400, (int) ( $input['cache_ttl'] ?? $defaults['cache_ttl'] ) ) );
	$out['min_cover_w']    = max( 0, (int) ( $input['min_cover_w'] ?? $defaults['min_cover_w'] ) );
	$out['min_cover_h']    = max( 0, (int) ( $input['min_cover_h'] ?? $defaults['min_cover_h'] ) );
	$out['truncate_chars'] = max( 0, (int) ( $input['truncate_chars'] ?? 0 ) );
	$out['title']          = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
	$out['description']    = sanitize_textarea_field( (string) ( $input['description'] ?? '' ) );
	$out['image']          = esc_url_raw( (string) ( $input['image'] ?? $defaults['image'] ) );
	$out['utm_source']     = sanitize_title( (string) ( $input['utm_source'] ?? 'vk' ) );
	$out['utm_medium']     = sanitize_title( (string) ( $input['utm_medium'] ?? 'rss' ) );
	$out['utm_campaign']   = sanitize_title( (string) ( $input['utm_campaign'] ?? 'site_feed' ) );

	$raw_types = (string) ( $input['post_types'] ?? 'post,project' );
	$types     = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $raw_types ) ) ) );
	$out['post_types'] = $types !== array() ? array_values( $types ) : array( 'post' );

	krv_vk_feed_bust_cache();
	return $out;
}

/**
 * Settings UI.
 */
function krv_vk_feed_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s   = krv_vk_feed_settings();
	$url = home_url( '/feed/' . KRV_VK_FEED_SLUG . '/' );
	?>
	<div class="wrap">
		<h1>VK RSS</h1>
		<p>Фид для ВК (URL не менять без обновления подписки):<br>
			<code><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></code>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'krv_vk_feed' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="krv_max_posts">Макс. записей</label></th>
					<td><input name="krv_vk_feed_settings[max_posts]" id="krv_max_posts" type="number" min="1" max="500" value="<?php echo esc_attr( (string) $s['max_posts'] ); ?>" class="small-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="krv_cache_ttl">Кэш (сек)</label></th>
					<td>
						<input name="krv_vk_feed_settings[cache_ttl]" id="krv_cache_ttl" type="number" min="0" max="86400" value="<?php echo esc_attr( (string) $s['cache_ttl'] ); ?>" class="small-text" />
						<p class="description">0 = без кэша. Сброс при сохранении поста. По умолчанию 600.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="krv_post_types">Типы записей</label></th>
					<td>
						<input name="krv_vk_feed_settings[post_types]" id="krv_post_types" type="text" class="regular-text" value="<?php echo esc_attr( implode( ',', $s['post_types'] ) ); ?>" />
						<p class="description">Через запятую, например: <code>post,project</code></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="krv_title">Заголовок канала</label></th>
					<td>
						<input name="krv_vk_feed_settings[title]" id="krv_title" type="text" class="regular-text" value="<?php echo esc_attr( (string) $s['title'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
						<p class="description">Пусто = название сайта.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="krv_description">Описание канала</label></th>
					<td>
						<textarea name="krv_vk_feed_settings[description]" id="krv_description" class="large-text" rows="3" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>"><?php echo esc_textarea( (string) $s['description'] ); ?></textarea>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="krv_image">Логотип канала (URL)</label></th>
					<td><input name="krv_vk_feed_settings[image]" id="krv_image" type="url" class="large-text" value="<?php echo esc_attr( (string) $s['image'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row">Мин. обложка</th>
					<td>
						<input name="krv_vk_feed_settings[min_cover_w]" type="number" min="0" value="<?php echo esc_attr( (string) $s['min_cover_w'] ); ?>" class="small-text" /> ×
						<input name="krv_vk_feed_settings[min_cover_h]" type="number" min="0" value="<?php echo esc_attr( (string) $s['min_cover_h'] ); ?>" class="small-text" />
						<p class="description">Предупреждение в админке, если меньше. 0 = не проверять.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="krv_truncate">Обрезка текста (символов)</label></th>
					<td>
						<input name="krv_vk_feed_settings[truncate_chars]" id="krv_truncate" type="number" min="0" value="<?php echo esc_attr( (string) $s['truncate_chars'] ); ?>" class="small-text" />
						<p class="description">0 = полный текст. Иначе обрезка + ссылка «Читать на сайте».</p>
					</td>
				</tr>
				<tr>
					<th scope="row">UTM</th>
					<td>
						source <input name="krv_vk_feed_settings[utm_source]" type="text" value="<?php echo esc_attr( (string) $s['utm_source'] ); ?>" class="regular-text" style="width:8em" />
						medium <input name="krv_vk_feed_settings[utm_medium]" type="text" value="<?php echo esc_attr( (string) $s['utm_medium'] ); ?>" class="regular-text" style="width:8em" />
						campaign <input name="krv_vk_feed_settings[utm_campaign]" type="text" value="<?php echo esc_attr( (string) $s['utm_campaign'] ); ?>" class="regular-text" style="width:10em" />
						<p class="description">Добавляются к &lt;link&gt; item. Пустой source = без UTM.</p>
					</td>
				</tr>
			</table>
			<?php submit_button( 'Сохранить' ); ?>
		</form>
		<p>
			<button type="button" class="button" id="krv-vk-bust-cache">Сбросить кэш фида</button>
			<span id="krv-vk-bust-msg" style="margin-left:8px;"></span>
		</p>
		<script>
		document.getElementById('krv-vk-bust-cache')?.addEventListener('click', async () => {
			const msg = document.getElementById('krv-vk-bust-msg');
			msg.textContent = '…';
			const r = await fetch(ajaxurl, {
				method: 'POST',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: new URLSearchParams({action: 'krv_vk_feed_bust', _ajax_nonce: '<?php echo esc_js( wp_create_nonce( 'krv_vk_bust' ) ); ?>'})
			});
			const j = await r.json();
			msg.textContent = j.success ? 'Кэш сброшен' : 'Ошибка';
		});
		</script>
	</div>
	<?php
}

add_action(
	'wp_ajax_krv_vk_feed_bust',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		check_ajax_referer( 'krv_vk_bust' );
		krv_vk_feed_bust_cache();
		wp_send_json_success();
	}
);

/* --------------------------------------------------------------------------
 * Content helpers
 * -------------------------------------------------------------------------- */

/**
 * Channel meta for RSS header.
 *
 * @return array{title:string,link:string,description:string,language:string,image:string}
 */
function krv_vk_feed_channel(): array {
	$s = krv_vk_feed_settings();
	return array(
		'title'       => $s['title'] !== '' ? (string) $s['title'] : (string) get_bloginfo( 'name' ),
		'link'        => home_url( '/' ),
		'description' => $s['description'] !== '' ? (string) $s['description'] : (string) get_bloginfo( 'description' ),
		'language'    => 'ru',
		'image'       => (string) $s['image'],
	);
}

/**
 * Permalink with optional UTM.
 */
function krv_vk_feed_item_link( int $post_id ): string {
	$url = get_permalink( $post_id );
	if ( ! is_string( $url ) || $url === '' ) {
		return home_url( '/' );
	}
	$s = krv_vk_feed_settings();
	if ( (string) $s['utm_source'] === '' ) {
		return $url;
	}
	return add_query_arg(
		array_filter(
			array(
				'utm_source'   => (string) $s['utm_source'],
				'utm_medium'   => (string) $s['utm_medium'],
				'utm_campaign' => (string) $s['utm_campaign'],
			)
		),
		$url
	);
}

function krv_vk_image_url_to_full( string $url ): string {
	$clean = preg_replace( '/-\d+x\d+(?=\.(?:jpe?g|png|gif|webp|avif)(?:\?|$))/i', '', $url );
	return is_string( $clean ) && $clean !== '' ? $clean : $url;
}

function krv_vk_featured_url( int $post_id ): string {
	if ( ! has_post_thumbnail( $post_id ) ) {
		return '';
	}
	$url = get_the_post_thumbnail_url( $post_id, 'full' );
	return is_string( $url ) && $url !== '' ? esc_url_raw( $url ) : '';
}

function krv_vk_mime( string $url ): string {
	$type = wp_check_filetype( strtok( $url, '?' ) )['type'] ?? '';
	return $type !== '' ? $type : 'image/jpeg';
}

/**
 * Clean <img> → src+alt; fill empty alt from fallback.
 */
function krv_vk_clean_img_tag( string $tag, string $fallback_alt = '' ): string {
	$src = '';
	$alt = '';

	if ( preg_match( '/\bsrc=["\']([^"\']+)["\']/i', $tag, $m ) ) {
		$src = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	if ( $src === '' || str_contains( $src, 'data:image' ) ) {
		foreach ( array( 'data-src', 'data-lazy-src', 'data-original' ) as $attr ) {
			if ( preg_match( '/\b' . preg_quote( $attr, '/' ) . '=["\']([^"\']+)["\']/i', $tag, $m ) ) {
				$src = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				break;
			}
		}
	}
	if ( preg_match( '/\balt=["\']([^"\']*)["\']/i', $tag, $m ) ) {
		$alt = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	if ( $src === '' ) {
		return '';
	}
	if ( trim( $alt ) === '' && $fallback_alt !== '' ) {
		$alt = $fallback_alt;
	}
	// Try attachment alt by URL basename.
	if ( trim( $alt ) === '' ) {
		$att_id = attachment_url_to_postid( krv_vk_image_url_to_full( $src ) );
		if ( $att_id ) {
			$alt = (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true );
		}
	}
	$src = krv_vk_image_url_to_full( $src );
	return sprintf( '<img src="%s" alt="%s"/>', esc_url( $src ), esc_attr( $alt ) );
}

function krv_vk_kses( string $html ): string {
	$allowed = array(
		'p'          => array(),
		'br'         => array(),
		'strong'     => array(),
		'b'          => array(),
		'em'         => array(),
		'i'          => array(),
		'u'          => array(),
		's'          => array(),
		'ul'         => array(),
		'ol'         => array(),
		'li'         => array(),
		'h1'         => array(),
		'h2'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'blockquote' => array(),
		'pre'        => array(),
		'code'       => array(),
		'hr'         => array(),
		'a'          => array(
			'href'   => true,
			'title'  => true,
			'target' => true,
			'rel'    => true,
		),
		'figure'     => array(),
		'figcaption' => array(),
		'img'        => array(
			'src' => true,
			'alt' => true,
		),
		'table'      => array(),
		'thead'      => array(),
		'tbody'      => array(),
		'tr'         => array(),
		'th'         => array(),
		'td'         => array(),
	);
	return wp_kses( $html, $allowed );
}

/**
 * Truncate HTML roughly by text length; keep balance; append read-more.
 */
function krv_vk_maybe_truncate( string $html, int $limit, string $more_url, string $title ): string {
	if ( $limit <= 0 ) {
		return $html;
	}
	$text = wp_strip_all_tags( $html );
	if ( function_exists( 'mb_strlen' ) ) {
		if ( mb_strlen( $text ) <= $limit ) {
			return $html;
		}
	} elseif ( strlen( $text ) <= $limit ) {
		return $html;
	}

	// Prefer cut at paragraph.
	$parts = preg_split( '#(</p>)#i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) || $parts === array() ) {
		$short = wp_html_excerpt( $html, $limit, '…' );
	} else {
		$buf   = '';
		$short = '';
		foreach ( $parts as $part ) {
			$buf .= $part;
			$plain = wp_strip_all_tags( $buf );
			$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $plain ) : strlen( $plain );
			$short = $buf;
			if ( $len >= $limit && str_ends_with( strtolower( $part ), '</p>' ) ) {
				break;
			}
		}
		if ( $short === '' ) {
			$short = wp_html_excerpt( $html, $limit, '…' );
		}
	}

	$more = sprintf(
		'<p><a href="%s">Читать на сайте: %s</a></p>',
		esc_url( $more_url ),
		esc_html( $title )
	);
	return rtrim( $short ) . "\n" . $more;
}

/**
 * Build clean article HTML for one post.
 */
function krv_vk_item_content( WP_Post $post ): string {
	$settings = krv_vk_feed_settings();
	$title    = get_the_title( $post );
	$link     = krv_vk_feed_item_link( (int) $post->ID );

	$content = $post->post_content;
	$content = apply_filters( 'the_content', $content );
	$content = str_replace( ']]>', ']]&gt;', $content );

	$content = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $content ) ?? $content;
	$content = preg_replace( '#<style\b[^>]*>.*?</style>#is', '', $content ) ?? $content;

	// figcaption → temporary data for alt of nearby images.
	$content = preg_replace_callback(
		'/<img\b[^>]*>/i',
		static function ( array $m ) use ( $title ) {
			return krv_vk_clean_img_tag( $m[0], $title );
		},
		$content
	) ?? $content;

	// If figure has figcaption, prefer it as alt for its img.
	$content = preg_replace_callback(
		'#<figure>(.*?)</figure>#is',
		static function ( array $m ) use ( $title ) {
			$inner = $m[1];
			$cap   = '';
			if ( preg_match( '#<figcaption[^>]*>(.*?)</figcaption>#is', $inner, $cm ) ) {
				$cap = trim( wp_strip_all_tags( $cm[1] ) );
			}
			$inner = preg_replace_callback(
				'/<img\b[^>]*>/i',
				static function ( array $im ) use ( $cap, $title ) {
					return krv_vk_clean_img_tag( $im[0], $cap !== '' ? $cap : $title );
				},
				$inner
			);
			return '<figure>' . $inner . '</figure>';
		},
		$content
	) ?? $content;

	$content = preg_replace(
		'#<p>\s*(<img\b[^>]*/?>)\s*</p>#i',
		'<figure>$1</figure>',
		$content
	) ?? $content;

	$content = krv_vk_kses( $content );
	$content = preg_replace( '#<figure>\s*</figure>#i', '', $content ) ?? $content;
	$content = preg_replace_callback(
		'/<img\b[^>]*>/i',
		static function ( array $m ) use ( $title ) {
			return krv_vk_clean_img_tag( $m[0], $title );
		},
		$content
	) ?? $content;
	$content = trim( $content );

	$featured = krv_vk_featured_url( (int) $post->ID );
	if ( $featured !== '' ) {
		$path     = (string) ( wp_parse_url( $featured, PHP_URL_PATH ) ?: '' );
		$basename = $path !== '' ? pathinfo( $path, PATHINFO_FILENAME ) : '';
		if ( $basename !== '' ) {
			$pattern = '#^\s*<figure>\s*<img\b[^>]*src=["\'][^"\']*'
				. preg_quote( $basename, '#' )
				. '(?:-\d+x\d+)?\.(?:jpe?g|png|gif|webp|avif)[^"\']*["\'][^>]*/?>\s*</figure>\s*#i';
			$content = preg_replace( $pattern, '', $content, 1 ) ?? $content;
		}

		$alt = (string) get_post_meta( get_post_thumbnail_id( $post->ID ), '_wp_attachment_image_alt', true );
		if ( $alt === '' ) {
			$alt = $title;
		}
		$lead    = sprintf(
			'<figure><img src="%s" alt="%s"/></figure>',
			esc_url( $featured ),
			esc_attr( $alt )
		);
		$content = $lead . "\n" . ltrim( $content );
	}

	$content = krv_vk_maybe_truncate(
		$content,
		(int) $settings['truncate_chars'],
		$link,
		$title
	);

	return $content;
}

function krv_vk_item_excerpt( WP_Post $post ): string {
	$excerpt = $post->post_excerpt !== '' ? $post->post_excerpt : wp_strip_all_tags( $post->post_content );
	$excerpt = wp_strip_all_tags( $excerpt );
	$excerpt = preg_replace( '/\s+/u', ' ', $excerpt ) ?? $excerpt;
	$excerpt = trim( $excerpt );
	if ( function_exists( 'mb_substr' ) ) {
		if ( mb_strlen( $excerpt ) > 400 ) {
			$excerpt = mb_substr( $excerpt, 0, 397 ) . '…';
		}
	} elseif ( strlen( $excerpt ) > 400 ) {
		$excerpt = substr( $excerpt, 0, 397 ) . '…';
	}
	return $excerpt;
}

function krv_vk_xml_text( string $text ): string {
	return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/** URL for XML attributes/text (&amp; not &#038;). */
function krv_vk_xml_url( string $url ): string {
	return htmlspecialchars( $url, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/**
 * Build full RSS XML string.
 */
function krv_vk_feed_build_xml(): string {
	$settings = krv_vk_feed_settings();
	$channel  = krv_vk_feed_channel();

	$query = new WP_Query(
		array(
			'post_type'           => $settings['post_types'],
			'post_status'         => 'publish',
			'posts_per_page'      => (int) $settings['max_posts'],
			'orderby'             => 'date',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'has_password'        => false,
			'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => KRV_VK_FEED_EXCLUDE_META,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => KRV_VK_FEED_EXCLUDE_META,
					'value'   => '1',
					'compare' => '!=',
				),
			),
		)
	);

	ob_start();
	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	?>
<rss version="2.0"
	xmlns:content="http://purl.org/rss/1.0/modules/content/"
	xmlns:dc="http://purl.org/dc/elements/1.1/"
	xmlns:atom="http://www.w3.org/2005/Atom"
	xmlns:media="http://search.yahoo.com/mrss/">
  <channel>
    <title><?php echo krv_vk_xml_text( $channel['title'] ); ?></title>
    <link><?php echo krv_vk_xml_url( $channel['link'] ); ?></link>
    <description><?php echo krv_vk_xml_text( $channel['description'] ); ?></description>
    <language><?php echo krv_vk_xml_text( $channel['language'] ); ?></language>
    <generator>krivoshein.site VK RSS</generator>
    <atom:link href="<?php echo krv_vk_xml_url( home_url( '/feed/' . KRV_VK_FEED_SLUG . '/' ) ); ?>" rel="self" type="application/rss+xml"/>
    <image>
      <url><?php echo krv_vk_xml_url( $channel['image'] ); ?></url>
      <title><?php echo krv_vk_xml_text( $channel['title'] ); ?></title>
      <link><?php echo krv_vk_xml_url( $channel['link'] ); ?></link>
    </image>
<?php
	while ( $query->have_posts() ) {
		$query->the_post();
		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			continue;
		}
		$link    = krv_vk_feed_item_link( (int) $post->ID );
		$title   = get_the_title( $post );
		$author  = get_the_author_meta( 'display_name', (int) $post->post_author );
		$pub     = get_post_time( 'r', true, $post );
		$excerpt = krv_vk_item_excerpt( $post );
		$html    = krv_vk_item_content( $post );
		$cover   = krv_vk_featured_url( (int) $post->ID );
		$cats    = get_the_category( (int) $post->ID );
		?>
    <item>
      <title><?php echo krv_vk_xml_text( $title ); ?></title>
      <link><?php echo krv_vk_xml_url( $link ); ?></link>
      <guid isPermaLink="false"><?php echo krv_vk_xml_text( get_the_guid( $post ) ); ?></guid>
      <pubDate><?php echo krv_vk_xml_text( $pub ); ?></pubDate>
      <dc:creator><?php echo krv_vk_xml_text( $author !== '' ? $author : 'Aleksey Krivoshein' ); ?></dc:creator>
      <description><![CDATA[<?php echo $excerpt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>]]></description>
      <content:encoded><![CDATA[<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>]]></content:encoded>
<?php
		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			foreach ( $cats as $cat ) {
				$name = trim( (string) $cat->name );
				if ( $name === '' ) {
					continue;
				}
				echo '      <category>' . krv_vk_xml_text( $name ) . "</category>\n";
			}
		}
		if ( $cover !== '' ) {
			$mime = krv_vk_mime( $cover );
			echo '      <enclosure url="' . krv_vk_xml_url( $cover ) . '" type="' . krv_vk_xml_text( $mime ) . '"/>' . "\n";
			echo '      <media:content url="' . krv_vk_xml_url( $cover ) . '" type="' . krv_vk_xml_text( $mime ) . '" medium="image"/>' . "\n";
		}
		?>
    </item>
<?php
	}
	wp_reset_postdata();
	?>
  </channel>
</rss>
	<?php
	return (string) ob_get_clean();
}

/**
 * Render feed (with optional cache). No external notifications.
 */
function krv_vk_feed_render(): void {
	status_header( 200 );
	header( 'Content-Type: application/rss+xml; charset=UTF-8', true );
	header( 'X-Robots-Tag: noindex, follow', true );

	$settings = krv_vk_feed_settings();
	$ttl      = (int) $settings['cache_ttl'];
	$xml      = false;

	if ( $ttl > 0 ) {
		$cached = get_transient( KRV_VK_FEED_CACHE_KEY );
		if ( is_string( $cached ) && $cached !== '' ) {
			$xml = $cached;
			header( 'X-VK-RSS-Cache: HIT' );
		}
	}

	if ( $xml === false ) {
		$xml = krv_vk_feed_build_xml();
		if ( $ttl > 0 && is_string( $xml ) && $xml !== '' ) {
			set_transient( KRV_VK_FEED_CACHE_KEY, $xml, $ttl );
		}
		header( 'X-VK-RSS-Cache: MISS' );
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- full RSS document
	echo $xml;
	exit;
}
