<?php
/**
 * Automatic update rules (delay, a set time, WordPress core and
 * translations), a short update history, and flags for plugins that have
 * been closed or abandoned on WordPress.org.
 *
 * The rules only ever hold an automatic update back or follow the choice
 * an administrator made here. Nothing is updated that wasn't set to update.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Updates {

	const HISTORY       = 'advdw_update_history';
	const HISTORY_LIMIT = 200;
	const SEEN          = 'advdw_update_seen';
	const STATUS        = 'advdw_plugin_status';
	const WINDOW_EVENT  = 'advdw_update_window';
	const STATUS_EVENT  = 'advdw_check_plugin_status';

	/** True while Telltale's own scheduled update run is going. */
	private static $in_window = false;

	/** Versions before an update, by plugin file or theme stylesheet. */
	private static $before = array();

	public static function init() {
		// Delay.
		add_filter( 'auto_update_plugin', array( __CLASS__, 'maybe_delay' ), 100, 2 );
		add_filter( 'auto_update_theme', array( __CLASS__, 'maybe_delay' ), 100, 2 );
		// Note new offers whenever they're likely to have changed: daily, just
		// before WordPress's automatic update run, and when update screens load.
		// (Read only: Telltale never changes what WordPress is offered.)
		add_action( 'advdw_daily_tasks', array( __CLASS__, 'note_current_offers' ) );
		add_action( 'wp_maybe_auto_update', array( __CLASS__, 'note_current_offers' ), 1 );
		foreach ( array( 'load-index.php', 'load-plugins.php', 'load-themes.php', 'load-update-core.php' ) as $screen ) {
			add_action( $screen, array( __CLASS__, 'note_current_offers' ) );
		}

		// A set time.
		add_filter( 'automatic_updater_disabled', array( __CLASS__, 'outside_window' ), 100 );
		add_action( self::WINDOW_EVENT, array( __CLASS__, 'run_window' ) );

		// WordPress core and translations.
		switch ( ADVDW_Settings::get( 'core_auto_updates' ) ) {
			case 'minor':
				add_filter( 'allow_major_auto_core_updates', '__return_false', 100 );
				add_filter( 'allow_minor_auto_core_updates', '__return_true', 100 );
				break;
			case 'all':
				add_filter( 'allow_major_auto_core_updates', '__return_true', 100 );
				add_filter( 'allow_minor_auto_core_updates', '__return_true', 100 );
				break;
			case 'none':
				add_filter( 'auto_update_core', '__return_false', 100 );
				break;
		}
		$translations = ADVDW_Settings::get( 'translation_updates' );
		if ( 'on' === $translations || 'off' === $translations ) {
			add_filter( 'auto_update_translation', 'on' === $translations ? '__return_true' : '__return_false', 100 );
		}

		// History.
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'note_before' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'record' ), 10, 2 );
		add_action( '_core_updated_successfully', array( __CLASS__, 'record_core' ) );

		// Abandoned plugins.
		add_action( 'advdw_daily_tasks', array( __CLASS__, 'maybe_check_status' ) );
		add_action( self::STATUS_EVENT, array( __CLASS__, 'check_status' ) );
		add_action( 'admin_init', array( __CLASS__, 'first_status_check' ) );

		add_action( 'advdw_settings_sanitized', array( __CLASS__, 'reschedule' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/* ------------------------------------------------------------------
	 * Delay
	 * ------------------------------------------------------------------ */

	private static function offer_key( $item ) {
		$item = (object) $item;
		$id   = isset( $item->plugin ) ? 'plugin:' . $item->plugin : ( isset( $item->theme ) ? 'theme:' . $item->theme : '' );
		return $id && ! empty( $item->new_version ) ? $id . ':' . $item->new_version : '';
	}

	/** Note the plugin and theme updates WordPress is currently offering. */
	public static function note_current_offers() {
		if ( (int) ADVDW_Settings::get( 'update_delay_days' ) < 1 ) {
			return;
		}
		foreach ( array( 'update_plugins', 'update_themes' ) as $name ) {
			$offers = get_site_transient( $name );
			if ( is_object( $offers ) ) {
				self::note_offers( $offers );
			}
		}
	}

	/**
	 * Note when each update was first offered, which is what the delay counts from.
	 *
	 * @param object $transient update_plugins or update_themes.
	 */
	public static function note_offers( $transient ) {
		if ( empty( $transient->response ) ) {
			return;
		}
		$seen    = (array) get_option( self::SEEN, array() );
		$changed = false;
		foreach ( (array) $transient->response as $item ) {
			$key = self::offer_key( $item );
			if ( $key && ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = time();
				$changed      = true;
			}
		}
		if ( $changed ) {
			// Keep the most recent 300 so the option can't grow without end.
			arsort( $seen );
			update_option( self::SEEN, array_slice( $seen, 0, 300, true ), false );
		}
	}

	/**
	 * @param bool|null $update Whether to update.
	 * @param object    $item   The update offer.
	 * @return bool|null
	 */
	public static function maybe_delay( $update, $item ) {
		$days = (int) ADVDW_Settings::get( 'update_delay_days' );
		if ( ! $update || $days < 1 ) {
			return $update;
		}
		$key = self::offer_key( $item );
		if ( ! $key ) {
			return $update;
		}
		$seen = (array) get_option( self::SEEN, array() );
		if ( ! isset( $seen[ $key ] ) ) {
			self::note_offers( (object) array( 'response' => array( $item ) ) );
			return false;
		}
		return time() - (int) $seen[ $key ] >= $days * DAY_IN_SECONDS ? $update : false;
	}

	/**
	 * When an offered update will be installed automatically, if it's being held back.
	 *
	 * @param string $type    'plugin' or 'theme'.
	 * @param string $id      Plugin file or theme stylesheet.
	 * @param string $version New version.
	 * @return int Timestamp, or 0 if it isn't held back.
	 */
	public static function delayed_until( $type, $id, $version ) {
		$days = (int) ADVDW_Settings::get( 'update_delay_days' );
		$seen = (array) get_option( self::SEEN, array() );
		$key  = $type . ':' . $id . ':' . $version;
		if ( $days < 1 || ! isset( $seen[ $key ] ) ) {
			return 0;
		}
		$until = (int) $seen[ $key ] + $days * DAY_IN_SECONDS;
		return $until > time() ? $until : 0;
	}

	/* ------------------------------------------------------------------
	 * A set time
	 * ------------------------------------------------------------------ */

	/**
	 * Outside the update time, WordPress's own scheduled update runs are
	 * skipped; Telltale's daily event runs them at the chosen time instead.
	 * Only scheduled runs are affected: the admin screens behave as normal.
	 *
	 * @param bool $disabled Whether automatic updates are disabled.
	 * @return bool
	 */
	public static function outside_window( $disabled ) {
		if ( $disabled || self::$in_window || ! wp_doing_cron() || ! ADVDW_Settings::enabled( 'update_window' ) ) {
			return $disabled;
		}
		return true;
	}

	public static function run_window() {
		if ( ! ADVDW_Settings::enabled( 'update_window' ) ) {
			return;
		}
		self::$in_window = true;
		// Make sure the update data is fresh, then let WordPress run its usual automatic updates.
		if ( function_exists( 'wp_version_check' ) ) {
			wp_update_plugins();
			wp_update_themes();
		}
		if ( function_exists( 'wp_maybe_auto_update' ) ) {
			wp_maybe_auto_update();
		}
		self::$in_window = false;
	}

	/** @return int Next run of the update time as a timestamp. */
	private static function next_window( $time ) {
		$next = new DateTime( 'today ' . $time, wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next->modify( '+1 day' );
		}
		return $next->getTimestamp();
	}

	/**
	 * @param array|null $settings Settings about to be saved.
	 */
	public static function reschedule( $settings = null ) {
		$on   = is_array( $settings ) && isset( $settings['update_window'] ) ? $settings['update_window'] : ADVDW_Settings::enabled( 'update_window' );
		$time = is_array( $settings ) && isset( $settings['update_window_start'] ) ? $settings['update_window_start'] : ADVDW_Settings::get( 'update_window_start' );
		$next = wp_next_scheduled( self::WINDOW_EVENT );
		if ( ! $on ) {
			if ( $next ) {
				wp_clear_scheduled_hook( self::WINDOW_EVENT );
			}
			return;
		}
		$want = self::next_window( $time );
		if ( ! $next || abs( $next - $want ) % DAY_IN_SECONDS > MINUTE_IN_SECONDS ) {
			wp_clear_scheduled_hook( self::WINDOW_EVENT );
			wp_schedule_event( $want, 'daily', self::WINDOW_EVENT );
		}
	}

	public static function ensure_scheduled() {
		if ( ADVDW_Settings::enabled( 'update_window' ) && ! wp_next_scheduled( self::WINDOW_EVENT ) ) {
			self::reschedule();
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::WINDOW_EVENT );
		wp_clear_scheduled_hook( self::STATUS_EVENT );
	}

	/* ------------------------------------------------------------------
	 * History
	 * ------------------------------------------------------------------ */

	/**
	 * @param bool|WP_Error $response   Passed through.
	 * @param array         $hook_extra plugin / theme being updated.
	 * @return bool|WP_Error
	 */
	public static function note_before( $response, $hook_extra ) {
		if ( ! empty( $hook_extra['plugin'] ) ) {
			$file = WP_PLUGIN_DIR . '/' . $hook_extra['plugin'];
			if ( is_file( $file ) && function_exists( 'get_plugin_data' ) ) {
				$data = get_plugin_data( $file, false, false );
				self::$before[ 'plugin:' . $hook_extra['plugin'] ] = array( $data['Name'], $data['Version'] );
			}
		} elseif ( ! empty( $hook_extra['theme'] ) ) {
			$theme = wp_get_theme( $hook_extra['theme'] );
			if ( $theme->exists() ) {
				self::$before[ 'theme:' . $hook_extra['theme'] ] = array( $theme->get( 'Name' ), $theme->get( 'Version' ) );
			}
		}
		return $response;
	}

	/**
	 * @param WP_Upgrader $upgrader   Upgrader.
	 * @param array       $hook_extra type, action, plugins / themes.
	 */
	public static function record( $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['action'] ) || 'update' !== $hook_extra['action'] || empty( $hook_extra['type'] ) ) {
			return;
		}
		$type = $hook_extra['type'];
		if ( 'plugin' === $type ) {
			$items = ! empty( $hook_extra['plugins'] ) ? (array) $hook_extra['plugins'] : ( ! empty( $hook_extra['plugin'] ) ? array( $hook_extra['plugin'] ) : array() );
			foreach ( $items as $file ) {
				$path = WP_PLUGIN_DIR . '/' . $file;
				if ( ! is_file( $path ) || ! function_exists( 'get_plugin_data' ) ) {
					continue;
				}
				$data   = get_plugin_data( $path, false, false );
				$before = isset( self::$before[ 'plugin:' . $file ] ) ? self::$before[ 'plugin:' . $file ] : array( $data['Name'], '' );
				if ( $before[1] !== $data['Version'] ) {
					self::add( 'plugin', $data['Name'], $before[1], $data['Version'] );
				}
			}
		} elseif ( 'theme' === $type ) {
			$items = ! empty( $hook_extra['themes'] ) ? (array) $hook_extra['themes'] : ( ! empty( $hook_extra['theme'] ) ? array( $hook_extra['theme'] ) : array() );
			foreach ( $items as $stylesheet ) {
				wp_clean_themes_cache();
				$theme  = wp_get_theme( $stylesheet );
				$before = isset( self::$before[ 'theme:' . $stylesheet ] ) ? self::$before[ 'theme:' . $stylesheet ] : array( $theme->get( 'Name' ), '' );
				if ( $theme->exists() && $before[1] !== $theme->get( 'Version' ) ) {
					self::add( 'theme', $theme->get( 'Name' ), $before[1], $theme->get( 'Version' ) );
				}
			}
		} elseif ( 'translation' === $type ) {
			self::add( 'translation', __( 'Translations', 'telltale-dashboard-widgets' ), '', '' );
		}
	}

	/**
	 * @param string $version New WordPress version.
	 */
	public static function record_core( $version ) {
		global $wp_version;
		self::add( 'core', 'WordPress', (string) $wp_version, (string) $version );
	}

	private static function add( $type, $name, $from, $to ) {
		$history = self::history();
		$user    = wp_get_current_user();
		array_unshift(
			$history,
			array(
				'time' => time(),
				'type' => $type,
				'name' => wp_strip_all_tags( $name ),
				'from' => (string) $from,
				'to'   => (string) $to,
				'by'   => $user && $user->exists() ? $user->user_login : '',
				'auto' => wp_doing_cron() || doing_action( 'wp_maybe_auto_update' ),
			)
		);
		update_option( self::HISTORY, array_slice( $history, 0, self::HISTORY_LIMIT ), false );
		do_action( 'advdw_update_recorded', $history[0] );
	}

	/** @return array Newest first. */
	public static function history() {
		$history = get_option( self::HISTORY, array() );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * @param array $row History row.
	 * @return string e.g. "Yoast SEO 29.0 → 29.1"
	 */
	public static function history_label( $row ) {
		if ( 'translation' === $row['type'] ) {
			return $row['name'];
		}
		return trim( $row['name'] . ' ' . ( $row['from'] ? $row['from'] . ' → ' : '' ) . $row['to'] );
	}

	/* ------------------------------------------------------------------
	 * Closed and abandoned plugins
	 * ------------------------------------------------------------------ */

	public static function first_status_check() {
		if ( ADVDW_Settings::enabled( 'abandoned_check' ) && false === get_option( self::STATUS, false ) && ! wp_next_scheduled( self::STATUS_EVENT ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::STATUS_EVENT );
		}
	}

	public static function maybe_check_status() {
		$status = get_option( self::STATUS, array() );
		if ( ADVDW_Settings::enabled( 'abandoned_check' ) && ( empty( $status['checked'] ) || $status['checked'] < time() - 6 * DAY_IN_SECONDS ) ) {
			self::check_status();
		}
	}

	private static function same_name( $a, $b ) {
		$a = preg_replace( '/[^a-z0-9]/', '', strtolower( wp_strip_all_tags( $a ) ) );
		$b = preg_replace( '/[^a-z0-9]/', '', strtolower( wp_strip_all_tags( $b ) ) );
		return $a && $b && ( $a === $b || false !== strpos( $a, $b ) || false !== strpos( $b, $a ) );
	}

	/**
	 * Asks WordPress.org about each installed plugin that could be from its
	 * directory. Plugins with their own update server are skipped.
	 */
	public static function check_status() {
		if ( ! ADVDW_Settings::enabled( 'abandoned_check' ) ) {
			return;
		}
		ADVDW_Data::load_admin_includes();
		$results = array();
		$data    = ADVDW_Data::plugins();
		$raw     = get_plugins();
		foreach ( $data['items'] as $plugin ) {
			$header = isset( $raw[ $plugin['file'] ]['UpdateURI'] ) ? (string) $raw[ $plugin['file'] ]['UpdateURI'] : '';
			if ( $header && ! preg_match( '#^(https?://)?(w\.org|wordpress\.org)/#i', $header ) ) {
				continue;
			}
			if ( false === strpos( $plugin['file'], '/' ) && 'hello.php' !== $plugin['file'] ) {
				continue; // Single-file plugins outside a folder are rarely from the directory.
			}
			$url      = add_query_arg(
				array(
					'action'  => 'plugin_information',
					'request' => array(
						'slug'   => $plugin['slug'],
						'fields' => array_fill_keys( array( 'sections', 'versions', 'reviews', 'screenshots', 'description', 'contributors', 'tags', 'banners', 'icons', 'ratings', 'donate_link' ), 0 ),
					),
				),
				'https://api.wordpress.org/plugins/info/1.2/'
			);
			$response = wp_remote_get( $url, array( 'timeout' => 8 ) );
			if ( is_wp_error( $response ) ) {
				continue;
			}
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $body ) ) {
				continue;
			}
			$entry = array(
				'file' => $plugin['file'],
				'name' => $plugin['name'],
			);
			if ( ! empty( $body['closed'] ) ) {
				// Only trust a closed result if it's really the same plugin, not a custom one sharing its folder name.
				if ( ! $plugin['wporg'] && ! self::same_name( $plugin['name'], isset( $body['name'] ) ? $body['name'] : '' ) ) {
					continue;
				}
				$entry['status']      = 'closed';
				$entry['closed_date'] = isset( $body['closed_date'] ) ? $body['closed_date'] : '';
				$entry['reason']      = isset( $body['reason_text'] ) ? $body['reason_text'] : '';
				$entry['permanent']   = isset( $body['description'] ) && false !== stripos( $body['description'], 'permanent' );
			} elseif ( ! empty( $body['last_updated'] ) ) {
				if ( ! $plugin['wporg'] && ! self::same_name( $plugin['name'], isset( $body['name'] ) ? $body['name'] : '' ) ) {
					continue;
				}
				$updated               = strtotime( str_replace( array( 'am ', 'pm ' ), array( 'am ', 'pm ' ), $body['last_updated'] ) );
				$entry['status']       = $updated && $updated < strtotime( '-2 years' ) ? 'old' : 'ok';
				$entry['last_updated'] = $updated ? $updated : 0;
				$entry['tested']       = isset( $body['tested'] ) ? $body['tested'] : '';
			} else {
				continue;
			}
			$results[ $plugin['slug'] ] = $entry;
		}
		update_option(
			self::STATUS,
			array(
				'checked' => time(),
				'plugins' => $results,
			),
			false
		);
	}

	/**
	 * Installed plugins that are closed or haven't been updated for two years.
	 *
	 * @return array slug => { file, name, status, reason }
	 */
	public static function abandoned() {
		if ( ! ADVDW_Settings::enabled( 'abandoned_check' ) ) {
			return array();
		}
		$status = get_option( self::STATUS, array() );
		$out    = array();
		if ( empty( $status['plugins'] ) ) {
			return $out;
		}
		$installed = function_exists( 'get_plugins' ) ? get_plugins() : array();
		foreach ( $status['plugins'] as $slug => $entry ) {
			if ( $installed && ! isset( $installed[ $entry['file'] ] ) ) {
				continue; // Deleted since the last check.
			}
			if ( 'closed' === $entry['status'] ) {
				$entry['reason'] = $entry['closed_date']
					/* translators: 1: date, 2: reason given by WordPress.org */
					? sprintf( __( 'Closed on WordPress.org on %1$s (%2$s)', 'telltale-dashboard-widgets' ), date_i18n( get_option( 'date_format' ), strtotime( $entry['closed_date'] ) ), $entry['reason'] ? $entry['reason'] : __( 'no reason given', 'telltale-dashboard-widgets' ) )
					: __( 'Closed on WordPress.org', 'telltale-dashboard-widgets' );
				$out[ $slug ]    = $entry;
			} elseif ( 'old' === $entry['status'] ) {
				/* translators: %s: human time diff, e.g. "3 years" */
				$entry['reason'] = sprintf( __( 'Not updated for %s', 'telltale-dashboard-widgets' ), human_time_diff( $entry['last_updated'] ) );
				$out[ $slug ]    = $entry;
			}
		}
		return $out;
	}

	/** @return int When WordPress.org was last asked, or 0. */
	public static function status_checked() {
		$status = get_option( self::STATUS, array() );
		return empty( $status['checked'] ) ? 0 : (int) $status['checked'];
	}
}
