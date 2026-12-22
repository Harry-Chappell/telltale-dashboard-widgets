<?php
/**
 * "Copy AI prompt": everything the widgets flagged, written up as a prompt
 * someone can paste into an AI assistant to plan and fix it.
 *
 * The prompt is only built when asked for, and only copied to the person's
 * own clipboard: nothing is sent anywhere by this plugin. Email addresses
 * are left out, and file paths are shortened to the site's folder.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Prompt {

	private static function safely( $callback ) {
		try {
			return call_user_func( $callback );
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/** Shortens paths and removes email addresses from text copied into the prompt. */
	private static function clean( $text, $max = 300 ) {
		if ( is_array( $text ) ) {
			$text = implode( ' ', array_filter( $text, 'is_scalar' ) );
		}
		$text = wp_strip_all_tags( (string) $text );
		$text = preg_replace( '/\{[^{}]*\}/', ' ', $text ); // Raw JSON from an API says less than the sentence after it.
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		$text = str_replace( untrailingslashit( wp_normalize_path( ABSPATH ) ), '{site root}', str_replace( '\\', '/', $text ) );
		$text = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $max ) {
			$text = rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…';
		}
		return $text;
	}

	/**
	 * Issues by section: section title => list of lines.
	 *
	 * @return array
	 */
	public static function issues() {
		ADVDW_Data::load_admin_includes();
		$sections = array();
		$add      = function ( $section, $line ) use ( &$sections ) {
			$sections[ $section ][] = $line;
		};

		$s_updates  = __( 'Updates and plugins', 'telltale-dashboard-widgets' );
		$s_security = __( 'Security', 'telltale-dashboard-widgets' );
		$s_health   = __( 'Site Health and server', 'telltale-dashboard-widgets' );
		$s_errors   = __( 'PHP errors', 'telltale-dashboard-widgets' );
		$s_email    = __( 'Email delivery', 'telltale-dashboard-widgets' );
		$s_clean    = __( 'Clean-up', 'telltale-dashboard-widgets' );
		$s_speed    = __( 'Performance', 'telltale-dashboard-widgets' );

		// Updates.
		$core = self::safely( array( 'ADVDW_Data', 'core' ) );
		if ( $core && ! empty( $core['update'] ) ) {
			$add( $s_updates, sprintf( 'WordPress %1$s is installed; %2$s is available%3$s.', $core['version'], $core['update']['version'], ! empty( $core['update']['major'] ) ? ' (a major release)' : '' ) );
		}
		$plugins = self::safely( array( 'ADVDW_Data', 'plugins' ) );
		foreach ( $plugins ? $plugins['items'] : array() as $plugin ) {
			if ( ! empty( $plugin['update'] ) && empty( $plugin['self'] ) ) {
				$u    = $plugin['update'];
				$note = array();
				if ( ! empty( $u['tested'] ) ) {
					$note[] = 'tested up to WordPress ' . $u['tested'];
				}
				if ( isset( $u['compatible'] ) && ! $u['compatible'] ) {
					$note[] = 'may not be compatible with this site';
				}
				if ( empty( $u['has_package'] ) ) {
					$note[] = 'no automatic download, it needs a licence or manual update';
				}
				$add( $s_updates, sprintf( 'Plugin update: %1$s %2$s → %3$s%4$s%5$s.', $plugin['name'], $plugin['version'], $u['version'], $plugin['active'] ? '' : ' (inactive)', $note ? ' (' . implode( '; ', $note ) . ')' : '' ) );
			}
		}
		$themes = self::safely( array( 'ADVDW_Data', 'themes' ) );
		if ( $themes ) {
			foreach ( array_merge( $themes['active'] ? array( $themes['active'] ) : array(), (array) $themes['others'] ) as $theme ) {
				if ( ! empty( $theme['update'] ) ) {
					$add( $s_updates, sprintf( 'Theme update: %1$s %2$s → %3$s%4$s.', $theme['name'], $theme['version'], is_array( $theme['update'] ) && isset( $theme['update']['version'] ) ? $theme['update']['version'] : 'newer version', ! empty( $theme['active'] ) ? ' (active theme)' : '' ) );
				}
			}
		}
		if ( $core && ! empty( $core['translations'] ) ) {
			$add( $s_updates, sprintf( '%d translation updates waiting.', $core['translations'] ) );
		}
		foreach ( (array) self::safely( array( 'ADVDW_Updates', 'abandoned' ) ) as $plugin ) {
			$add( $s_updates, sprintf( 'Possibly abandoned plugin: %1$s. %2$s.', $plugin['name'], self::clean( $plugin['reason'] ) ) );
		}

		// Security.
		$security = self::safely( array( 'ADVDW_Security', 'checks' ) );
		$remote   = get_site_transient( ADVDW_Security::REMOTE_CACHE );
		$security = array_merge( (array) $security, is_array( $remote ) ? $remote : array() );
		foreach ( $security as $check ) {
			if ( isset( $check['status'] ) && in_array( $check['status'], array( 'critical', 'recommended' ), true ) ) {
				// Updates and abandoned plugins are already listed above.
				if ( in_array( $check['label'], array( __( 'Updates waiting', 'telltale-dashboard-widgets' ), __( 'Abandoned plugins', 'telltale-dashboard-widgets' ) ), true ) ) {
					continue;
				}
				$add( $s_security, sprintf( '[%1$s] %2$s: %3$s.%4$s', $check['status'], $check['label'], self::clean( $check['value'], 120 ), ! empty( $check['advice'] ) ? ' ' . self::clean( $check['advice'] ) : '' ) );
			}
		}

		// Site Health and the plugin's own checks.
		$health = self::safely( array( 'ADVDW_Data', 'health' ) );
		if ( $health ) {
			if ( is_array( $health['site_health'] ) && ! empty( $health['site_health']['results'] ) ) {
				foreach ( $health['site_health']['results'] as $result ) {
					if ( isset( $result['status'] ) && 'good' !== $result['status'] ) {
						$text = ! empty( $result['description'] ) && is_string( $result['description'] ) ? ' ' . self::clean( $result['description'], 200 ) : '';
						$add( $s_health, sprintf( '[%1$s] Site Health: %2$s.%3$s', $result['status'], self::clean( $result['label'], 150 ), $text ) );
					}
				}
			}
			foreach ( $health['checks'] as $check ) {
				if ( 'good' !== $check['status'] ) {
					$add( $s_health, sprintf( '[%1$s] %2$s: %3$s.', $check['status'], $check['label'], self::clean( $check['value'], 150 ) ) );
				}
			}
		}
		$php = self::safely( array( 'ADVDW_Dashboard', 'php_state' ) );
		if ( $php && 'good' !== $php['status'] ) {
			$add( $s_health, sprintf( '[%1$s] PHP %2$s: %3$s', $php['status'], PHP_VERSION, self::clean( implode( ' ', (array) $php['notes'] ) ) ) );
		}
		$debug = self::safely( array( 'ADVDW_Data', 'debug' ) );
		if ( $debug && ! empty( $debug['display_errors'] ) && 'production' === wp_get_environment_type() ) {
			$add( $s_health, '[critical] PHP errors are shown to visitors (display_errors is on) on a production site.' );
		}
		if ( 'production' === wp_get_environment_type() && ! get_option( 'blog_public' ) ) {
			$add( $s_health, '[recommended] Search engines are asked not to index the site (Settings → Reading), and the environment is production.' );
		}
		$backup = self::safely( array( 'ADVDW_Backup', 'summary' ) );
		if ( is_array( $backup ) && empty( $backup['plugins'] ) ) {
			$add( $s_health, '[recommended] No backup plugin was found. The host may still take backups, which this check can\'t see.' );
		} elseif ( is_array( $backup ) && false === $backup['success'] ) {
			$add( $s_health, '[critical] The last backup reported as failed.' );
		}
		$domain = self::safely( array( 'ADVDW_DNS', 'domain_details' ) );
		if ( is_array( $domain ) ) {
			if ( ! empty( $domain['ssl']['to'] ) && $domain['ssl']['to'] < time() + 14 * DAY_IN_SECONDS ) {
				$add( $s_health, sprintf( '[critical] The SSL certificate expires on %s.', gmdate( 'Y-m-d', (int) $domain['ssl']['to'] ) ) );
			}
			if ( ! empty( $domain['rdap']['expires'] ) && $domain['rdap']['expires'] < time() + 30 * DAY_IN_SECONDS ) {
				$add( $s_health, sprintf( '[critical] The domain registration expires on %s.', gmdate( 'Y-m-d', (int) $domain['rdap']['expires'] ) ) );
			}
		}

		// PHP errors.
		$log = self::safely(
			function () {
				return ADVDW_Error_Log::summary( 10 );
			}
		);
		if ( $log && $log['total'] ) {
			$counts = array_filter( $log['counts'] );
			$parts  = array();
			foreach ( $counts as $level => $count ) {
				$parts[] = $count . ' ' . $level;
			}
			$add( $s_errors, sprintf( 'The error log has %1$d entries (%2$s), %3$d in the last 24 hours. The most recent, grouped:', $log['total'], implode( ', ', $parts ), $log['day'] ) );
			foreach ( $log['recent'] as $entry ) {
				$add( $s_errors, sprintf( '[%1$s] ×%2$d, last %3$s: %4$s', $entry['level'], $entry['count'], gmdate( 'Y-m-d H:i', (int) $entry['time'] ) . ' UTC', self::clean( $entry['message'], 400 ) ) );
			}
		}
		if ( true === self::safely( array( 'ADVDW_Error_Log', 'is_exposed' ) ) ) {
			$add( $s_errors, '[critical] The error log can be downloaded by anyone over the web.' );
		}

		// Email.
		$mail = self::safely( array( 'ADVDW_Mail', 'detect' ) );
		if ( $mail ) {
			if ( ! $mail['primary'] ) {
				$add( $s_email, '[recommended] No SMTP or email-service plugin is set up, so WordPress sends with PHP mail(), which is often rejected or sent to spam.' );
			}
			foreach ( (array) $mail['config']['errors'] as $error ) {
				$add( $s_email, sprintf( '[critical] %1$s reports: %2$s', $mail['primary'] ? $mail['primary']['name'] : 'The mail plugin', self::clean( $error ) ) );
			}
			$open = ADVDW_Mail::open_failures();
			if ( $open ) {
				$add( $s_email, sprintf( '[critical] Failed emails in the last 7 days, with none sent successfully since: %1$d. Most recent error: %2$s', count( $open ), self::clean( $open[0]['message'] ) ) );
			}
			foreach ( $mail['notes'] as $note ) {
				if ( $mail['primary'] || false === strpos( $note, 'mail()' ) ) {
					$add( $s_email, self::clean( $note ) );
				}
			}
		}

		// Clean-up.
		$clean = self::safely( array( 'ADVDW_Cleanup', 'data' ) );
		if ( $clean ) {
			foreach ( $clean['likely_unused'] as $plugin ) {
				$add( $s_clean, sprintf( 'Probably not needed: %1$s (%2$s).', $plugin['name'], self::clean( $plugin['reason'], 150 ) ) );
			}
			if ( $clean['inactive_plugins'] ) {
				$add( $s_clean, 'Inactive plugins: ' . implode( ', ', $clean['inactive_plugins'] ) . '.' );
			}
			if ( $clean['inactive_themes'] ) {
				$add( $s_clean, 'Inactive themes that could be deleted: ' . implode( ', ', $clean['inactive_themes'] ) . '. (Not counting ' . implode( ', ', (array) $clean['kept_themes'] ) . ', kept as the active theme, its parent or a fallback.)' );
			}
			if ( ! empty( $clean['comments']['spam'] ) ) {
				$add( $s_clean, sprintf( '%d spam comments.', $clean['comments']['spam'] ) );
			}
		}
		$db = self::safely( array( 'ADVDW_Site', 'db_counts' ) );
		if ( $db && ADVDW_Site::db_has_work( $db ) ) {
			$parts = array_filter(
				array(
					$db['extra_revisions'] ? sprintf( '%1$d old revisions beyond the newest %2$d per post', $db['extra_revisions'], $db['keep'] ) : '',
					$db['auto_drafts'] ? sprintf( 'unused auto-drafts: %d', $db['auto_drafts'] ) : '',
					$db['trashed'] ? sprintf( 'posts and pages in the trash: %d', $db['trashed'] ) : '',
					$db['transients'] ? sprintf( 'expired transients: %d', $db['transients'] ) : '',
				)
			);
			$add( $s_clean, 'Database: ' . implode( '; ', $parts ) . '.' );
		}

		// PageSpeed.
		foreach ( ADVDW_PageSpeed::enabled() ? (array) ADVDW_PageSpeed::results() : array() as $strategy => $result ) {
			if ( is_array( $result ) && isset( $result['score'] ) && is_numeric( $result['score'] ) && $result['score'] < 90 ) {
				$slow = array();
				foreach ( (array) ( isset( $result['field'] ) ? $result['field'] : array() ) as $name => $metric ) {
					if ( is_array( $metric ) && isset( $metric['category'] ) && 'fast' !== $metric['category'] ) {
						$slow[] = strtoupper( $name ) . ' ' . $metric['value'] . ' (' . $metric['category'] . ')';
					}
				}
				$add( $s_speed, sprintf( 'Google PageSpeed performance score on %1$s: %2$d out of 100.%3$s', $strategy, $result['score'], $slow ? ' Real-visitor measurements not rated fast: ' . implode( ', ', $slow ) . '.' : '' ) );
			}
		}

		return $sections;
	}

	/** The whole prompt, ready to paste. */
	public static function build() {
		$sections = self::issues();
		$theme    = wp_get_theme();
		$plugins  = self::safely( array( 'ADVDW_Data', 'plugins' ) );
		$active   = array();
		foreach ( $plugins ? $plugins['items'] : array() as $plugin ) {
			if ( $plugin['active'] ) {
				$active[] = $plugin['name'] . ' ' . $plugin['version'];
			}
		}

		$lines   = array();
		$lines[] = 'I look after a WordPress website. The Telltale Dashboard Widgets plugin checked it on ' . gmdate( 'j F Y' ) . ' and flagged the issues listed below. Please help me plan and fix them.';
		$lines[] = '';
		$lines[] = 'What I\'d like from you:';
		$lines[] = '1. Group issues that share a cause, and point out any that are false alarms or safe to leave as they are.';
		$lines[] = '2. Put them in order: anything that risks security, lost data or the site going down comes first, then quick wins, then the rest.';
		$lines[] = '3. For each one, explain in plain English what it means, then give step-by-step instructions I can follow in wp-admin (or with WP-CLI, or on my host, where that\'s the only way). Say how risky each change is and whether to take a backup first.';
		$lines[] = '4. Tell me what else you need to know before you can be sure, rather than guessing.';
		$lines[] = 'Ask me before suggesting anything that permanently deletes data, and don\'t assume I can edit server files unless I say so.';
		$lines[] = '';
		$lines[] = '## About the site';
		$lines[] = '- Address: ' . home_url( '/' );
		$lines[] = '- WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . ', environment: ' . wp_get_environment_type() . ( is_multisite() ? ', multisite' : '' );
		$lines[] = '- Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $theme->parent() ? ' (child of ' . $theme->parent()->get( 'Name' ) . ')' : '' );
		if ( $active ) {
			$lines[] = '- Active plugins (' . count( $active ) . '): ' . implode( ', ', $active );
		}
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		if ( $server ) {
			$lines[] = '- Web server: ' . $server;
		}
		$lines[] = '';
		$lines[] = '## Issues found';
		$lines[] = 'Labels in [brackets] are how serious Telltale rated each one: critical, or recommended (worth doing).';

		if ( ! $sections ) {
			$lines[] = '';
			$lines[] = 'Nothing was flagged. Please suggest routine checks worth doing anyway.';
		}
		foreach ( $sections as $title => $items ) {
			$lines[] = '';
			$lines[] = '### ' . $title;
			foreach ( $items as $item ) {
				$lines[] = '- ' . $item;
			}
		}

		return array(
			'text'  => implode( "\n", $lines ),
			'count' => array_sum( array_map( 'count', $sections ) ),
		);
	}
}
