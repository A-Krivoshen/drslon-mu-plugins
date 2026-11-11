<?php
/**
 * Plugin Name: KRV WP Telegram Action Scheduler permission
 * Description: Action Scheduler does not set DOING_CRON, so P2TG delayed_post fails edit_post check (validity 779). Allow send during AS execution.
 * Author: krivoshein.site
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'wptelegram_p2tg_current_user_has_permission',
	static function ( $allowed, $post = null ) {
		if ( $allowed ) {
			return true;
		}
		if (
			did_action( 'action_scheduler_begin_execute' )
			|| doing_action( 'action_scheduler_run_queue' )
			|| did_action( 'action_scheduler_execute_action' )
		) {
			return true;
		}
		return $allowed;
	},
	10,
	2
);
