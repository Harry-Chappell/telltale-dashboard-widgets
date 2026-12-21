<?php
/**
 * Error log discovery, parsing, and the Tools → Error Log viewer.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Error_Log {

	const PAGE = 'advdw-error-log';

	/** Where the log ended when someone last clicked Clear: path, byte offset and time. */
	const CLEARED_OPTION = 'advdw_error_log_cleared';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
		add_action( 'admin_post_advdw_download_log', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_advdw_clear_log', array( __CLASS__, 'handle_clear' ) );
	}

	/* ------------------------------------------------------------------
	 * Clearing: never writes to the log. It remembers where the log ended,
	 * and only entries written after that point are shown and counted.
	 * ------------------------------------------------------------------ */

	/**
	 * The current clear point, if it still applies to the current log.
	 *
	 * @return array|null { offset, time } or null when nothing is hidden.
	 */
	public static function cleared( $path = null ) {
		$path    = null === $path ? self::path() : $path;
		$markers = self::markers();
		$marker  = $path && isset( $markers[ md5( $path ) ] ) ? $markers[ md5( $path ) ] : null;
		if ( ! $marker ) {
			return null;
		}
		// A smaller file means the log was emptied or rotated since, so everything in it is new.
		if ( (int) @filesize( $path ) < (int) $marker['offset'] ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return null;
		}
		return array(
			'offset' => (int) $marker['offset'],
			'time'   => (int) $marker['time'],
		);
	}

	/** @return array md5( path ) => { path, offset, time }. Reads the 1.2 single-log format too. */
	private static function markers() {
		$saved = get_option( self::CLEARED_OPTION );
		if ( ! is_array( $saved ) ) {
			return array();
		}
		if ( isset( $saved['path'] ) ) {
			return array( md5( $saved['path'] ) => $saved );
		}
		return $saved;
	}

	/**
	 * @param bool $restore True for the link that shows everything again.
	 * @return string
	 */
	public static function clear_url( $restore = false ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=advdw_clear_log&source=' . self::selected() . ( $restore ? '&restore=1' : '' ) ), 'advdw_clear_log' );
	}

	public static function handle_clear() {
		if ( ! current_user_can( advdw_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ), 403 );
		}
		check_admin_referer( 'advdw_clear_log' );

		self::select_from_request();
		$path    = self::path();
		$markers = self::markers();
		if ( $path ) {
			if ( isset( $_GET['restore'] ) ) {
				unset( $markers[ md5( $path ) ] );
			} else {
				clearstatcache( true, $path );
				$markers[ md5( $path ) ] = array(
					'path'   => $path,
					'offset' => (int) filesize( $path ),
					'time'   => time(),
				);
			}
		}
		if ( $markers ) {
			update_option( self::CLEARED_OPTION, $markers, false );
		} else {
			delete_option( self::CLEARED_OPTION );
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? remove_query_arg( 'advdw_log', $back ) : self::page_url() );
		exit;
	}

	/** One line under the log's buttons, saying what's hidden and how to bring it back. */
	public static function render_cleared_note() {
		$cleared = self::cleared();
		if ( ! $cleared ) {
			return;
		}
		?>
		<p class="advdw-item-meta advdw-log-cleared">
			<?php
			/* translators: %s: human time diff, e.g. "2 hours" */
			printf( esc_html__( 'Cleared %s ago. Only entries written since then are shown; the log file itself is unchanged.', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $cleared['time'] ) ) );
			?>
			<a href="<?php echo esc_url( self::clear_url( true ) ); ?>"><?php esc_html_e( 'Show everything', 'telltale-dashboard-widgets' ); ?></a>
		</p>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Discovery & reading
	 * ------------------------------------------------------------------ */

	/** The log being shown: a key from sources(). Empty means the first one. */
	private static $source = '';

	/**
	 * Every readable log, keyed by where it comes from: 'php' for the log
	 * PHP writes to (error_log in php.ini, which WordPress points at
	 * debug.log when WP_DEBUG_LOG is on) and 'wp' for WordPress's debug.log
	 * when that's a different file. The same file is only listed once.
	 *
	 * @return array key => path
	 */
	public static function sources() {
		$candidates = array();

		$ini = ini_get( 'error_log' );
		if ( $ini && 'syslog' !== $ini ) {
			$candidates['php'] = $ini;
		}
		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && ! in_array( strtolower( WP_DEBUG_LOG ), array( 'true', 'false', '1', '0', '' ), true ) ) {
			$candidates['wp'] = WP_DEBUG_LOG;
		} else {
			$candidates['wp'] = WP_CONTENT_DIR . '/debug.log';
		}

		$found = array();
		$real  = array();
		foreach ( $candidates as $key => $candidate ) {
			if ( @is_file( $candidate ) && @is_readable( $candidate ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$resolved = realpath( $candidate );
				if ( $resolved && in_array( $resolved, $real, true ) ) {
					continue;
				}
				$real[]        = $resolved;
				$found[ $key ] = $candidate;
			}
		}

		$filtered = apply_filters( 'advdw_error_log_path', $found ? reset( $found ) : '' );
		if ( $filtered && ( ! $found || reset( $found ) !== $filtered ) ) {
			// A path set by filter replaces the first log found.
			$first           = $found ? key( $found ) : 'php';
			$found[ $first ] = $filtered;
		}
		return (array) apply_filters( 'advdw_error_log_sources', array_filter( $found ) );
	}

	/** @return array key => label */
	public static function source_labels() {
		return array(
			'php' => __( 'PHP error log', 'telltale-dashboard-widgets' ),
			'wp'  => __( 'WordPress debug.log', 'telltale-dashboard-widgets' ),
		);
	}

	/**
	 * Choose which log path(), info(), tail() and the URLs use.
	 *
	 * @param string $source Key from sources().
	 */
	public static function select( $source ) {
		self::$source = isset( self::sources()[ $source ] ) ? $source : '';
	}

	/** @return string The selected source key. */
	public static function selected() {
		$sources = self::sources();
		return self::$source && isset( $sources[ self::$source ] ) ? self::$source : (string) key( $sources );
	}

	private static function select_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which log to show; actions check their own nonce.
		self::select( isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '' );
	}

	/**
	 * Path of the selected log.
	 *
	 * @return string Empty string if no readable log exists.
	 */
	public static function path() {
		$sources = self::sources();
		if ( self::$source && isset( $sources[ self::$source ] ) ) {
			return $sources[ self::$source ];
		}
		return $sources ? (string) reset( $sources ) : '';
	}

	public static function info() {
		$path = self::path();
		if ( ! $path ) {
			return null;
		}

		return array(
			'path'     => $path,
			'size'     => (int) filesize( $path ),
			'modified' => (int) filemtime( $path ),
			'url'      => self::public_url( $path ),
		);
	}

	/**
	 * If the log lives inside the web root, the URL it would be served from.
	 *
	 * @param string $path Log path.
	 * @return string
	 */
	public static function public_url( $path ) {
		$real = realpath( $path );
		if ( ! $real ) {
			return '';
		}
		$real = wp_normalize_path( $real );
		// The content folder can live outside the WordPress folder (WP_CONTENT_DIR /
		// WP_CONTENT_URL), so check it first, then the WordPress folder itself.
		$roots = array(
			array( WP_CONTENT_DIR, content_url( '/' ) ),
			array( ABSPATH, site_url( '/' ) ),
		);
		foreach ( $roots as $root ) {
			$dir = realpath( $root[0] );
			if ( ! $dir ) {
				continue;
			}
			$dir = trailingslashit( wp_normalize_path( $dir ) );
			if ( 0 === strpos( $real, $dir ) ) {
				return trailingslashit( $root[1] ) . ltrim( substr( $real, strlen( $dir ) ), '/' );
			}
		}
		return '';
	}

	/**
	 * Reads the last $bytes of a log, starting at a line boundary.
	 *
	 * @param int         $bytes        Max bytes.
	 * @param string|null $path         Log path (default: the selected log).
	 * @param bool        $after_clear  Skip what was there when someone clicked Clear.
	 * @return string
	 */
	public static function tail( $bytes = 262144, $path = null, $after_clear = true ) {
		$path = null === $path ? self::path() : $path;
		if ( ! $path ) {
			return '';
		}

		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return '';
		}

		$size    = filesize( $path );
		$cleared = $after_clear ? self::cleared( $path ) : null;
		$from    = $cleared ? $cleared['offset'] : 0;
		if ( $size - $from > $bytes ) {
			fseek( $handle, -$bytes, SEEK_END );
			fgets( $handle ); // Discard the partial first line.
		} elseif ( $from ) {
			fseek( $handle, $from ); // The clear point is always at the end of a line.
		}

		$data = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		return (string) $data;
	}

	/**
	 * Reads part of a log, ending at the last complete line.
	 *
	 * @param string $path   Log path.
	 * @param int    $offset Start byte.
	 * @param int    $length Max bytes.
	 * @return string
	 */
	public static function read_range( $path, $offset, $length ) {
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return '';
		}
		fseek( $handle, max( 0, (int) $offset ) );
		$data = (string) fread( $handle, max( 1, (int) $length ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $data;
	}

	/**
	 * Parses log text into entries (multi-line stack traces are kept together).
	 *
	 * @param string $raw Log text.
	 * @return array Oldest first.
	 */
	public static function parse( $raw ) {
		$entries = array();
		$current = null;

		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}

			if ( preg_match( '/^\[(\d{1,2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2}(?: [^\]]+)?)\]\s?(.*)$/', $line, $m ) ) {
				if ( $current ) {
					$entries[] = $current;
				}
				$message = $m[2];
				$current = array(
					'time'    => strtotime( $m[1] ),
					'raw'     => $m[1],
					'level'   => self::classify( $message ),
					'message' => $message,
					'detail'  => '',
				);
			} elseif ( $current ) {
				$current['detail'] .= $line . "\n";
			} else {
				$current = array(
					'time'    => 0,
					'raw'     => '',
					'level'   => self::classify( $line ),
					'message' => $line,
					'detail'  => '',
				);
			}
		}

		if ( $current ) {
			$entries[] = $current;
		}

		return $entries;
	}

	public static function classify( $message ) {
		if ( preg_match( '/^PHP (Fatal error|Parse error|Recoverable fatal error|Catchable fatal error)/i', $message ) ) {
			return 'fatal';
		}
		if ( preg_match( '/^PHP (Warning|User Warning)/i', $message ) ) {
			return 'warning';
		}
		if ( preg_match( '/^PHP (Deprecated|User Deprecated)/i', $message ) ) {
			return 'deprecated';
		}
		if ( preg_match( '/^PHP (Notice|User Notice|Strict Standards)/i', $message ) ) {
			return 'notice';
		}
		if ( 0 === stripos( $message, 'WordPress database error' ) ) {
			return 'database';
		}
		return 'other';
	}

	public static function levels() {
		return array(
			'fatal'      => __( 'Fatal', 'telltale-dashboard-widgets' ),
			'warning'    => __( 'Warning', 'telltale-dashboard-widgets' ),
			'notice'     => __( 'Notice', 'telltale-dashboard-widgets' ),
			'deprecated' => __( 'Deprecated', 'telltale-dashboard-widgets' ),
			'database'   => __( 'Database', 'telltale-dashboard-widgets' ),
			'other'      => __( 'Other', 'telltale-dashboard-widgets' ),
		);
	}

	/**
	 * Summary for the dashboard widget: counts plus the most recent unique messages.
	 *
	 * @param int $limit Max unique messages.
	 * @return array
	 */
	public static function summary( $limit = 8 ) {
		static $cache = array();
		$ckey = self::path() . '|' . $limit;
		if ( isset( $cache[ $ckey ] ) ) {
			return $cache[ $ckey ];
		}

		$entries = self::parse( self::tail( 512 * KB_IN_BYTES ) );
		$counts  = array_fill_keys( array_keys( self::levels() ), 0 );
		$day     = 0;
		$fatal   = 0;
		$groups  = array();
		$cutoff  = time() - DAY_IN_SECONDS;

		foreach ( $entries as $entry ) {
			++$counts[ $entry['level'] ];
			if ( $entry['time'] >= $cutoff ) {
				++$day;
			}
			if ( 'fatal' === $entry['level'] && $entry['time'] > $fatal ) {
				$fatal = (int) $entry['time'];
			}

			$key = md5( $entry['message'] );
			if ( isset( $groups[ $key ] ) ) {
				++$groups[ $key ]['count'];
				$groups[ $key ]['time']   = $entry['time'];
				$groups[ $key ]['detail'] = $entry['detail'];
			} else {
				$groups[ $key ] = $entry + array( 'count' => 1 );
			}
		}

		uasort(
			$groups,
			function ( $a, $b ) {
				return $b['time'] - $a['time'];
			}
		);

		$cache[ $ckey ] = array(
			'total'  => count( $entries ),
			'day'    => $day,
			'counts' => $counts,
			'last_fatal' => $fatal,
			'recent' => array_slice( array_values( $groups ), 0, $limit ),
		);

		return $cache[ $ckey ];
	}

	/**
	 * Is the log downloadable by anyone over HTTP?
	 *
	 * Asks for the first bytes of the log's public URL, following redirects,
	 * and only reports it as exposed when the response really contains the
	 * start of the log. Answers that prove nothing (a blocked method, a server
	 * error, a redirect loop) are reported as unknown, never as safe. Results
	 * are cached for 6 hours, unknown results for 1 hour.
	 *
	 * @param bool $force Skip cache.
	 * @return bool|null Null when it can't be determined.
	 */
	public static function is_exposed( $force = false ) {
		$info = self::info();
		if ( ! $info || ! $info['url'] ) {
			return false;
		}

		$key    = 'advdw_log_exposed_' . md5( $info['url'] );
		$cached = get_site_transient( $key );
		if ( ! $force && false !== $cached ) {
			return 'unknown' === $cached ? null : ( 'yes' === $cached );
		}

		$result = self::check_exposure( $info['path'], $info['url'] );
		set_site_transient( $key, $result, 'unknown' === $result ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS );

		return 'unknown' === $result ? null : ( 'yes' === $result );
	}

	/**
	 * @param string $path Log path.
	 * @param string $url  Public URL the log would be served from.
	 * @return string 'yes', 'no' or 'unknown'.
	 */
	private static function check_exposure( $path, $url ) {
		$sample = '';
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( $handle ) {
			$sample = (string) fread( $handle, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 3,
				'sslverify'           => false, // The site's own address; local and staging sites often use self-signed certificates.
				'limit_response_size' => 4096,
				'headers'             => array( 'Range' => 'bytes=0-511' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return 'unknown';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $code || 206 === $code ) {
			if ( '' === $sample ) {
				// Nothing to compare against: the file was served, so treat it as readable.
				return 'yes';
			}
			$body = (string) wp_remote_retrieve_body( $response );
			$len  = min( strlen( $sample ), strlen( $body ), 512 );
			// A 200 for some other page (a login screen or the home page after a redirect) is not the log.
			return $len > 0 && substr( $body, 0, $len ) === substr( $sample, 0, $len ) ? 'yes' : 'no';
		}

		// Access refused or nothing there.
		if ( in_array( $code, array( 401, 403, 404, 410 ), true ) ) {
			return 'no';
		}

		// Anything else (unfollowed redirects, 405, 429, 5xx...) proves nothing either way.
		return 'unknown';
	}

	/* ------------------------------------------------------------------
	 * URLs
	 * ------------------------------------------------------------------ */

	public static function page_url( $args = array() ) {
		$base = array( 'page' => self::PAGE );
		if ( count( self::sources() ) > 1 ) {
			$base['source'] = self::selected();
		}
		return add_query_arg( array_merge( $base, $args ), admin_url( 'tools.php' ) );
	}

	public static function download_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=advdw_download_log&source=' . self::selected() ), 'advdw_download_log' );
	}

	/* ------------------------------------------------------------------
	 * Tools → Error Log page
	 * ------------------------------------------------------------------ */

	public static function register_page() {
		add_management_page(
			__( 'Error Log', 'telltale-dashboard-widgets' ),
			__( 'Error Log', 'telltale-dashboard-widgets' ),
			advdw_capability(),
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function download() {
		if ( ! current_user_can( advdw_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ), 403 );
		}
		check_admin_referer( 'advdw_download_log' );

		self::select_from_request();
		$path = self::path();
		if ( ! $path ) {
			wp_die( esc_html__( 'No error log was found.', 'telltale-dashboard-widgets' ), 404 );
		}

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . basename( $path ) ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function render_page() {
		self::select_from_request();
		$info   = self::info();
		$levels = self::levels();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view filters.
		$level = isset( $_GET['level'] ) ? sanitize_key( $_GET['level'] ) : '';
		$view  = isset( $_GET['view'] ) && 'raw' === $_GET['view'] ? 'raw' : 'entries';
		$limit = isset( $_GET['limit'] ) ? min( 2000, max( 50, absint( $_GET['limit'] ) ) ) : 200;
		// phpcs:enable
		?>
		<div class="wrap advdw-log-page">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Error Log', 'telltale-dashboard-widgets' ); ?></h1>
			<?php if ( $info ) : ?>
				<a href="<?php echo esc_url( self::download_url() ); ?>" class="page-title-action"><?php esc_html_e( 'Download', 'telltale-dashboard-widgets' ); ?></a>
				<a href="<?php echo esc_url( self::clear_url() ); ?>" class="page-title-action" title="<?php esc_attr_e( 'Hide everything logged so far. The log file itself is not changed.', 'telltale-dashboard-widgets' ); ?>"><?php esc_html_e( 'Clear', 'telltale-dashboard-widgets' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php if ( count( self::sources() ) > 1 ) : ?>
				<nav class="nav-tab-wrapper advdw-log-sources">
					<?php foreach ( self::sources() as $key => $source_path ) : ?>
						<a class="nav-tab<?php echo self::selected() === $key ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE, 'source' => $key ), admin_url( 'tools.php' ) ) ); ?>"><?php echo esc_html( self::source_labels()[ $key ] ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
			<?php self::render_cleared_note(); ?>

			<?php if ( ! $info ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'No readable error log was found. Enable logging by adding the following to wp-config.php:', 'telltale-dashboard-widgets' ); ?>
				</p><p><code>define( 'WP_DEBUG', true );</code><br><code>define( 'WP_DEBUG_LOG', true );</code><br><code>define( 'WP_DEBUG_DISPLAY', false );</code></p></div>
				</div>
				<?php
				return;
			endif;
			?>

			<p class="advdw-log-meta">
				<code><?php echo esc_html( $info['path'] ); ?></code>
				&middot; <?php echo esc_html( size_format( $info['size'], 1 ) ); ?>
				&middot;
				<?php
				/* translators: %s: human time diff */
				printf( esc_html__( 'last written %s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $info['modified'] ) ) );
				?>
			</p>

			<?php if ( self::is_exposed() ) : ?>
				<div class="notice notice-error inline"><p>
					<strong><?php esc_html_e( 'This log file is publicly accessible:', 'telltale-dashboard-widgets' ); ?></strong>
					<a href="<?php echo esc_url( $info['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $info['url'] ); ?></a>.
					<?php esc_html_e( 'Anyone can read it. Move it outside the web root by setting WP_DEBUG_LOG to a path, or block access in your server config.', 'telltale-dashboard-widgets' ); ?>
				</p></div>
			<?php endif; ?>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( self::page_url( array( 'limit' => $limit ) ) ); ?>" class="<?php echo 'entries' === $view && ! $level ? 'current' : ''; ?>"><?php esc_html_e( 'All entries', 'telltale-dashboard-widgets' ); ?></a> |</li>
				<?php foreach ( $levels as $key => $label ) : ?>
					<li><a href="<?php echo esc_url( self::page_url( array( 'level' => $key, 'limit' => $limit ) ) ); ?>" class="<?php echo $level === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a> |</li>
				<?php endforeach; ?>
				<li><a href="<?php echo esc_url( self::page_url( array( 'view' => 'raw' ) ) ); ?>" class="<?php echo 'raw' === $view ? 'current' : ''; ?>"><?php esc_html_e( 'Raw', 'telltale-dashboard-widgets' ); ?></a></li>
			</ul>

			<div class="tablenav top">
				<form method="get" class="alignleft actions">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<?php if ( $level ) : ?>
						<input type="hidden" name="level" value="<?php echo esc_attr( $level ); ?>">
					<?php endif; ?>
					<?php if ( 'raw' === $view ) : ?>
						<input type="hidden" name="view" value="raw">
					<?php endif; ?>
					<label for="advdw-limit" class="screen-reader-text"><?php esc_html_e( 'Entries to show', 'telltale-dashboard-widgets' ); ?></label>
					<select name="limit" id="advdw-limit">
						<?php foreach ( array( 50, 200, 500, 1000, 2000 ) as $option ) : ?>
							<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $limit, $option ); ?>>
								<?php
								/* translators: %s: number */
								printf( esc_html__( 'Last %s', 'telltale-dashboard-widgets' ), esc_html( number_format_i18n( $option ) ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Apply', 'telltale-dashboard-widgets' ), '', '', false ); ?>
				</form>
				<br class="clear">
			</div>

			<?php
			if ( 'raw' === $view ) :
				$raw   = self::tail( 2 * MB_IN_BYTES );
				$lines = preg_split( '/\r\n|\r|\n/', rtrim( $raw ) );
				$lines = array_slice( $lines, -$limit );
				?>
				<textarea class="large-text code advdw-raw-log" rows="30" readonly><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea>
				<?php
			else :
				$entries = array_reverse( self::parse( self::tail( 2 * MB_IN_BYTES ) ) );
				if ( $level ) {
					$entries = wp_list_filter( $entries, array( 'level' => $level ) );
				}
				$entries = array_slice( $entries, 0, $limit );
				?>
				<table class="widefat striped advdw-log-table">
					<thead>
						<tr>
							<th scope="col" class="column-time"><?php esc_html_e( 'Time', 'telltale-dashboard-widgets' ); ?></th>
							<th scope="col" class="column-level"><?php esc_html_e( 'Type', 'telltale-dashboard-widgets' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'telltale-dashboard-widgets' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $entries ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'No matching entries. 🎉', 'telltale-dashboard-widgets' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $entries as $entry ) : ?>
							<tr>
								<td class="column-time">
									<?php if ( $entry['time'] ) : ?>
										<span title="<?php echo esc_attr( $entry['raw'] ); ?>">
											<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $entry['time'] ) ); ?>
										</span>
									<?php endif; ?>
								</td>
								<td class="column-level"><span class="advdw-level advdw-level-<?php echo esc_attr( $entry['level'] ); ?>"><?php echo esc_html( $levels[ $entry['level'] ] ); ?></span></td>
								<td>
									<code class="advdw-log-message"><?php echo esc_html( $entry['message'] ); ?></code>
									<?php if ( $entry['detail'] ) : ?>
										<details><summary><?php esc_html_e( 'Stack trace', 'telltale-dashboard-widgets' ); ?></summary><pre><?php echo esc_html( $entry['detail'] ); ?></pre></details>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
