<?php
/**
 * Email alerts: new errors, a large error log, new updates and a regular
 * summary. Also switches WordPress's own update emails on or off.
 *
 * Everything here is off until an administrator turns it on, and runs on
 * WordPress's scheduler (WP-Cron).
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Alerts {

	const STATE  = 'advdw_alert_state';
	const ERRORS = 'advdw_check_errors';
	const DAILY  = 'advdw_daily';

	/** WordPress's own update emails: setting choice => filter. */
	const WP_EMAILS = array(
		'core'   => 'auto_core_update_send_email',
		'plugin' => 'auto_plugin_update_send_email',
		'theme'  => 'auto_theme_update_send_email',
		'notify' => 'send_core_update_notification_email',
	);

	public static function init() {
		add_action( self::ERRORS, array( __CLASS__, 'check_errors' ) );
		add_action( self::DAILY, array( __CLASS__, 'daily' ) );
		add_action( 'advdw_settings_sanitized', array( __CLASS__, 'reschedule' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );

		foreach ( (array) ADVDW_Settings::get( 'wp_emails_off' ) as $choice ) {
			if ( isset( self::WP_EMAILS[ $choice ] ) ) {
				add_filter( self::WP_EMAILS[ $choice ], '__return_false', 100 );
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Schedules
	 * ------------------------------------------------------------------ */

	/**
	 * @param array|null $settings Settings about to be saved (null: the saved ones).
	 */
	public static function reschedule( $settings = null ) {
		$get = function ( $key ) use ( $settings ) {
			return is_array( $settings ) && array_key_exists( $key, $settings ) ? $settings[ $key ] : ADVDW_Settings::get( $key );
		};

		$frequency = (string) $get( 'error_alert_frequency' );
		$event     = wp_get_scheduled_event( self::ERRORS );
		if ( $get( 'error_alerts' ) ) {
			if ( $event && $event->schedule !== $frequency ) {
				wp_clear_scheduled_hook( self::ERRORS );
				$event = false;
			}
			if ( ! $event ) {
				// Start counting from now, so the first email isn't the whole log's history.
				self::mark_logs_read();
				wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, $frequency, self::ERRORS );
			}
		} elseif ( $event ) {
			wp_clear_scheduled_hook( self::ERRORS );
		}

		// One daily task covers everything else (most of it cheap and quick).
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			$start = new DateTime( 'tomorrow 06:00', wp_timezone() );
			wp_schedule_event( $start->getTimestamp(), 'daily', self::DAILY );
		}
	}

	public static function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::DAILY ) || ( ADVDW_Settings::enabled( 'error_alerts' ) && ! wp_next_scheduled( self::ERRORS ) ) ) {
			self::reschedule();
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::ERRORS );
		wp_clear_scheduled_hook( self::DAILY );
	}

	/* ------------------------------------------------------------------
	 * State
	 * ------------------------------------------------------------------ */

	private static function state() {
		return wp_parse_args(
			(array) get_option( self::STATE, array() ),
			array(
				'logs'         => array(),
				'size_alerted' => false,
				'updates_seen' => null,
				'summary_sent' => '',
			)
		);
	}

	private static function save_state( $state ) {
		update_option( self::STATE, $state, false );
	}

	/** Remember where every log ends now. Alerts only report what's written after this. */
	public static function mark_logs_read() {
		$state = self::state();
		foreach ( ADVDW_Error_Log::sources() as $path ) {
			clearstatcache( true, $path );
			$state['logs'][ md5( $path ) ] = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		self::save_state( $state );
	}

	/* ------------------------------------------------------------------
	 * New errors
	 * ------------------------------------------------------------------ */

	/**
	 * Entries written since the last check, for the chosen levels, grouped
	 * by message. Never reads more than 1 MB per log per check.
	 *
	 * @param bool $advance Move the read position on (false when previewing).
	 * @return array message key => { level, message, count, last, log }
	 */
	public static function new_errors( $advance = true ) {
		$state  = self::state();
		$levels = (array) ADVDW_Settings::get( 'error_alert_levels' );
		$groups = array();

		foreach ( ADVDW_Error_Log::sources() as $source => $path ) {
			$key = md5( $path );
			clearstatcache( true, $path );
			$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$from = isset( $state['logs'][ $key ] ) ? (int) $state['logs'][ $key ] : $size;
			if ( $size < $from ) {
				$from = 0; // Rotated or emptied: everything in it is new.
			}
			if ( $size > $from ) {
				$raw = ADVDW_Error_Log::read_range( $path, $from, min( $size - $from, MB_IN_BYTES ) );
				foreach ( ADVDW_Error_Log::parse( $raw ) as $entry ) {
					if ( ! in_array( $entry['level'], $levels, true ) ) {
						continue;
					}
					$id = md5( $entry['message'] );
					if ( ! isset( $groups[ $id ] ) ) {
						$groups[ $id ] = array(
							'level'   => $entry['level'],
							'message' => $entry['message'],
							'count'   => 0,
							'last'    => 0,
							'log'     => $source,
						);
					}
					++$groups[ $id ]['count'];
					$groups[ $id ]['last'] = max( $groups[ $id ]['last'], (int) $entry['time'] );
				}
			}
			$state['logs'][ $key ] = $size;
		}

		if ( $advance ) {
			self::save_state( $state );
		}
		return $groups;
	}

	public static function check_errors() {
		if ( ! ADVDW_Settings::enabled( 'error_alerts' ) ) {
			return;
		}
		$groups = self::new_errors();
		if ( ! $groups ) {
			return;
		}
		$levels = ADVDW_Error_Log::levels();
		$total  = array_sum( wp_list_pluck( $groups, 'count' ) );
		uasort(
			$groups,
			function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);
		$rows = '';
		foreach ( array_slice( $groups, 0, 15 ) as $group ) {
			$rows .= '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee;white-space:nowrap;vertical-align:top"><strong>' . esc_html( $levels[ $group['level'] ] ) . '</strong><br><span style="color:#646970">×' . esc_html( number_format_i18n( $group['count'] ) ) . '</span></td>'
				. '<td style="padding:6px 10px;border-bottom:1px solid #eee;font-family:monospace;font-size:12px;word-break:break-word">' . esc_html( self::short( $group['message'] ) ) . '</td></tr>';
		}
		$more = count( $groups ) > 15
			/* translators: %s: count */
			? '<p style="color:#646970">' . esc_html( sprintf( __( 'And %s more different messages.', 'telltale-dashboard-widgets' ), number_format_i18n( count( $groups ) - 15 ) ) ) . '</p>'
			: '';

		self::send(
			/* translators: 1: number of entries, 2: site name */
			sprintf( _n( '%1$s new error on %2$s', '%1$s new errors on %2$s', $total, 'telltale-dashboard-widgets' ), number_format_i18n( $total ), self::site_name() ),
			'<p>' . esc_html__( 'These entries were added to the error log since the last check:', 'telltale-dashboard-widgets' ) . '</p>'
				. '<table style="border-collapse:collapse;width:100%">' . $rows . '</table>' . $more
				. self::button( ADVDW_Error_Log::page_url(), __( 'Open the error log', 'telltale-dashboard-widgets' ) )
		);
	}

	/* ------------------------------------------------------------------
	 * Daily: log size, new updates, summary
	 * ------------------------------------------------------------------ */

	public static function daily() {
		if ( ADVDW_Settings::enabled( 'log_size_alert' ) ) {
			self::check_log_size();
		}
		if ( ADVDW_Settings::enabled( 'update_email_new' ) ) {
			self::check_new_updates();
		}
		if ( 'off' !== ADVDW_Settings::get( 'update_email_summary' ) ) {
			self::maybe_send_summary();
		}
		/** Other daily jobs (abandoned plugins, activity log pruning…). */
		do_action( 'advdw_daily_tasks' );
	}

	public static function check_log_size() {
		$state = self::state();
		$limit = max( 1, (int) ADVDW_Settings::get( 'log_size_limit' ) ) * MB_IN_BYTES;
		$big   = array();
		foreach ( ADVDW_Error_Log::sources() as $path ) {
			$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $size > $limit ) {
				$big[ $path ] = $size;
			}
		}
		if ( $big && ! $state['size_alerted'] ) {
			$list = '';
			foreach ( $big as $path => $size ) {
				$list .= '<li><code>' . esc_html( $path ) . '</code> — ' . esc_html( size_format( $size, 1 ) ) . '</li>';
			}
			self::send(
				/* translators: %s: site name */
				sprintf( __( 'The error log on %s is getting large', 'telltale-dashboard-widgets' ), self::site_name() ),
				/* translators: %s: size limit */
				'<p>' . esc_html( sprintf( __( 'The error log is over the %s limit you set:', 'telltale-dashboard-widgets' ), size_format( $limit ) ) ) . '</p><ul>' . $list . '</ul>'
					. '<p>' . esc_html__( 'A large log usually means something is logging the same error again and again. Fix the cause, then ask your host to empty or rotate the log. Telltale never changes the log file itself.', 'telltale-dashboard-widgets' ) . '</p>'
					. self::button( ADVDW_Error_Log::page_url(), __( 'Open the error log', 'telltale-dashboard-widgets' ) )
			);
			$state['size_alerted'] = true;
			self::save_state( $state );
		} elseif ( ! $big && $state['size_alerted'] ) {
			$state['size_alerted'] = false; // Ready to alert again next time.
			self::save_state( $state );
		}
	}

	/** @return array key => label, for every update waiting (WordPress, plugins, themes). */
	private static function waiting_updates() {
		ADVDW_Data::load_admin_includes();
		$list = array();
		foreach ( ADVDW_Data::pending_updates() as $update ) {
			$list[ $update['type'] . ':' . $update['id'] . ':' . $update['to'] ] = sprintf( '%s %s → %s', $update['name'], $update['from'], $update['to'] );
		}
		$core = ADVDW_Data::core();
		if ( $core['update'] ) {
			$list[ 'core:' . $core['update']['version'] ] = sprintf( 'WordPress %s → %s', $core['version'], $core['update']['version'] );
		}
		return $list;
	}

	public static function check_new_updates() {
		$state   = self::state();
		$waiting = self::waiting_updates();
		$seen    = is_array( $state['updates_seen'] ) ? $state['updates_seen'] : null;
		$new     = null === $seen ? array() : array_diff_key( $waiting, array_flip( $seen ) );

		$state['updates_seen'] = array_keys( $waiting );
		self::save_state( $state );

		// The first run only notes what's already waiting.
		if ( ! $new ) {
			return;
		}
		$items = '';
		foreach ( $new as $label ) {
			$items .= '<li>' . esc_html( $label ) . '</li>';
		}
		self::send(
			/* translators: 1: count, 2: site name */
			sprintf( _n( '%1$s new update for %2$s', '%1$s new updates for %2$s', count( $new ), 'telltale-dashboard-widgets' ), number_format_i18n( count( $new ) ), self::site_name() ),
			'<ul>' . $items . '</ul>' . self::button( admin_url(), __( 'Review updates on the dashboard', 'telltale-dashboard-widgets' ) )
		);
	}

	public static function maybe_send_summary( $force = false ) {
		$state = self::state();
		$now   = new DateTime( 'now', wp_timezone() );
		$mode  = ADVDW_Settings::get( 'update_email_summary' );
		$due   = ( 'weekly' === $mode && '1' === $now->format( 'N' ) ) || ( 'monthly' === $mode && '1' === $now->format( 'j' ) );
		if ( ! $force && ( ! $due || $state['summary_sent'] === $now->format( 'Y-m-d' ) ) ) {
			return;
		}
		$since = 'monthly' === $mode ? strtotime( '-1 month' ) : strtotime( '-7 days' );
		self::send( self::summary_subject( $mode ), self::summary_html( $since ) );
		$state['summary_sent'] = $now->format( 'Y-m-d' );
		self::save_state( $state );
	}

	private static function summary_subject( $mode ) {
		return 'monthly' === $mode
			/* translators: %s: site name */
			? sprintf( __( 'Monthly summary for %s', 'telltale-dashboard-widgets' ), self::site_name() )
			/* translators: %s: site name */
			: sprintf( __( 'Weekly summary for %s', 'telltale-dashboard-widgets' ), self::site_name() );
	}

	/**
	 * @param int $since Start of the period (timestamp).
	 * @return string
	 */
	public static function summary_html( $since ) {
		$html = '';

		// Updates waiting.
		$waiting = self::waiting_updates();
		$html   .= '<h3 style="margin:20px 0 6px">' . esc_html__( 'Updates waiting', 'telltale-dashboard-widgets' ) . '</h3>';
		if ( $waiting ) {
			$html .= '<ul>';
			foreach ( $waiting as $label ) {
				$html .= '<li>' . esc_html( $label ) . '</li>';
			}
			$html .= '</ul>';
		} else {
			$html .= '<p>' . esc_html__( 'Everything is up to date.', 'telltale-dashboard-widgets' ) . '</p>';
		}

		// Updates installed.
		$done  = array_filter(
			ADVDW_Updates::history(),
			function ( $row ) use ( $since ) {
				return $row['time'] >= $since;
			}
		);
		$html .= '<h3 style="margin:20px 0 6px">' . esc_html__( 'Updates installed', 'telltale-dashboard-widgets' ) . '</h3>';
		if ( $done ) {
			$html .= '<ul>';
			foreach ( array_slice( $done, 0, 30 ) as $row ) {
				$html .= '<li>' . esc_html( ADVDW_Updates::history_label( $row ) ) . ' <span style="color:#646970">' . esc_html( wp_date( get_option( 'date_format' ), $row['time'] ) ) . '</span></li>';
			}
			$html .= '</ul>';
		} else {
			$html .= '<p>' . esc_html__( 'None in this period.', 'telltale-dashboard-widgets' ) . '</p>';
		}

		// Errors.
		$counts = array();
		foreach ( ADVDW_Error_Log::sources() as $path ) {
			foreach ( ADVDW_Error_Log::parse( ADVDW_Error_Log::tail( MB_IN_BYTES, $path, false ) ) as $entry ) {
				if ( $entry['time'] >= $since ) {
					$counts[ $entry['level'] ] = ( isset( $counts[ $entry['level'] ] ) ? $counts[ $entry['level'] ] : 0 ) + 1;
				}
			}
		}
		$levels = ADVDW_Error_Log::levels();
		$html  .= '<h3 style="margin:20px 0 6px">' . esc_html__( 'Error log', 'telltale-dashboard-widgets' ) . '</h3>';
		if ( $counts ) {
			$parts = array();
			foreach ( $counts as $level => $count ) {
				$parts[] = $levels[ $level ] . ': ' . number_format_i18n( $count );
			}
			$html .= '<p>' . esc_html( implode( ' · ', $parts ) ) . '</p>';
		} else {
			$html .= '<p>' . esc_html__( 'No new entries.', 'telltale-dashboard-widgets' ) . '</p>';
		}

		// Checks.
		$flags = array();
		$sh    = ADVDW_Data::site_health();
		if ( $sh && ! empty( $sh['counts'] ) ) {
			if ( $sh['counts']['critical'] ) {
				/* translators: %s: count */
				$flags[] = sprintf( _n( 'Site Health: %s critical issue', 'Site Health: %s critical issues', $sh['counts']['critical'], 'telltale-dashboard-widgets' ), number_format_i18n( $sh['counts']['critical'] ) );
			}
			if ( $sh['counts']['recommended'] ) {
				/* translators: %s: count */
				$flags[] = sprintf( _n( 'Site Health: %s recommended improvement', 'Site Health: %s recommended improvements', $sh['counts']['recommended'], 'telltale-dashboard-widgets' ), number_format_i18n( $sh['counts']['recommended'] ) );
			}
		}
		foreach ( ADVDW_Security::checks() as $check ) {
			// Updates and abandoned plugins have their own lines in this email.
			if ( 'updates' !== $check['group'] && in_array( $check['status'], array( 'critical', 'recommended' ), true ) ) {
				/* translators: %s: check label */
				$flags[] = sprintf( __( 'Security: %s', 'telltale-dashboard-widgets' ), $check['label'] . ' — ' . $check['value'] );
			}
		}
		foreach ( ADVDW_Updates::abandoned() as $plugin ) {
			/* translators: 1: plugin name, 2: reason */
			$flags[] = sprintf( __( 'Plugin: %1$s — %2$s', 'telltale-dashboard-widgets' ), $plugin['name'], $plugin['reason'] );
		}
		$html .= '<h3 style="margin:20px 0 6px">' . esc_html__( 'Things to look at', 'telltale-dashboard-widgets' ) . '</h3>';
		if ( $flags ) {
			$html .= '<ul>';
			foreach ( $flags as $flag ) {
				$html .= '<li>' . esc_html( $flag ) . '</li>';
			}
			$html .= '</ul>';
		} else {
			$html .= '<p>' . esc_html__( 'Nothing flagged.', 'telltale-dashboard-widgets' ) . '</p>';
		}

		return $html . self::button( admin_url(), __( 'Open the dashboard', 'telltale-dashboard-widgets' ) );
	}

	/* ------------------------------------------------------------------
	 * Sending
	 * ------------------------------------------------------------------ */

	private static function site_name() {
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return $name ? $name : wp_parse_url( home_url(), PHP_URL_HOST );
	}

	private static function short( $message ) {
		$message = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $message ) );
		return mb_strlen( $message ) > 400 ? mb_substr( $message, 0, 400 ) . '…' : $message;
	}

	private static function button( $url, $text ) {
		return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:10px 18px;background:#2271b1;color:#fff;border-radius:4px;text-decoration:none">' . esc_html( $text ) . '</a></p>';
	}

	/**
	 * @param string $subject Subject.
	 * @param string $body    HTML body (already escaped).
	 * @return bool
	 */
	public static function send( $subject, $body ) {
		$footer = sprintf(
			/* translators: 1: site link, 2: settings link */
			__( 'Sent by Telltale Widgets on %1$s. Change or turn off these emails in %2$s.', 'telltale-dashboard-widgets' ),
			'<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</a>',
			'<a href="' . esc_url( ADVDW_Settings::url( 'alerts' ) ) . '">' . esc_html__( 'Settings → Telltale Widgets', 'telltale-dashboard-widgets' ) . '</a>'
		);
		$html = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;font-size:14px;line-height:1.5;color:#1d2327;max-width:640px">'
			. '<h2 style="margin:0 0 12px;font-size:18px">' . esc_html( $subject ) . '</h2>'
			. $body
			. '<p style="margin-top:28px;padding-top:12px;border-top:1px solid #dcdcde;color:#646970;font-size:12px">' . $footer . '</p></div>';

		return wp_mail( ADVDW_Settings::recipients(), $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/* ------------------------------------------------------------------
	 * WordPress's own emails, and whether the scheduler is reliable
	 * ------------------------------------------------------------------ */

	/**
	 * WordPress emails that something other than Telltale already turns off.
	 *
	 * @return array choice => name of what turns it off
	 */
	public static function wp_email_owners() {
		$taken = array();
		$mine  = (array) ADVDW_Settings::get( 'wp_emails_off' );
		foreach ( self::WP_EMAILS as $choice => $hook ) {
			$ours = in_array( $choice, $mine, true );
			if ( $ours ) {
				remove_filter( $hook, '__return_false', 100 );
			}
			try {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Reads WordPress core's own email filters to see whether another plugin turned them off.
				$send = apply_filters( $hook, true, 'success', (object) array( 'current' => '' ), null );
			} catch ( Throwable $e ) {
				$send = true;
			}
			if ( $ours ) {
				add_filter( $hook, '__return_false', 100 );
			}
			if ( ! $send ) {
				$owners           = array_keys( ADVDW_Mail::hook_owners( $hook ) );
				$taken[ $choice ] = $owners ? implode( ', ', $owners ) : __( 'another plugin or your theme', 'telltale-dashboard-widgets' );
				if ( ! $owners && is_plugin_active( 'admin-site-enhancements/admin-site-enhancements.php' ) ) {
					$taken[ $choice ] = 'Admin and Site Enhancements';
				}
			}
		}
		return $taken;
	}

	/**
	 * How reliable WordPress's scheduler is on this site.
	 *
	 * @return array{status:string,message:string}
	 */
	public static function cron_health() {
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			return array(
				'status'  => 'info',
				'message' => __( 'WordPress\'s scheduler is run by your server (DISABLE_WP_CRON is set). Make sure a server cron job calls wp-cron.php at least every 15 minutes, or alerts won\'t be sent.', 'telltale-dashboard-widgets' ),
			);
		}
		$late = 0;
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			if ( $timestamp < time() - HOUR_IN_SECONDS ) {
				$late += count( $hooks );
			}
		}
		if ( $late ) {
			return array(
				'status'  => 'recommended',
				/* translators: %d: number of tasks */
				'message' => sprintf( _n( '%d scheduled task is more than an hour late. WordPress only runs scheduled tasks when someone visits the site, so on a quiet site alerts can arrive late. A server cron job fixes this.', '%d scheduled tasks are more than an hour late. WordPress only runs scheduled tasks when someone visits the site, so on a quiet site alerts can arrive late. A server cron job fixes this.', $late, 'telltale-dashboard-widgets' ), $late ),
			);
		}
		return array(
			'status'  => 'good',
			'message' => __( 'Scheduled tasks are running on time.', 'telltale-dashboard-widgets' ),
		);
	}

	public static function render_cron_note() {
		$health = self::cron_health();
		if ( 'good' === $health['status'] ) {
			return;
		}
		?>
		<div class="notice notice-<?php echo 'info' === $health['status'] ? 'info' : 'warning'; ?> inline">
			<p>
				<?php echo esc_html( $health['message'] ); ?>
				<a href="https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/" target="_blank" rel="noopener"><?php esc_html_e( 'How to set up a server cron job', 'telltale-dashboard-widgets' ); ?></a>
			</p>
		</div>
		<?php
	}
}
