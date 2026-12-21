<?php
/**
 * Live server load for the Server widget, and the advanced Server Info
 * screen (full PHP information and database variables).
 *
 * Only figures the server actually reports are shown. Hosts often block
 * system figures (CPU load, total memory), and then they're left out
 * rather than guessed.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Server_Info {

	const PAGE = 'advdw-server-info';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
		// Reached from the Server widget, so it isn't listed under Tools.
		add_action( 'admin_head', array( __CLASS__, 'hide_from_menu' ) );
	}

	public static function url( $tab = 'php' ) {
		return add_query_arg( array( 'page' => self::PAGE, 'tab' => $tab ), admin_url( 'tools.php' ) );
	}

	public static function register_page() {
		add_management_page( __( 'Server Info', 'telltale-dashboard-widgets' ), __( 'Server Info', 'telltale-dashboard-widgets' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	public static function hide_from_menu() {
		remove_submenu_page( 'tools.php', self::PAGE );
	}

	/* ------------------------------------------------------------------
	 * Live load
	 * ------------------------------------------------------------------ */

	private static function read( $file ) {
		if ( ! @is_readable( $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return '';
		}
		return (string) @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}

	/**
	 * @return array Only the figures this server reports.
	 */
	public static function live() {
		$out = array(
			'php_memory' => memory_get_usage(),
			'php_peak'   => memory_get_peak_usage(),
			'php_limit'  => wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ),
			'time'       => time(),
		);

		if ( function_exists( 'sys_getloadavg' ) ) {
			$load = @sys_getloadavg(); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( is_array( $load ) && count( $load ) === 3 ) {
				$out['load'] = array_map( 'floatval', $load );
			}
		}

		$cpuinfo = self::read( '/proc/cpuinfo' );
		if ( $cpuinfo ) {
			$out['cores'] = max( 1, preg_match_all( '/^processor\s*:/m', $cpuinfo ) );
		}

		$meminfo = self::read( '/proc/meminfo' );
		if ( $meminfo && preg_match( '/^MemTotal:\s+(\d+)/m', $meminfo, $total ) ) {
			$out['ram_total'] = (int) $total[1] * KB_IN_BYTES;
			if ( preg_match( '/^MemAvailable:\s+(\d+)/m', $meminfo, $available ) ) {
				$out['ram_used'] = $out['ram_total'] - (int) $available[1] * KB_IN_BYTES;
			}
		}

		$uptime = self::read( '/proc/uptime' );
		if ( $uptime && preg_match( '/^([\d.]+)/', $uptime, $m ) ) {
			$out['uptime'] = (int) $m[1];
		}

		if ( function_exists( 'opcache_get_status' ) ) {
			$status = @opcache_get_status( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( is_array( $status ) && ! empty( $status['memory_usage'] ) ) {
				$mem                = $status['memory_usage'];
				$out['opcache']     = array(
					'used'  => (int) $mem['used_memory'],
					'total' => (int) $mem['used_memory'] + (int) $mem['free_memory'] + (int) $mem['wasted_memory'],
					'hits'  => isset( $status['opcache_statistics']['opcache_hit_rate'] ) ? (float) $status['opcache_statistics']['opcache_hit_rate'] : null,
				);
			}
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live server figures; nothing to cache.
		$threads = $wpdb->get_row( "SHOW GLOBAL STATUS LIKE 'Threads_connected'" );
		if ( $threads && isset( $threads->Value ) ) {
			$out['db_connections'] = (int) $threads->Value;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$max = $wpdb->get_row( "SHOW VARIABLES LIKE 'max_connections'" );
			if ( $max && isset( $max->Value ) ) {
				$out['db_max'] = (int) $max->Value;
			}
		}
		return $out;
	}

	/** Tiles for the Live load accordion. Also returned over AJAX every 15 seconds while it's open. */
	public static function render_live() {
		$live  = self::live();
		$stats = array();
		$pct   = function ( $used, $total ) {
			return $total > 0 ? (int) round( 100 * $used / $total ) : 0;
		};
		$level = function ( $percent ) {
			return $percent >= 90 ? 'critical' : ( $percent >= 70 ? 'recommended' : 'good' );
		};

		if ( isset( $live['load'] ) ) {
			$cores   = isset( $live['cores'] ) && $live['cores'] ? $live['cores'] : 0;
			$percent = $cores ? $pct( $live['load'][0], $cores ) : 0;
			$stats[] = array(
				__( 'CPU load', 'telltale-dashboard-widgets' ),
				$cores ? $percent . '%' : number_format_i18n( $live['load'][0], 2 ),
				/* translators: 1: 1-minute load, 2: 5-minute, 3: 15-minute, 4: core count */
				$cores ? sprintf( __( '%1$s · %2$s · %3$s on %4$s cores', 'telltale-dashboard-widgets' ), number_format_i18n( $live['load'][0], 2 ), number_format_i18n( $live['load'][1], 2 ), number_format_i18n( $live['load'][2], 2 ), number_format_i18n( $cores ) ) : sprintf( __( '1, 5 and 15 minute averages: %1$s · %2$s · %3$s', 'telltale-dashboard-widgets' ), number_format_i18n( $live['load'][0], 2 ), number_format_i18n( $live['load'][1], 2 ), number_format_i18n( $live['load'][2], 2 ), '' ),
				$cores ? $level( $percent ) : '',
			);
		}
		if ( isset( $live['ram_total'], $live['ram_used'] ) ) {
			$percent = $pct( $live['ram_used'], $live['ram_total'] );
			/* translators: 1: used, 2: total */
			$stats[] = array( __( 'Server memory', 'telltale-dashboard-widgets' ), $percent . '%', sprintf( __( '%1$s of %2$s', 'telltale-dashboard-widgets' ), size_format( $live['ram_used'], 1 ), size_format( $live['ram_total'], 1 ) ), $level( $percent ) );
		}
		$percent = $live['php_limit'] > 0 ? $pct( $live['php_peak'], $live['php_limit'] ) : 0;
		/* translators: 1: peak memory, 2: memory limit */
		$stats[] = array( __( 'PHP memory', 'telltale-dashboard-widgets' ), size_format( $live['php_peak'], 1 ), $live['php_limit'] > 0 ? sprintf( __( 'Peak for this page, of a %2$s limit', 'telltale-dashboard-widgets' ), size_format( $live['php_peak'], 1 ), size_format( $live['php_limit'] ) ) : __( 'Peak for this page · no limit', 'telltale-dashboard-widgets' ), $live['php_limit'] > 0 ? $level( $percent ) : '' );
		if ( isset( $live['opcache'] ) ) {
			$percent = $pct( $live['opcache']['used'], $live['opcache']['total'] );
			/* translators: 1: used, 2: total, 3: hit rate */
			$stats[] = array( __( 'OPcache', 'telltale-dashboard-widgets' ), $percent . '%', sprintf( __( '%1$s of %2$s · %3$s%% hits', 'telltale-dashboard-widgets' ), size_format( $live['opcache']['used'], 1 ), size_format( $live['opcache']['total'] ), null === $live['opcache']['hits'] ? '–' : number_format_i18n( $live['opcache']['hits'], 1 ) ), $level( $percent ) );
		}
		if ( isset( $live['db_connections'] ) ) {
			$max = isset( $live['db_max'] ) ? $live['db_max'] : 0;
			/* translators: %s: maximum connections */
			$stats[] = array( __( 'Database connections', 'telltale-dashboard-widgets' ), number_format_i18n( $live['db_connections'] ), $max ? sprintf( __( 'of %s allowed', 'telltale-dashboard-widgets' ), number_format_i18n( $max ) ) : '', $max ? $level( $pct( $live['db_connections'], $max ) ) : '' );
		}
		?>
		<div class="advdw-stats advdw-stats-compact advdw-live-stats">
			<?php foreach ( $stats as $stat ) : ?>
				<?php ADVDW_Dashboard::stat( $stat[0], $stat[1], $stat[2], $stat[3] ); ?>
			<?php endforeach; ?>
		</div>
		<p class="advdw-footnote advdw-pad">
			<?php
			if ( ! isset( $live['load'] ) && ! isset( $live['ram_total'] ) ) {
				esc_html_e( 'This server doesn\'t share its CPU or memory figures with PHP, so only PHP\'s own figures are shown.', 'telltale-dashboard-widgets' );
			} else {
				esc_html_e( 'Updates every 15 seconds while this is open.', 'telltale-dashboard-widgets' );
			}
			if ( isset( $live['uptime'] ) ) {
				/* translators: %s: human time diff */
				echo ' ' . esc_html( sprintf( __( 'Server up for %s.', 'telltale-dashboard-widgets' ), human_time_diff( time() - $live['uptime'] ) ) );
			}
			?>
		</p>
		<?php
	}

	/** The two accordions added to the Server widget. */
	public static function render_sections() {
		?>
		<details class="advdw-accordion advdw-live" data-advdw-key="server-live">
			<summary>
				<?php ADVDW_Icons::render( 'dashicons-performance' ); ?>
				<span class="advdw-accordion-title"><?php esc_html_e( 'Live load', 'telltale-dashboard-widgets' ); ?></span>
				<span class="advdw-accordion-meta"><?php esc_html_e( 'CPU, memory and connections', 'telltale-dashboard-widgets' ); ?></span>
			</summary>
			<div class="advdw-accordion-body" id="advdw-live-body">
				<p class="advdw-pad"><span class="spinner is-active"></span></p>
			</div>
		</details>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<details class="advdw-accordion" data-advdw-key="server-advanced">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-admin-tools' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Advanced', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta"><?php esc_html_e( 'Full PHP and database settings', 'telltale-dashboard-widgets' ); ?></span>
				</summary>
				<div class="advdw-accordion-body advdw-pad">
					<p class="advdw-toolbar">
						<a class="button button-small" href="<?php echo esc_url( self::url( 'php' ) ); ?>"><?php esc_html_e( 'PHP information', 'telltale-dashboard-widgets' ); ?></a>
						<a class="button button-small" href="<?php echo esc_url( self::url( 'db' ) ); ?>"><?php esc_html_e( 'Database variables', 'telltale-dashboard-widgets' ); ?></a>
					</p>
					<p class="advdw-footnote"><?php esc_html_e( 'Every PHP and database setting, for you or your host to look up. Passwords and keys are hidden.', 'telltale-dashboard-widgets' ); ?></p>
				</div>
			</details>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Server Info screen
	 * ------------------------------------------------------------------ */

	/** @return array section => [ name => [ local, master ] ] from phpinfo(), with secrets hidden. */
	private static function php_info() {
		ob_start();
		phpinfo( INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES | INFO_ENVIRONMENT | INFO_VARIABLES ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_phpinfo -- Shown to administrators only, with secrets removed.
		$html = (string) ob_get_clean();

		$sections = array();
		$current  = __( 'General', 'telltale-dashboard-widgets' );
		if ( ! preg_match_all( '#<h2>(.*?)</h2>|<tr[^>]*>(.*?)</tr>#si', $html, $matches, PREG_SET_ORDER ) ) {
			return $sections;
		}
		foreach ( $matches as $match ) {
			if ( ! empty( $match[1] ) ) {
				$current = wp_strip_all_tags( $match[1] );
				continue;
			}
			if ( ! preg_match_all( '#<t[dh][^>]*>(.*?)</t[dh]>#si', $match[2], $cells ) ) {
				continue;
			}
			$cells = array_map(
				function ( $cell ) {
					return trim( html_entity_decode( wp_strip_all_tags( $cell ), ENT_QUOTES ) );
				},
				$cells[1]
			);
			if ( count( $cells ) < 2 || 'Directive' === $cells[0] || 'Variable' === $cells[0] ) {
				continue;
			}
			$name = $cells[0];
			if ( self::is_secret( $name ) ) {
				$cells = array( $name, '••••••', isset( $cells[2] ) ? '••••••' : null );
			}
			$sections[ $current ][ $name ] = array( $cells[1], isset( $cells[2] ) ? $cells[2] : null );
		}
		return $sections;
	}

	/**
	 * Whether a phpinfo row could hold a secret: cookies, passwords, keys
	 * and tokens in variables, and password settings. Ordinary settings
	 * that merely mention cookies or keys (session.cookie_httponly) show.
	 */
	private static function is_secret( $name ) {
		if ( preg_match( '/^\$_(COOKIE|SESSION)\b/', $name ) ) {
			return true;
		}
		if ( preg_match( '/^(tokenizer|password hashing)/i', $name ) ) {
			return false;
		}
		if ( preg_match( '/pass(word|wd|phrase)?\b|_pw\b|secret|token|salt|credential|private|authorization|php_auth|http_cookie/i', $name ) ) {
			return true;
		}
		// Environment and server variables named like keys (API_KEY, AUTH_KEY).
		return (bool) preg_match( '/^(\$_(SERVER|ENV)\[|[A-Z0-9_]+$)/', $name ) && preg_match( '/key|auth/i', $name );
	}

	public static function render_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which tab to show.
		$tab = isset( $_GET['tab'] ) && 'db' === $_GET['tab'] ? 'db' : 'php';
		?>
		<div class="wrap advdw-server-info">
			<h1><?php esc_html_e( 'Server Info', 'telltale-dashboard-widgets' ); ?></h1>
			<nav class="nav-tab-wrapper">
				<a class="nav-tab<?php echo 'php' === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( 'php' ) ); ?>"><?php esc_html_e( 'PHP information', 'telltale-dashboard-widgets' ); ?></a>
				<a class="nav-tab<?php echo 'db' === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( 'db' ) ); ?>"><?php esc_html_e( 'Database variables', 'telltale-dashboard-widgets' ); ?></a>
			</nav>
			<p class="search-box" style="float:none;margin:12px 0">
				<label for="advdw-info-filter"><?php esc_html_e( 'Filter', 'telltale-dashboard-widgets' ); ?></label>
				<input type="search" id="advdw-info-filter" class="regular-text" autocomplete="off">
			</p>
			<?php
			if ( 'db' === $tab ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only, admin-only.
				$rows = $wpdb->get_results( 'SHOW VARIABLES', ARRAY_N );
				self::render_table( __( 'Variables', 'telltale-dashboard-widgets' ), array_map( function ( $row ) { return array( $row[0], $row[1], null ); }, (array) $rows ) ); // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration
			} else {
				foreach ( self::php_info() as $section => $rows ) {
					$list = array();
					foreach ( $rows as $name => $values ) {
						$list[] = array( $name, $values[0], $values[1] );
					}
					self::render_table( $section, $list );
				}
			}
			?>
			<script>
			( function () {
				var input = document.getElementById( 'advdw-info-filter' );
				input.addEventListener( 'input', function () {
					var q = input.value.toLowerCase();
					document.querySelectorAll( '.advdw-info-table' ).forEach( function ( table ) {
						var shown = 0;
						table.querySelectorAll( 'tbody tr' ).forEach( function ( row ) {
							var match = ! q || row.textContent.toLowerCase().indexOf( q ) !== -1;
							row.hidden = ! match;
							shown += match ? 1 : 0;
						} );
						table.hidden = ! shown;
						if ( table.previousElementSibling && 'H2' === table.previousElementSibling.tagName ) {
							table.previousElementSibling.hidden = ! shown;
						}
					} );
				} );
			} )();
			</script>
		</div>
		<?php
	}

	private static function render_table( $title, $rows ) {
		if ( ! $rows ) {
			return;
		}
		$master = count( array_filter( array_column( $rows, 2 ), 'is_string' ) ) > 0;
		?>
		<h2><?php echo esc_html( $title ); ?></h2>
		<table class="widefat striped advdw-info-table" style="margin-bottom:24px">
			<thead><tr>
				<th style="width:30%"><?php esc_html_e( 'Name', 'telltale-dashboard-widgets' ); ?></th>
				<th><?php echo $master ? esc_html__( 'Local value', 'telltale-dashboard-widgets' ) : esc_html__( 'Value', 'telltale-dashboard-widgets' ); ?></th>
				<?php if ( $master ) : ?>
					<th><?php esc_html_e( 'Master value', 'telltale-dashboard-widgets' ); ?></th>
				<?php endif; ?>
			</tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><code><?php echo esc_html( $row[0] ); ?></code></td>
						<td style="word-break:break-all"><?php echo esc_html( $row[1] ); ?></td>
						<?php if ( $master ) : ?>
							<td style="word-break:break-all"><?php echo esc_html( (string) $row[2] ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
