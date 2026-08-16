<?php
/**
 * Plugin Name: KRV Cookie Consent (light)
 * Description: RF opt-out consent. Default ALL on: necessary + analytics + RSYA ads. User can disable. Footer #gdpr_cookie_modal supported.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy / cookie policy URL.
 */
function krv_cookie_policy_url(): string {
	$page_id = (int) get_option( 'wp_page_for_privacy_policy' );
	if ( $page_id > 0 ) {
		$url = get_permalink( $page_id );
		if ( is_string( $url ) && $url !== '' ) {
			return $url;
		}
	}
	return home_url( '/politika-v-otnoshenii-obrabotki-personalnyh-dannyh/' );
}

/**
 * Analytics HTML (Metrika + Top100).
 */
function krv_cookie_analytics_html(): string {
	return <<<'HTML'
<!-- Yandex.Metrika counter -->
<script type="text/javascript">
(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
m[i].l=1*new Date();
for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}
k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})
(window, document, "script", "https://mc.yandex.ru/metrika/tag.js", "ym");
ym(51907757, "init", { clickmap:true, trackLinks:true, accurateTrackBounce:true });
</script>
<noscript><div><img src="https://mc.yandex.ru/watch/51907757" style="position:absolute; left:-9999px;" alt="" /></div></noscript>
<!-- /Yandex.Metrika counter -->
<!-- Top100 (Kraken) Counter -->
<script>
(function (w, d, c) {
  (w[c] = w[c] || []).push(function() {
    var options = { project: 7712953 };
    try { w.top100Counter = new top100(options); } catch (e) {}
  });
  var n = d.getElementsByTagName("script")[0],
      s = d.createElement("script"),
      f = function () { n.parentNode.insertBefore(s, n); };
  s.type = "text/javascript";
  s.async = true;
  s.src = (d.location.protocol === "https:" ? "https:" : "http:") + "//st.top100.ru/top100/top100.js";
  if (w.opera === "[object Opera]") { d.addEventListener("DOMContentLoaded", f, false); }
  else { f(); }
})(window, document, "_top100q");
</script>
<noscript><img src="//counter.rambler.ru/top100.cnt?pid=7712953" alt="" /></noscript>
<!-- END Top100 -->
HTML;
}

/**
 * Front markup + tiny CSS/JS.
 */
function krv_cookie_consent_render(): void {
	if ( is_admin() ) {
		return;
	}

	$policy = esc_url( krv_cookie_policy_url() );
	?>
<style id="krv-cookie-consent-css">
.krv-cookie-bar{position:fixed;left:0;right:0;bottom:0;z-index:99990;display:none;padding:12px 16px;background:rgba(255,255,255,.97);border-top:1px solid rgba(15,35,80,.1);box-shadow:0 -8px 28px rgba(15,35,80,.1);font-family:Poppins,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#333}
.krv-cookie-bar.is-open{display:block}
.krv-cookie-bar__inner{max-width:1100px;margin:0 auto;display:flex;flex-wrap:wrap;gap:12px 16px;align-items:center;justify-content:space-between}
.krv-cookie-bar__text{flex:1 1 280px;margin:0;font-size:.9rem;line-height:1.45;color:#555}
.krv-cookie-bar__text a{color:#315fe8;text-decoration:underline;text-underline-offset:2px}
.krv-cookie-bar__actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.krv-cookie-btn{appearance:none;border:0;border-radius:999px;padding:10px 16px;font:600 .88rem/1.2 Poppins,system-ui,sans-serif;cursor:pointer;transition:background .15s,color .15s,border-color .15s}
.krv-cookie-btn--primary{background:#5181fe;color:#fff}
.krv-cookie-btn--primary:hover{background:#4169d4}
.krv-cookie-btn--ghost{background:transparent;color:#315fe8;border:1px solid rgba(81,129,254,.35)}
.krv-cookie-btn--ghost:hover{background:rgba(81,129,254,.08)}
.krv-cookie-btn--link{background:transparent;color:#666;padding:10px 8px;text-decoration:underline;text-underline-offset:2px;font-weight:600}
.krv-cookie-modal[hidden]{display:none!important}
.krv-cookie-modal{position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(15,25,45,.45)}
.krv-cookie-modal__panel{width:min(440px,100%);background:#fff;border-radius:16px;box-shadow:0 16px 48px rgba(0,0,0,.18);padding:20px 18px 16px;color:#333}
.krv-cookie-modal__title{margin:0 0 8px;font-size:1.15rem;font-weight:700}
.krv-cookie-modal__lead{margin:0 0 14px;font-size:.9rem;line-height:1.45;color:#666}
.krv-cookie-modal__lead a{color:#315fe8}
.krv-cookie-modal__row{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:12px 0;border-top:1px solid rgba(15,35,80,.08)}
.krv-cookie-modal__row:last-of-type{border-bottom:1px solid rgba(15,35,80,.08);margin-bottom:14px}
.krv-cookie-modal__label{font-size:.92rem;font-weight:650;margin:0 0 4px}
.krv-cookie-modal__hint{margin:0;font-size:.8rem;line-height:1.4;color:#777}
.krv-cookie-modal__actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end}
.krv-cookie-switch{position:relative;width:44px;height:26px;flex-shrink:0}
.krv-cookie-switch input{opacity:0;width:0;height:0}
.krv-cookie-switch span{position:absolute;inset:0;border-radius:999px;background:#c9d0e0;cursor:pointer;transition:background .15s}
.krv-cookie-switch span:before{content:"";position:absolute;width:20px;height:20px;left:3px;top:3px;border-radius:50%;background:#fff;transition:transform .15s;box-shadow:0 1px 3px rgba(0,0,0,.2)}
.krv-cookie-switch input:checked+span{background:#5181fe}
.krv-cookie-switch input:checked+span:before{transform:translateX(18px)}
.krv-cookie-switch input:disabled+span{opacity:.7;cursor:not-allowed}
html[data-theme="dark"] .krv-cookie-bar{background:rgba(26,31,46,.97);border-top-color:rgba(255,255,255,.1);color:#e8ecf4}
html[data-theme="dark"] .krv-cookie-bar__text{color:#a8b0c0}
html[data-theme="dark"] .krv-cookie-btn--ghost{color:#9db7ff;border-color:rgba(120,160,255,.35)}
html[data-theme="dark"] .krv-cookie-modal__panel{background:#1a1f2e;color:#e8ecf4}
html[data-theme="dark"] .krv-cookie-modal__lead,html[data-theme="dark"] .krv-cookie-modal__hint{color:#a8b0c0}
html[data-theme="dark"] .krv-cookie-modal__row{border-color:rgba(255,255,255,.08)}
@media(max-width:560px){
  .krv-cookie-bar{padding:8px 10px}
  .krv-cookie-bar__inner{gap:8px}
  .krv-cookie-bar__text{flex:1 1 100%;font-size:.78rem;line-height:1.3}
  .krv-cookie-bar__actions{width:100%;gap:6px}
  .krv-cookie-btn{flex:1 1 auto;text-align:center;padding:8px 10px;font-size:.82rem}
  .krv-cookie-btn--link{flex:0 0 auto;padding:8px 6px}
}
/* Reserve space so fixed bar does not cover footer links */
html.krv-cookie-bar-open{scroll-padding-bottom:var(--krv-cookie-bar-space,96px)}
html.krv-cookie-bar-open body{padding-bottom:var(--krv-cookie-bar-space,96px)!important}
</style>

<div id="krv-cookie-bar" class="krv-cookie-bar" role="dialog" aria-live="polite" aria-label="Уведомление о cookie" hidden>
	<div class="krv-cookie-bar__inner">
		<p class="krv-cookie-bar__text">
			Cookie, аналитика и РСЯ включены. Можно отключить.
			<a href="<?php echo $policy; ?>">Политика</a>
		</p>
		<div class="krv-cookie-bar__actions">
			<button type="button" class="krv-cookie-btn krv-cookie-btn--ghost" data-krv-consent="necessary">Только нужные</button>
			<button type="button" class="krv-cookie-btn krv-cookie-btn--primary" data-krv-consent="all">Понятно</button>
			<button type="button" class="krv-cookie-btn krv-cookie-btn--link" data-krv-consent-open>Настройки</button>
		</div>
	</div>
</div>

<div id="krv-cookie-settings" class="krv-cookie-modal" role="dialog" aria-modal="true" aria-labelledby="krv-cookie-settings-title" hidden>
	<div class="krv-cookie-modal__panel">
		<h2 id="krv-cookie-settings-title" class="krv-cookie-modal__title">Настройка Cookies</h2>
		<p class="krv-cookie-modal__lead">
			Для сайта в РФ: по умолчанию всё включено. Можно оставить или отключить лишнее.
			Подробнее в <a href="<?php echo $policy; ?>">политике</a>.
		</p>
		<div class="krv-cookie-modal__row">
			<div>
				<p class="krv-cookie-modal__label">Необходимые</p>
				<p class="krv-cookie-modal__hint">Работа сайта, тема light/dark, сохранение выбора.</p>
			</div>
			<label class="krv-cookie-switch">
				<input type="checkbox" checked disabled>
				<span></span>
			</label>
		</div>
		<div class="krv-cookie-modal__row">
			<div>
				<p class="krv-cookie-modal__label">Аналитика</p>
				<p class="krv-cookie-modal__hint">Яндекс.Метрика и Top100: посещаемость, клики.</p>
			</div>
			<label class="krv-cookie-switch">
				<input type="checkbox" id="krv-cookie-analytics-toggle" checked>
				<span></span>
			</label>
		</div>
		<div class="krv-cookie-modal__row">
			<div>
				<p class="krv-cookie-modal__label">Рекомендации (РСЯ)</p>
				<p class="krv-cookie-modal__hint">Рекомендательный виджет Яндекса в блоге и на сервисах.</p>
			</div>
			<label class="krv-cookie-switch">
				<input type="checkbox" id="krv-cookie-ads-toggle" checked>
				<span></span>
			</label>
		</div>
		<div class="krv-cookie-modal__actions">
			<button type="button" class="krv-cookie-btn krv-cookie-btn--ghost" data-krv-consent-close>Закрыть</button>
			<button type="button" class="krv-cookie-btn krv-cookie-btn--primary" data-krv-consent-save>Сохранить</button>
		</div>
	</div>
</div>
<span id="gdpr_cookie_modal" hidden></span>
<span id="moove_gdpr_cookie_modal" hidden></span>

<script id="krv-cookie-consent-js">
(function () {
  var COOKIE = 'krv_consent';
  var YEAR = 365 * 24 * 60 * 60;
  var bar = document.getElementById('krv-cookie-bar');
  var modal = document.getElementById('krv-cookie-settings');
  var toggleA = document.getElementById('krv-cookie-analytics-toggle');
  var toggleD = document.getElementById('krv-cookie-ads-toggle');
  if (!bar || !modal || !toggleA || !toggleD) return;

  // RF opt-out defaults: everything ON until user opts out.
  var DEFAULT = { a: 1, d: 1 };

  function readCookie(name) {
    try {
      var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
      return m ? decodeURIComponent(m[1]) : '';
    } catch (e) { return ''; }
  }
  function writeCookie(name, value) {
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    var domain = '';
    try {
      if (/\.krivoshein\.site$/i.test(location.hostname) || location.hostname === 'krivoshein.site') {
        domain = '; Domain=.krivoshein.site';
      }
    } catch (e) {}
    document.cookie = name + '=' + encodeURIComponent(value) + '; Path=/' + domain + '; Max-Age=' + YEAR + '; SameSite=Lax' + secure;
    try { localStorage.setItem(name, value); } catch (e) {}
  }

  /** @returns {{a:number,d:number}|null} saved state or null if never set */
  function readSaved() {
    var raw = readCookie(COOKIE);
    if (!raw) {
      try { raw = localStorage.getItem(COOKIE) || ''; } catch (e) { raw = ''; }
    }
    if (!raw) {
      // migrate Moove
      try {
        var m = document.cookie.match(/(?:^|;\s*)moove_gdpr_popup=([^;]*)/);
        if (m) {
          var md = JSON.parse(decodeURIComponent(m[1]));
          if (md && (md.thirdparty === '1' || md.thirdparty === 1)) return { a: 1, d: 1 };
          if (md && (md.strict === '1' || md.strict === 1)) return { a: 0, d: 0 };
        }
      } catch (e) {}
      return null;
    }
    if (raw === 'all') return { a: 1, d: 1 };
    if (raw === 'necessary') return { a: 0, d: 0 };
    try {
      var o = JSON.parse(raw);
      if (o && typeof o === 'object') {
        return {
          a: o.a === 0 || o.a === '0' || o.a === false ? 0 : 1,
          d: o.d === 0 || o.d === '0' || o.d === false ? 0 : 1
        };
      }
    } catch (e) {}
    return null;
  }

  function effective() {
    var s = readSaved();
    return s || { a: DEFAULT.a, d: DEFAULT.d };
  }

  function publish(state) {
    window.krvConsent = {
      analytics: !!state.a,
      ads: !!state.d,
      necessary: true
    };
    try {
      window.dispatchEvent(new CustomEvent('krv-consent-change', { detail: window.krvConsent }));
    } catch (e) {}
  }

  var analyticsLoaded = false;
  function loadAnalytics() {
    if (analyticsLoaded) return;
    analyticsLoaded = true;
    var box = document.createElement('div');
    box.id = 'krv-cookie-analytics';
    box.innerHTML = <?php echo wp_json_encode( krv_cookie_analytics_html() ); ?>;
    document.body.appendChild(box);
    box.querySelectorAll('script').forEach(function (old) {
      var s = document.createElement('script');
      if (old.src) { s.src = old.src; s.async = true; }
      else { s.text = old.textContent || ''; }
      old.parentNode.replaceChild(s, old);
    });
  }

  var adsLoaderStarted = false;
  function loadAdsContext() {
    if (adsLoaderStarted) return;
    adsLoaderStarted = true;
    window.yaContextCb = window.yaContextCb || [];
    if (!document.querySelector('script[src*="yandex.ru/ads/system/context.js"]')) {
      var s = document.createElement('script');
      s.async = true;
      s.src = 'https://yandex.ru/ads/system/context.js';
      document.head.appendChild(s);
    }
    try {
      window.dispatchEvent(new CustomEvent('krv-ads-ready'));
    } catch (e) {}
  }

  function hideRsyaSlots() {
    document.querySelectorAll('.krv-rsya-reco, .krv-service-page__rsya, [id^="yandex_rtb_"]').forEach(function (el) {
      el.style.display = 'none';
    });
  }

  function applyState(state, persist, opts) {
    opts = opts || {};
    var prev = readSaved();
    var prevEff = prev || { a: DEFAULT.a, d: DEFAULT.d };

    if (persist) {
      writeCookie(COOKIE, JSON.stringify({ a: state.a ? 1 : 0, d: state.d ? 1 : 0 }));
    }
    toggleA.checked = !!state.a;
    toggleD.checked = !!state.d;
    publish(state);

    if (state.a) loadAnalytics();
    if (state.d) loadAdsContext();
    else hideRsyaSlots();

    hideBar();
    closeModal(true);

    // Turning something OFF after it was ON → reload for clean state.
    var turnedOff =
      (prevEff.a && !state.a) ||
      (prevEff.d && !state.d) ||
      (analyticsLoaded && !state.a);
    if (opts.reload !== false && persist && turnedOff) {
      try { location.reload(); } catch (e) {}
    }
  }

  function syncBarSpace() {
    try {
      if (!bar.hidden && bar.classList.contains('is-open')) {
        var h = Math.ceil(bar.getBoundingClientRect().height || bar.offsetHeight || 96);
        document.documentElement.classList.add('krv-cookie-bar-open');
        document.documentElement.style.setProperty('--krv-cookie-bar-space', (h + 8) + 'px');
      } else {
        document.documentElement.classList.remove('krv-cookie-bar-open');
        document.documentElement.style.removeProperty('--krv-cookie-bar-space');
      }
    } catch (e) {}
  }
  function showBar() {
    bar.hidden = false;
    bar.classList.add('is-open');
    syncBarSpace();
    try {
      if (window.ResizeObserver) {
        if (!bar._krvRo) {
          bar._krvRo = new ResizeObserver(function () { syncBarSpace(); });
          bar._krvRo.observe(bar);
        }
      } else {
        window.addEventListener('resize', syncBarSpace, { passive: true });
      }
    } catch (e) {}
  }
  function hideBar() {
    bar.hidden = true;
    bar.classList.remove('is-open');
    syncBarSpace();
  }
  function openModal() {
    var s = effective();
    toggleA.checked = !!s.a;
    toggleD.checked = !!s.d;
    modal.hidden = false;
    try { history.replaceState(null, '', '#krv-cookie-settings'); } catch (e) {}
  }
  function closeModal(clearHash) {
    modal.hidden = true;
    if (clearHash && /^(#krv-cookie-settings|#gdpr_cookie_modal|#moove_gdpr_cookie_modal)$/.test(location.hash)) {
      try { history.replaceState(null, '', location.pathname + location.search); } catch (e) {}
    }
  }

  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-krv-consent],[data-krv-consent-open],[data-krv-consent-close],[data-krv-consent-save],a[href="#gdpr_cookie_modal"],a[href="#moove_gdpr_cookie_modal"],a[href="#krv-cookie-settings"]');
    if (!t) return;
    if (t.matches('[data-krv-consent]')) {
      e.preventDefault();
      var v = t.getAttribute('data-krv-consent');
      if (v === 'all') applyState({ a: 1, d: 1 }, true);
      else if (v === 'necessary') applyState({ a: 0, d: 0 }, true);
      return;
    }
    if (t.matches('[data-krv-consent-open]') || t.matches('a[href="#gdpr_cookie_modal"],a[href="#moove_gdpr_cookie_modal"],a[href="#krv-cookie-settings"]')) {
      e.preventDefault();
      openModal();
      return;
    }
    if (t.matches('[data-krv-consent-close]')) {
      e.preventDefault();
      closeModal(true);
      return;
    }
    if (t.matches('[data-krv-consent-save]')) {
      e.preventDefault();
      applyState({ a: toggleA.checked ? 1 : 0, d: toggleD.checked ? 1 : 0 }, true);
    }
  });

  modal.addEventListener('click', function (e) {
    if (e.target === modal) closeModal(true);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeModal(true);
  });

  function onHash() {
    var h = location.hash;
    if (h === '#krv-cookie-settings' || h === '#gdpr_cookie_modal' || h === '#moove_gdpr_cookie_modal') {
      openModal();
    }
  }
  window.addEventListener('hashchange', onHash);

  // init — RF default: analytics + RSYA ON
  var saved = readSaved();
  var state = saved || { a: DEFAULT.a, d: DEFAULT.d };
  toggleA.checked = !!state.a;
  toggleD.checked = !!state.d;
  publish(state);
  if (state.a) loadAnalytics();
  if (state.d) loadAdsContext();
  else hideRsyaSlots();

  if (saved) {
    hideBar();
  } else {
    showBar(); // first visit notice; tracking already running
  }
  onHash();
})();
</script>
	<?php
}
add_action( 'wp_footer', 'krv_cookie_consent_render', 5 );

/**
 * Never load Moove assets if plugin still present.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_dequeue_script( 'moove_gdpr_frontend' );
		wp_deregister_script( 'moove_gdpr_frontend' );
		wp_dequeue_style( 'moove_gdpr_frontend' );
		wp_deregister_style( 'moove_gdpr_frontend' );
	},
	100
);
