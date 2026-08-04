<?php
/**
 * Plugin Name: KRV RAG service card + WP demo page
 * Description: RAG demo as WordPress shortcode/page, cards in services, menu items.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KRV_RAG_DEMO_URL = '/rag-demo/';
const KRV_RAG_API_BASE = 'https://support.krivoshein.site';

/**
 * Homepage #uslugi: do not inject RAG tile (kept on /servisy/ and /rag-demo/).
 *
 * @param array<int, array<string, mixed>> $items Items.
 * @return array<int, array<string, mixed>>
 */
function krv_rag_landing_service_item( array $items ): array {
	// Strip any RAG/demo rows if present in ACF data; never append.
	$out = array();
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$title = (string) ( $item['title'] ?? '' );
		$url   = (string) ( $item['url'] ?? '' );
		if ( str_contains( $title, 'RAG' ) || str_contains( $url, '/rag-demo' ) ) {
			continue;
		}
		$out[] = $item;
	}
	return $out;
}
add_filter( 'krv_services_landing_items', 'krv_rag_landing_service_item', 20 );

/**
 * /servisy/ grid extra card (if shortcode filter exists).
 *
 * @param array<int, array<string, string>> $cards Cards.
 * @return array<int, array<string, string>>
 */
function krv_rag_showcase_extra_card( array $cards ): array {
	// Dedupe: only one RAG card (title or /rag-demo/ URL).
	$out = array();
	$seen_rag = false;
	foreach ( $cards as $c ) {
		if ( ! is_array( $c ) ) {
			continue;
		}
		$title = (string) ( $c['title'] ?? '' );
		$url   = (string) ( $c['url'] ?? '' );
		$is_rag = str_contains( $title, 'RAG' ) || str_contains( $url, '/rag-demo' );
		if ( $is_rag ) {
			if ( $seen_rag ) {
				continue;
			}
			$seen_rag = true;
		}
		$out[] = $c;
	}
	if ( ! $seen_rag ) {
		$out[] = array(
			'title'       => 'RAG-демо (AI-база)',
			'url'         => home_url( KRV_RAG_DEMO_URL ),
			'description' => 'Живое демо: GigaChat отвечает по блогу и прайсу со ссылками. Внедрение в пакет AI-ready.',
			'icon'        => 'rag',
			'letter'      => 'R',
		);
	}
	return $out;
}
add_filter( 'krv_services_showcase_extra_cards', 'krv_rag_showcase_extra_card', 20 );

/**
 * Linked tile styles.
 */
function krv_rag_service_card_css(): void {
	if ( is_admin() ) {
		return;
	}
	echo '<style id="krv-rag-service-card">
	a.krv-landing-service-item--link{display:block;text-decoration:none;color:inherit;transition:transform .15s ease,box-shadow .15s ease}
	a.krv-landing-service-item--link:hover{transform:translateY(-2px)}
	a.krv-service-page-card--external .krv-service-page-no-image{background:linear-gradient(135deg,#315fe8 0%,#1e3a8a 100%);color:#fff;font-weight:700}
	.krv-blog-rag-demo{--krv-rag-accent:#315fe8;--krv-rag-line:rgba(49,95,232,.18);--krv-rag-muted:#5b6b7c;max-width:820px;margin:0 auto 2rem}
	.krv-blog-rag-demo h2.krv-rag-h{font-size:1.35rem;margin:0 0 .5rem;letter-spacing:-.02em}
	.krv-blog-rag-demo .krv-rag-lead{color:var(--krv-rag-muted);margin:0 0 1rem;line-height:1.55}
	.krv-blog-rag-demo .krv-rag-pipe{display:grid;grid-template-columns:repeat(4,1fr);gap:.5rem;margin:0 0 1rem}
	@media(max-width:700px){.krv-blog-rag-demo .krv-rag-pipe{grid-template-columns:1fr 1fr}}
	.krv-blog-rag-demo .krv-rag-step{border:1px solid var(--krv-rag-line);border-radius:12px;padding:.7rem .75rem;font-size:.82rem;background:rgba(49,95,232,.04)}
	.krv-blog-rag-demo .krv-rag-step b{display:block;color:var(--krv-rag-accent);font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.2rem}
	.krv-blog-rag-demo .krv-rag-stats{display:flex;flex-wrap:wrap;gap:.45rem;margin:0 0 .9rem;font-size:.82rem;color:var(--krv-rag-muted)}
	.krv-blog-rag-demo .krv-rag-stats span{border:1px solid var(--krv-rag-line);border-radius:999px;padding:.2rem .7rem;background:#fff}
	.krv-blog-rag-demo .krv-rag-panel{border:1px solid var(--krv-rag-line);border-radius:16px;padding:1rem;margin:0 0 1rem;background:#fff}
	.krv-blog-rag-demo .krv-rag-chips{display:flex;flex-wrap:wrap;gap:.45rem;margin:0 0 .75rem}
	.krv-blog-rag-demo .krv-rag-chips button{border:1px solid var(--krv-rag-line);background:#f5f8ff;color:inherit;border-radius:999px;padding:.45rem .75rem;font-size:.82rem;cursor:pointer}
	.krv-blog-rag-demo .krv-rag-chips button:hover{border-color:var(--krv-rag-accent)}
	.krv-blog-rag-demo .krv-rag-row{display:flex;gap:.5rem}
	.krv-blog-rag-demo .krv-rag-row input{flex:1;border:1px solid var(--krv-rag-line);border-radius:12px;padding:.7rem .85rem;font-size:1rem}
	.krv-blog-rag-demo .krv-rag-row button.primary{background:var(--krv-rag-accent);color:#fff;border:0;border-radius:12px;padding:0 1rem;font-weight:600;cursor:pointer;white-space:nowrap}
	.krv-blog-rag-demo .krv-rag-row button.primary:disabled{opacity:.55;cursor:wait}
	.krv-blog-rag-demo .krv-rag-answer{white-space:pre-wrap;margin:0;line-height:1.55}
	.krv-blog-rag-demo .krv-rag-answer a{color:var(--krv-rag-accent);font-weight:600;text-decoration:underline;text-underline-offset:2px;word-break:break-all}
	.krv-blog-rag-demo .krv-rag-answer a:hover{text-decoration:underline}
	.krv-blog-rag-demo .krv-rag-meta{margin-top:.6rem;font-size:.8rem;color:var(--krv-rag-muted)}
	.krv-blog-rag-demo .krv-rag-meta .ok{color:#15803d}
	.krv-blog-rag-demo .krv-rag-meta .off{color:#b45309}
	.krv-blog-rag-demo .krv-rag-sources{list-style:none;margin:0;padding:0}
	.krv-blog-rag-demo .krv-rag-sources li{border-top:1px solid var(--krv-rag-line);padding:.7rem 0}
	.krv-blog-rag-demo .krv-rag-sources a{color:var(--krv-rag-accent);font-weight:600;text-decoration:none}
	.krv-blog-rag-demo .krv-rag-sources a:hover{text-decoration:underline}
	.krv-blog-rag-demo .krv-rag-snip{color:var(--krv-rag-muted);font-size:.86rem;margin-top:.25rem}
	.krv-blog-rag-demo .krv-rag-cta{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.75rem}
	.krv-blog-rag-demo .krv-rag-cta a{display:inline-block;padding:.55rem .9rem;border-radius:10px;font-weight:600;font-size:.9rem;text-decoration:none}
	.krv-blog-rag-demo .krv-rag-cta a.main{background:var(--krv-rag-accent);color:#fff}
	.krv-blog-rag-demo .krv-rag-cta a.ghost{border:1px solid var(--krv-rag-line);color:inherit}
	/* Dark theme: readable chips, panels, inputs (html[data-theme], body.dark) */
	html[data-theme="dark"] .krv-blog-rag-demo,
	body.dark .krv-blog-rag-demo,
	.dark .krv-blog-rag-demo{
		--krv-rag-accent:#6b9bff;
		--krv-rag-line:rgba(107,155,255,.32);
		--krv-rag-muted:#a8b4c4;
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-panel,
	body.dark .krv-blog-rag-demo .krv-rag-panel,
	.dark .krv-blog-rag-demo .krv-rag-panel{
		background:rgba(255,255,255,.06);
		border-color:var(--krv-rag-line);
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-stats span,
	body.dark .krv-blog-rag-demo .krv-rag-stats span,
	.dark .krv-blog-rag-demo .krv-rag-stats span{
		background:rgba(255,255,255,.08);
		border-color:var(--krv-rag-line);
		color:var(--krv-rag-muted);
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-step,
	body.dark .krv-blog-rag-demo .krv-rag-step,
	.dark .krv-blog-rag-demo .krv-rag-step{
		background:rgba(107,155,255,.1);
		border-color:var(--krv-rag-line);
		color:inherit;
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-chips button,
	body.dark .krv-blog-rag-demo .krv-rag-chips button,
	.dark .krv-blog-rag-demo .krv-rag-chips button{
		background:rgba(107,155,255,.16);
		border:1px solid rgba(107,155,255,.45);
		color:#e8eef8;
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-chips button:hover,
	body.dark .krv-blog-rag-demo .krv-rag-chips button:hover,
	.dark .krv-blog-rag-demo .krv-rag-chips button:hover{
		background:rgba(107,155,255,.28);
		border-color:#6b9bff;
		color:#fff;
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-row input,
	body.dark .krv-blog-rag-demo .krv-rag-row input,
	.dark .krv-blog-rag-demo .krv-rag-row input{
		background:rgba(0,0,0,.25);
		border-color:var(--krv-rag-line);
		color:inherit;
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-row input::placeholder,
	body.dark .krv-blog-rag-demo .krv-rag-row input::placeholder{
		color:rgba(168,180,196,.85);
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-cta a.ghost,
	body.dark .krv-blog-rag-demo .krv-rag-cta a.ghost,
	.dark .krv-blog-rag-demo .krv-rag-cta a.ghost{
		border-color:var(--krv-rag-line);
		color:#e8eef8;
	}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-meta .ok,
	body.dark .krv-blog-rag-demo .krv-rag-meta .ok{color:#4ade80}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-meta .off,
	body.dark .krv-blog-rag-demo .krv-rag-meta .off{color:#fbbf24}
	html[data-theme="dark"] .krv-blog-rag-demo .krv-rag-sources a,
	body.dark .krv-blog-rag-demo .krv-rag-sources a{color:#8eb4ff}
	</style>';
}
add_action( 'wp_head', 'krv_rag_service_card_css', 40 );

/**
 * Shortcode: full demo UI inside WordPress page shell.
 *
 * @return string
 */
function krv_blog_rag_demo_shortcode(): string {
	$api = esc_url( KRV_RAG_API_BASE );
	ob_start();
	?>
	<div class="krv-blog-rag-demo" id="krv-blog-rag-demo" data-api="<?php echo $api; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
		<h2 class="krv-rag-h">Как работает RAG по блогу</h2>
		<p class="krv-rag-lead">
			Вопрос → поиск фрагментов в статьях блога → ответ <strong>GigaChat</strong> только по найденному
			→ ссылки на источники. Так выглядит AI-база знаний (не «нейросеть от себя»).
		</p>

		<div class="krv-rag-pipe" aria-hidden="true">
			<div class="krv-rag-step"><b>1. Индекс</b>Посты WP → чанки</div>
			<div class="krv-rag-step"><b>2. Retrieval</b>Top‑k по вопросу</div>
			<div class="krv-rag-step"><b>3. GigaChat</b>Ответ по CONTEXT</div>
			<div class="krv-rag-step"><b>4. Источники</b>Ссылки на статьи</div>
		</div>

		<div class="krv-rag-stats" id="krv-rag-stats">Загрузка индекса…</div>

		<div class="krv-rag-panel">
			<div class="krv-rag-chips" id="krv-rag-chips">
				<button type="button" data-q="Сколько стоят услуги? Какой прайс: диагностика, поддержка, лендинг, VPS, Директ, боты, AI-ready?">Прайс / цены</button>
				<button type="button" data-q="Что такое AI-ready и зачем llms.txt?">AI-ready / llms.txt</button>
				<button type="button" data-q="Как настроить VPS и сколько это стоит?">VPS цена</button>
				<button type="button" data-q="Что делать если Beget под санкциями?">Beget / санкции</button>
				<button type="button" data-q="Как сделать бота для заявок в MAX или Telegram?">Боты</button>
				<button type="button" data-q="Перенос почты с Яндекс 360 на Beget">Почта</button>
			</div>
			<div class="krv-rag-row">
				<input id="krv-rag-q" type="text" maxlength="500" placeholder="Вопрос по блогу…" autocomplete="off" />
				<button class="primary" id="krv-rag-ask" type="button">Спросить</button>
			</div>
			<div class="krv-rag-cta">
				<a class="main" href="https://ai-ready.krivoshein.site/">Заказать AI-ready →</a>
				<a class="ghost" href="https://ai-ready.krivoshein.site/#packages">Тарифы</a>
				<a class="ghost" href="<?php echo esc_url( home_url( '/contacts/' ) ); ?>">Контакты</a>
			</div>
		</div>

		<div class="krv-rag-panel" id="krv-rag-out" hidden>
			<p class="krv-rag-answer" id="krv-rag-answer"></p>
			<div class="krv-rag-meta" id="krv-rag-meta"></div>
		</div>

		<div class="krv-rag-panel" id="krv-rag-src-panel" hidden>
			<strong>Источники из блога</strong>
			<ul class="krv-rag-sources" id="krv-rag-sources"></ul>
		</div>

		<p class="krv-rag-lead" style="font-size:.85rem;margin-bottom:0">
			Демо с лимитом вопросов. Полное внедрение на вашем WordPress — в пакетах
			<a href="https://ai-ready.krivoshein.site/">AI-ready</a> / Bot-ready.
		</p>
	</div>
	<script>
	(function(){
		var root = document.getElementById('krv-blog-rag-demo');
		if (!root) return;
		var API = root.getAttribute('data-api') || 'https://support.krivoshein.site';
		function $(id){ return document.getElementById(id); }
		function esc(s){
			return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
		}
		/** Escape text, then turn bare URLs into safe <a> links. */
		function linkify(s){
			var t = esc(s || '');
			// http(s)://... until whitespace or common trailing punctuation
			return t.replace(
				/(https?:\/\/[^\s<&]+)/g,
				function(url){
					var clean = url.replace(/[.,;:!?)\]]+$/,'');
					var trail = url.slice(clean.length);
					return '<a href="' + clean + '" target="_blank" rel="noopener noreferrer">' + clean + '</a>' + trail;
				}
			);
		}
		function setAnswer(htmlOrText, asHtml){
			var el = $('krv-rag-answer');
			if (!el) return;
			if (asHtml) el.innerHTML = htmlOrText;
			else el.innerHTML = linkify(htmlOrText);
		}
		async function loadStatus(){
			try{
				var r = await fetch(API + '/api/v1/blog-rag/status');
				var j = await r.json();
				$('krv-rag-stats').innerHTML = [
					'<span>Постов: <strong>' + (j.posts ?? '—') + '</strong></span>',
					'<span>Чанков: <strong>' + (j.chunks ?? '—') + '</strong></span>',
					'<span>Провайдер: <strong>' + (j.provider_preferred || '—') + '</strong></span>',
					j.built_age_sec != null ? '<span>Индекс: <strong>' + Math.round(j.built_age_sec/60) + ' мин</strong> назад</span>' : ''
				].join('');
			}catch(e){
				$('krv-rag-stats').innerHTML = '<span>Статус недоступен</span>';
			}
		}
		async function ask(q){
			q = (q || '').trim();
			if (!q) return;
			$('krv-rag-q').value = q;
			$('krv-rag-ask').disabled = true;
			$('krv-rag-out').hidden = false;
			setAnswer('Думаю… (retrieval + GigaChat)');
			$('krv-rag-meta').textContent = '';
			$('krv-rag-src-panel').hidden = true;
			$('krv-rag-sources').innerHTML = '';
			try{
				var r = await fetch(API + '/api/v1/blog-rag/ask', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({ message: q })
				});
				var j = await r.json().catch(function(){ return {}; });
				if (!r.ok) {
					var d = j.detail;
					var detail = typeof d === 'string' ? d : (Array.isArray(d) ? d.map(function(x){return x.msg||x;}).join('; ') : (r.statusText || ('HTTP '+r.status)));
					throw new Error(detail);
				}
				setAnswer(j.answer || '—');
				var prov = j.provider || '—';
				var hits = (j.stats && j.stats.hits != null) ? j.stats.hits : ((j.sources||[]).length);
				$('krv-rag-meta').innerHTML = 'provider=<span class="' + (prov==='offline'?'off':'ok') + '">' + esc(prov) + '</span> · hits=' + hits;
				if (j.sources && j.sources.length) {
					$('krv-rag-src-panel').hidden = false;
					$('krv-rag-sources').innerHTML = j.sources.map(function(s,i){
						return '<li><a href="' + esc(s.url) + '" target="_blank" rel="noopener noreferrer">[' + (i+1) + '] ' + esc(s.title) + '</a>' +
							(s.date ? ' <span style="opacity:.7;font-size:.8rem">' + esc(s.date) + '</span>' : '') +
							'<div class="krv-rag-snip">' + esc(s.snippet || '') + '</div></li>';
					}).join('');
				}
			}catch(e){
				var errMsg = 'Ошибка: ' + (e.message || e) +
					(String(e.message||'').indexOf('лимит') >= 0 || String(e.message||'').indexOf('429') >= 0
						? ' → https://ai-ready.krivoshein.site/' : '');
				setAnswer(errMsg);
			}finally{
				$('krv-rag-ask').disabled = false;
			}
		}
		$('krv-rag-ask').addEventListener('click', function(){ ask($('krv-rag-q').value); });
		$('krv-rag-q').addEventListener('keydown', function(e){ if (e.key === 'Enter') ask($('krv-rag-q').value); });
		$('krv-rag-chips').addEventListener('click', function(e){
			var b = e.target.closest('button[data-q]');
			if (b) ask(b.getAttribute('data-q'));
		});
		loadStatus();
	})();
	</script>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'krv_blog_rag_demo', 'krv_blog_rag_demo_shortcode' );

/**
 * Create / update WP page for the demo (theme shell).
 */
function krv_rag_ensure_wp_page(): void {
	$existing = get_page_by_path( 'rag-demo' );
	$content  = "<!-- wp:paragraph -->\n<p>Живое демо AI-базы знаний по материалам блога. Ответы через GigaChat со ссылками на статьи. Полное внедрение — на <a href=\"https://ai-ready.krivoshein.site/\">AI-ready</a>.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[krv_blog_rag_demo]\n<!-- /wp:shortcode -->";

	if ( $existing instanceof WP_Post ) {
		// Keep content in sync if shortcode missing.
		if ( ! str_contains( (string) $existing->post_content, '[krv_blog_rag_demo]' ) ) {
			wp_update_post(
				array(
					'ID'           => $existing->ID,
					'post_content' => $content,
					'post_status'  => 'publish',
				)
			);
		}
		update_option( 'krv_rag_page_id', (int) $existing->ID, false );
		return;
	}

	$page_id = wp_insert_post(
		array(
			'post_title'   => 'RAG-демо (AI-база)',
			'post_name'    => 'rag-demo',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_content' => $content,
			'post_author'  => 1,
		),
		true
	);

	if ( ! is_wp_error( $page_id ) && $page_id ) {
		update_option( 'krv_rag_page_id', (int) $page_id, false );
		// Purge services cache so card links stay correct.
		delete_transient( 'krv_services_showcase_v1' );
	}
}
add_action( 'init', 'krv_rag_ensure_wp_page', 25 );

/**
 * Ensure menu items under Сервисы + Услуги.
 */
function krv_rag_ensure_menu_item(): void {
	if ( ! function_exists( 'wp_update_nav_menu_item' ) ) {
		return;
	}

	$menus = wp_get_nav_menus();
	$menu  = null;
	foreach ( $menus as $m ) {
		if ( $m->slug === 'new' || $m->name === 'New' ) {
			$menu = $m;
			break;
		}
	}
	if ( ! $menu ) {
		return;
	}

	$items         = wp_get_nav_menu_items( $menu->term_id ) ?: array();
	$parent_servisy = 0;
	$parent_uslugi  = 0;
	$has_servisy    = false;
	$has_uslugi     = false;

	foreach ( $items as $item ) {
		$url = untrailingslashit( (string) $item->url );
		if ( $url === untrailingslashit( home_url( '/servisy' ) ) ) {
			$parent_servisy = (int) $item->ID;
		}
		if ( str_contains( (string) $item->url, '#uslugi' ) || ( $item->title === 'Услуги' && (int) $item->menu_item_parent === 0 ) ) {
			$parent_uslugi = (int) $item->ID;
		}
		if ( str_contains( (string) $item->url, '/rag-demo' ) ) {
			if ( (int) $item->menu_item_parent === $parent_servisy || (int) $item->menu_item_parent === 7021 ) {
				$has_servisy = true;
			}
			if ( (int) $item->menu_item_parent === $parent_uslugi || (int) $item->menu_item_parent === 9099 ) {
				$has_uslugi = true;
			}
		}
	}

	$targets = array();
	if ( $parent_servisy && ! $has_servisy ) {
		$targets[] = $parent_servisy;
	}
	if ( $parent_uslugi && ! $has_uslugi ) {
		$targets[] = $parent_uslugi;
	}

	foreach ( $targets as $parent ) {
		wp_update_nav_menu_item(
			$menu->term_id,
			0,
			array(
				'menu-item-title'     => 'RAG-демо (AI-база)',
				'menu-item-url'       => home_url( KRV_RAG_DEMO_URL ),
				'menu-item-status'    => 'publish',
				'menu-item-type'      => 'custom',
				'menu-item-parent-id' => $parent,
				'menu-item-position'  => 50,
			)
		);
	}
}
add_action( 'init', 'krv_rag_ensure_menu_item', 35 );
