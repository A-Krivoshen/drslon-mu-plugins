<?php
/**
 * Plugin Name: KRV Yandex SmartCaptcha
 * Description: Official Yandex SmartCaptcha on wp-login. Replaces Google reCAPTCHA scripts on the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function krv_ysc_client_key(): string {
	if ( defined( 'KRV_YSC_CLIENT' ) && KRV_YSC_CLIENT !== '' ) {
		return (string) KRV_YSC_CLIENT;
	}
	return (string) get_option( 'krv_ysc_client', '' );
}

function krv_ysc_server_key(): string {
	if ( defined( 'KRV_YSC_SERVER' ) && KRV_YSC_SERVER !== '' ) {
		return (string) KRV_YSC_SERVER;
	}
	return (string) get_option( 'krv_ysc_server', '' );
}

function krv_ysc_user_ip(): string {
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) as $key ) {
		if ( empty( $_SERVER[ $key ] ) ) {
			continue;
		}
		$raw = sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
		$ip  = trim( explode( ',', $raw )[0] );
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
	}
	return '';
}

function krv_ysc_request_token(): string {
	$best = '';
	foreach ( array( 'smart-token', 'g-recaptcha-response' ) as $key ) {
		if ( ! isset( $_POST[ $key ] ) ) {
			continue;
		}
		$vals = is_array( $_POST[ $key ] ) ? $_POST[ $key ] : array( $_POST[ $key ] );
		foreach ( $vals as $item ) {
			$token = preg_replace( '/[\x00-\x1F\x7F]/', '', trim( (string) wp_unslash( $item ) ) );
			if ( is_string( $token ) && strlen( $token ) > strlen( $best ) ) {
				$best = $token;
			}
		}
	}
	return $best;
}

/**
 * Yandex tokens are single-use. Cache the result for this request.
 * Non-200 / transport errors fail open (official recommendation).
 */
function krv_ysc_validate( string $token ): bool {
	static $memo = array();

	$token  = trim( $token );
	$secret = krv_ysc_server_key();
	if ( $token === '' || $secret === '' ) {
		return false;
	}
	if ( array_key_exists( $token, $memo ) ) {
		return $memo[ $token ];
	}

	$body = array(
		'secret' => $secret,
		'token'  => $token,
		'ip'     => krv_ysc_user_ip(),
	);

	$response = wp_remote_post(
		'https://smartcaptcha.cloud.yandex.ru/validate',
		array(
			'timeout' => 8,
			'headers' => array(
				'Content-Type' => 'application/x-www-form-urlencoded',
			),
			'body'    => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		$memo[ $token ] = true;
		return true;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code !== 200 ) {
		$memo[ $token ] = true;
		return true;
	}

	$data = json_decode( (string) wp_remote_retrieve_body( $response ) );
	$ok   = is_object( $data ) && isset( $data->status ) && $data->status === 'ok';
	$memo[ $token ] = $ok;

	if ( ! $ok ) {
		@file_put_contents(
			'/tmp/krv-ysc-login.log',
			gmdate( 'c' ) . ' fail token_len=' . strlen( $token )
			. ' msg=' . ( is_object( $data ) && isset( $data->message ) ? (string) $data->message : '' )
			. "\n",
			FILE_APPEND
		);
	}

	return $ok;
}

function krv_ysc_is_login_post(): bool {
	if ( ( defined( 'WP_CLI' ) && WP_CLI )
		|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
		|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		|| ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
		|| ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
		return false;
	}
	if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
		return false;
	}
	if ( ! isset( $_POST['log'], $_POST['pwd'], $_POST['wp-submit'] ) ) {
		return false;
	}
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : 'login';
	return $action === '' || $action === 'login';
}

function krv_ysc_login_denied( $user ) {
	$GLOBALS['krv_ysc_login_blocked'] = true;
	return new WP_Error(
		'krv_ysc',
		'<strong>Ошибка:</strong> подтвердите, что вы не робот.'
	);
}

function krv_ysc_is_google_recaptcha_src( string $src ): bool {
	return (bool) preg_match( '#google\.com/recaptcha|gstatic\.com/recaptcha|recaptcha/api\.js#i', $src );
}

add_filter(
	'script_loader_src',
	static function ( $src, $handle ) {
		if ( ! is_string( $src ) || $src === '' || ! krv_ysc_is_google_recaptcha_src( $src ) ) {
			return $src;
		}
		if ( $handle === 'wdc-google-recaptcha' ) {
			return 'https://smartcaptcha.cloud.yandex.ru/captcha.js?render=onload&onload=wdcRecaptchaCallback';
		}
		return 'https://smartcaptcha.cloud.yandex.ru/captcha.js';
	},
	5,
	2
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		$shim = <<<'JS'
window.wdcRecaptchaCallback = window.wdcRecaptchaCallback || function () {};
(function () {
	function whenReady(fn) {
		if (window.smartCaptcha) { fn(); return; }
		var n = 0;
		var t = setInterval(function () {
			n += 1;
			if (window.smartCaptcha) { clearInterval(t); fn(); }
			if (n > 200) { clearInterval(t); }
		}, 50);
	}
	window.grecaptcha = {
		ready: function (cb) { whenReady(cb); },
		render: function (el, opts) {
			opts = opts || {};
			if (typeof el === "string") { el = document.getElementById(el); }
			if (!el || !window.smartCaptcha) { return 0; }
			return window.smartCaptcha.render(el, {
				sitekey: opts.sitekey,
				hl: "ru",
				invisible: opts.size === "invisible",
				hideShield: false,
				callback: function (token) {
					var ta = el.querySelector("textarea.g-recaptcha-response");
					if (!ta) {
						ta = document.createElement("textarea");
						ta.className = "g-recaptcha-response";
						ta.name = "g-recaptcha-response";
						ta.style.display = "none";
						el.appendChild(ta);
					}
					ta.value = token;
					var cb = opts.callback;
					if (typeof cb === "function") { cb(token); }
					else if (typeof cb === "string" && typeof window[cb] === "function") { window[cb](token); }
				}
			});
		},
		execute: function (id) { if (window.smartCaptcha) { window.smartCaptcha.execute(id); } },
		reset: function (id) { if (window.smartCaptcha) { window.smartCaptcha.reset(id); } },
		getResponse: function (id) { return window.smartCaptcha ? (window.smartCaptcha.getResponse(id) || "") : ""; }
	};
})();
JS;
		wp_register_script( 'krv-ysc-shim', false, array(), '2.0.0', false );
		wp_enqueue_script( 'krv-ysc-shim' );
		wp_add_inline_script( 'krv-ysc-shim', $shim, 'after' );
	},
	1
);

add_action(
	'login_enqueue_scripts',
	static function () {
		if ( krv_ysc_client_key() === '' ) {
			return;
		}

		wp_enqueue_script(
			'krv-ysc-api',
			'https://smartcaptcha.cloud.yandex.ru/captcha.js',
			array(),
			null,
			true
		);
		wp_script_add_data( 'krv-ysc-api', 'strategy', 'defer' );

		wp_add_inline_script(
			'krv-ysc-api',
			<<<'JS'
document.addEventListener("submit", function (e) {
	var form = e.target;
	if (!form || form.id !== "loginform") { return; }
	var nodes = form.querySelectorAll('input[name="smart-token"]');
	var token = "";
	var keep = null;
	for (var i = 0; i < nodes.length; i++) {
		if (nodes[i].value && nodes[i].value.length >= token.length) {
			token = nodes[i].value;
			keep = nodes[i];
		}
	}
	if (window.smartCaptcha && !token) {
		try { token = window.smartCaptcha.getResponse() || ""; } catch (err) {}
	}
	if (!keep) {
		keep = document.createElement("input");
		keep.type = "hidden";
		keep.name = "smart-token";
		form.appendChild(keep);
	}
	keep.value = token;
	for (var j = 0; j < nodes.length; j++) {
		if (nodes[j] !== keep) { nodes[j].parentNode && nodes[j].parentNode.removeChild(nodes[j]); }
	}
	if (!token) {
		e.preventDefault();
		var msg = document.getElementById("krv-ysc-login-error");
		if (msg) { msg.hidden = false; }
	}
}, true);
JS
			,
			'after'
		);

		wp_add_inline_style(
			'login',
			'body.login #login{width:380px!important}'
			. '#krv-ysc-login-wrap{margin:12px 0 16px;width:100%}'
			. '#krv-ysc-login.smart-captcha{width:100%;min-height:100px}'
			. '#krv-ysc-login-error{color:#d63638;margin:8px 0 0}'
		);
	}
);

add_action(
	'login_form',
	static function () {
		$key = krv_ysc_client_key();
		if ( $key === '' ) {
			return;
		}
		echo '<div id="krv-ysc-login-wrap">';
		echo '<div id="krv-ysc-login" class="smart-captcha" data-sitekey="' . esc_attr( $key ) . '"></div>';
		echo '<p id="krv-ysc-login-error" hidden>' . esc_html( 'Подтвердите, что вы не робот.' ) . '</p>';
		echo '</div>';
	}
);

add_filter(
	'authenticate',
	static function ( $user ) {
		if ( ! krv_ysc_is_login_post() ) {
			return $user;
		}
		if ( ! krv_ysc_validate( krv_ysc_request_token() ) ) {
			return krv_ysc_login_denied( $user );
		}
		return $user;
	},
	6,
	1
);

add_filter(
	'authenticate',
	static function ( $user ) {
		if ( ! krv_ysc_is_login_post() ) {
			return $user;
		}
		if ( ! krv_ysc_validate( krv_ysc_request_token() ) ) {
			return krv_ysc_login_denied( $user );
		}
		return $user;
	},
	999,
	1
);

add_filter(
	'shake_error_codes',
	static function ( $codes ) {
		$codes[] = 'krv_ysc';
		return $codes;
	}
);

add_filter(
	'login_errors',
	static function ( $message ) {
		if ( ! empty( $GLOBALS['krv_ysc_login_blocked'] ) ) {
			return '<strong>Ошибка:</strong> подтвердите, что вы не робот.';
		}
		return $message;
	},
	100
);

add_action(
	'wp_ajax_wdc_recaptcha',
	static function () {
		$token = isset( $_REQUEST['response'] ) ? (string) wp_unslash( $_REQUEST['response'] ) : '';
		if ( $token === '' ) {
			$token = krv_ysc_request_token();
		}
		$ok = krv_ysc_validate( $token );
		echo wp_json_encode(
			array(
				'success'     => $ok,
				'error-codes' => $ok ? array() : array( 'invalid-input-response' ),
			)
		);
		wp_die();
	},
	1
);
add_action(
	'wp_ajax_nopriv_wdc_recaptcha',
	static function () {
		do_action( 'wp_ajax_wdc_recaptcha' );
	},
	1
);

add_filter(
	'option_wdc_redux_options',
	static function ( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$client = krv_ysc_client_key();
		if ( $client !== '' ) {
			$value['recaptcha_sitekey'] = $client;
		}
		$value['recaptcha_secretkey'] = '';
		return $value;
	}
);

add_filter(
	'do_shortcode_tag',
	static function ( $output, $tag ) {
		if ( $tag !== 'wpdomainchecker' || ! is_string( $output ) ) {
			return $output;
		}
		$output = preg_replace( '#<noscript>.*?</noscript>#si', '', $output );
		return is_string( $output ) ? $output : '';
	},
	10,
	2
);

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		if ( ! is_string( $url ) || stripos( $url, 'google.com/recaptcha/api/siteverify' ) === false ) {
			return $preempt;
		}
		$token = '';
		if ( is_array( $args ) && ! empty( $args['body'] ) ) {
			if ( is_array( $args['body'] ) && ! empty( $args['body']['response'] ) ) {
				$token = (string) $args['body']['response'];
			} elseif ( is_string( $args['body'] ) ) {
				parse_str( $args['body'], $body );
				$token = isset( $body['response'] ) ? (string) $body['response'] : '';
			}
		}
		if ( $token === '' ) {
			$query = wp_parse_url( $url, PHP_URL_QUERY );
			parse_str( (string) $query, $qs );
			$token = isset( $qs['response'] ) ? (string) $qs['response'] : '';
		}
		$ok = krv_ysc_validate( $token );
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'success'     => $ok,
					'error-codes' => $ok ? array() : array( 'invalid-input-response' ),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'quizle' ) && ! class_exists( 'Quizle\\Admin\\Settings' ) ) {
			return;
		}
		$opt = get_option( 'quizle_settings' );
		if ( is_array( $opt ) && ! empty( $opt['grecaptcha.enabled'] ) ) {
			$opt['grecaptcha.enabled'] = 0;
			update_option( 'quizle_settings', $opt );
		}
	},
	20
);
