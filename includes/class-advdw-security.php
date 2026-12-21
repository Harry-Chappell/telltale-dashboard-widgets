<?php
/**
 * Security overview: checks and recommendations only. Nothing here changes
 * the site; each check says what to look at and where to find help.
 *
 * Quick checks run in PHP. Checks that request the site's own pages
 * (headers, user listing, folder listing, XML-RPC) run in the background
 * and are cached for 12 hours; the core file check runs when asked and is
 * cached for a day.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Security {

	const REMOTE_CACHE    = 'advdw_security_remote';
	const CHECKSUMS_CACHE = 'advdw_core_checksums';

	/** Security plugins: folder => name. */
	const SECURITY_PLUGINS = array(
		'wordfence'                          => 'Wordfence',
		'better-wp-security'                 => 'Solid Security',
		'ithemes-security-pro'               => 'Solid Security Pro',
		'sucuri-scanner'                     => 'Sucuri Security',
		'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
		'jetpack-protect'                    => 'Jetpack Protect',
		'malcare-security'                   => 'MalCare',
		'patchstack'                         => 'Patchstack',
		'wp-cerber'                          => 'WP Cerber',
		'wp-simple-firewall'                 => 'Shield Security',
		'defender-security'                  => 'Defender',
		'secupress'                          => 'SecuPress',
		'ninjafirewall'                      => 'NinjaFirewall',
		'bulletproof-security'               => 'BulletProof Security',
		'security-ninja'                     => 'Security Ninja',
	);

	/** Plugins that limit login attempts (security suites included). */
	const LOGIN_PLUGINS = array( 'limit-login-attempts-reloaded', 'loginizer', 'wps-limit-login', 'login-lockdown', 'wordfence', 'better-wp-security', 'ithemes-security-pro', 'all-in-one-wp-security-and-firewall', 'wp-cerber', 'wp-simple-firewall', 'defender-security', 'secupress', 'jetpack', 'jetpack-protect', 'malcare-security' );

	/** Plugins that add two-factor authentication. */
	const TWO_FACTOR_PLUGINS = array(
		'two-factor'                          => 'Two-Factor',
		'wp-2fa'                              => 'WP 2FA',
		'two-factor-authentication'           => 'Two Factor Authentication',
		'google-authenticator'                => 'Google Authenticator',
		'miniorange-2-factor-authentication'  => 'miniOrange 2FA',
		'wordfence'                           => 'Wordfence',
		'better-wp-security'                  => 'Solid Security',
		'wp-simple-firewall'                  => 'Shield Security',
		'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
	);

	/** @return string[] Folders of the active plugins. */
	private static function active_folders() {
		$folders = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$folders[] = false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
		}
		if ( is_multisite() ) {
			foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $file ) {
				$folders[] = false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
			}
		}
		return array_unique( $folders );
	}

	private static function plugin_link( $slug, $name ) {
		return array( 'https://wordpress.org/plugins/' . $slug . '/', $name );
	}

	/**
	 * @param string $group  Group key.
	 * @param string $label  What's checked.
	 * @param string $status good, recommended, critical or info.
	 * @param string $value  Short result.
	 * @param string $advice What to do (shown when expanded).
	 * @param array  $links  [ url, text ] pairs.
	 * @return array
	 */
	private static function check( $group, $label, $status, $value, $advice = '', $links = array() ) {
		return compact( 'group', 'label', 'status', 'value', 'advice', 'links' );
	}

	/**
	 * The checks that don't need a network request.
	 *
	 * @return array
	 */
	public static function checks() {
		static $checks = null;
		if ( null !== $checks ) {
			return $checks;
		}
		$checks = array();
		$active = self::active_folders();

		// Security plugin.
		$security = array_values( array_intersect_key( self::SECURITY_PLUGINS, array_flip( $active ) ) );
		$checks[] = $security
			? self::check( 'logins', __( 'Security plugin', 'telltale-dashboard-widgets' ), 'good', implode( ', ', $security ) )
			: self::check(
				'logins',
				__( 'Security plugin', 'telltale-dashboard-widgets' ),
				'recommended',
				__( 'None found', 'telltale-dashboard-widgets' ),
				__( 'A security plugin adds a firewall, malware scanning and login protection. Most hosts don\'t provide these. Pick one; running two at once often causes problems.', 'telltale-dashboard-widgets' ),
				array( self::plugin_link( 'wordfence', 'Wordfence' ), self::plugin_link( 'better-wp-security', 'Solid Security' ), self::plugin_link( 'jetpack-protect', 'Jetpack Protect' ) )
			);

		// Login attempts.
		$limits   = array_intersect( self::LOGIN_PLUGINS, $active );
		$checks[] = $limits
			? self::check( 'logins', __( 'Login attempt limits', 'telltale-dashboard-widgets' ), 'good', __( 'Handled by a plugin', 'telltale-dashboard-widgets' ) )
			: self::check(
				'logins',
				__( 'Login attempt limits', 'telltale-dashboard-widgets' ),
				'recommended',
				__( 'Not limited', 'telltale-dashboard-widgets' ),
				__( 'WordPress lets anyone try passwords as often as they like. Limiting failed attempts stops most password-guessing attacks.', 'telltale-dashboard-widgets' ),
				array( self::plugin_link( 'limit-login-attempts-reloaded', 'Limit Login Attempts Reloaded' ), self::plugin_link( 'loginizer', 'Loginizer' ) )
			);

		// Two-factor.
		$two_factor = array_values( array_intersect_key( self::TWO_FACTOR_PLUGINS, array_flip( $active ) ) );
		if ( $two_factor ) {
			$value   = implode( ', ', $two_factor );
			$status  = 'good';
			$missing = self::admins_without_two_factor();
			if ( null !== $missing && $missing ) {
				$status = 'recommended';
				/* translators: 1: plugin name, 2: count */
				$value = sprintf( _n( '%1$s · %2$s administrator hasn\'t set it up', '%1$s · %2$s administrators haven\'t set it up', $missing, 'telltale-dashboard-widgets' ), $value, number_format_i18n( $missing ) );
			}
			$checks[] = self::check( 'logins', __( 'Two-factor authentication', 'telltale-dashboard-widgets' ), $status, $value, $missing ? __( 'Ask each administrator to turn it on in their profile.', 'telltale-dashboard-widgets' ) : '' );
		} else {
			$checks[] = self::check(
				'logins',
				__( 'Two-factor authentication', 'telltale-dashboard-widgets' ),
				'recommended',
				__( 'Not available', 'telltale-dashboard-widgets' ),
				__( 'A second step at login, such as a code from an app or a passkey, keeps accounts safe even if a password leaks. The free Two-Factor plugin is maintained by WordPress contributors, and supports passkeys with an add-on.', 'telltale-dashboard-widgets' ),
				array( self::plugin_link( 'two-factor', 'Two-Factor' ), self::plugin_link( 'two-factor-provider-webauthn', __( 'Passkey add-on', 'telltale-dashboard-widgets' ) ) )
			);
		}

		// Administrators.
		$admins   = get_users( array( 'role' => 'administrator', 'fields' => array( 'user_login' ) ) );
		$logins   = wp_list_pluck( $admins, 'user_login' );
		$checks[] = in_array( 'admin', $logins, true )
			? self::check( 'logins', __( 'Account named "admin"', 'telltale-dashboard-widgets' ), 'recommended', __( 'Exists', 'telltale-dashboard-widgets' ), __( '"admin" is the first username attackers try. Create a new administrator with a different name, log in as it, then delete "admin" and give its content to the new account.', 'telltale-dashboard-widgets' ), array( array( admin_url( 'users.php?role=administrator' ), __( 'Administrators', 'telltale-dashboard-widgets' ) ) ) )
			: self::check( 'logins', __( 'Account named "admin"', 'telltale-dashboard-widgets' ), 'good', __( 'None', 'telltale-dashboard-widgets' ) );
		$count    = count( $logins );
		$checks[] = self::check(
			'logins',
			__( 'Administrators', 'telltale-dashboard-widgets' ),
			$count > 3 ? 'recommended' : 'good',
			number_format_i18n( $count ),
			$count > 3 ? __( 'Every administrator account is a way in. Check they\'re all still needed, and give people the lowest role that lets them do their job.', 'telltale-dashboard-widgets' ) : '',
			array( array( admin_url( 'users.php?role=administrator' ), __( 'Administrators', 'telltale-dashboard-widgets' ) ) )
		);

		// Registration.
		$role = get_option( 'default_role' );
		if ( get_option( 'users_can_register' ) ) {
			$risky    = in_array( $role, array( 'administrator', 'editor', 'author', 'shop_manager' ), true );
			$checks[] = self::check(
				'logins',
				__( 'Anyone can register', 'telltale-dashboard-widgets' ),
				'administrator' === $role ? 'critical' : ( $risky ? 'recommended' : 'info' ),
				/* translators: %s: role name */
				sprintf( __( 'New users get the %s role', 'telltale-dashboard-widgets' ), translate_user_role( ucfirst( (string) $role ) ) ),
				$risky ? __( 'Anyone who signs up gets this role straight away. Unless that\'s intended, change "New User Default Role" to Subscriber.', 'telltale-dashboard-widgets' ) : '',
				array( array( admin_url( 'options-general.php' ), __( 'General settings', 'telltale-dashboard-widgets' ) ) )
			);
		}

		// Configuration.
		$https    = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$checks[] = $https
			? self::check( 'config', __( 'HTTPS', 'telltale-dashboard-widgets' ), 'good', __( 'The site uses HTTPS', 'telltale-dashboard-widgets' ) )
			: self::check( 'config', __( 'HTTPS', 'telltale-dashboard-widgets' ), wp_get_environment_type() === 'production' ? 'critical' : 'info', __( 'Not used', 'telltale-dashboard-widgets' ), __( 'Without HTTPS, passwords and cookies cross the internet unencrypted. Most hosts provide a free certificate; once it\'s installed, change the site address in Settings → General to https://.', 'telltale-dashboard-widgets' ), array( array( 'https://wordpress.org/documentation/article/https-for-wordpress/', __( 'HTTPS for WordPress', 'telltale-dashboard-widgets' ) ) ) );

		$file_edit = ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) && ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		$checks[]  = $file_edit
			? self::check( 'config', __( 'Theme and plugin file editor', 'telltale-dashboard-widgets' ), 'recommended', __( 'On', 'telltale-dashboard-widgets' ), __( 'Anyone who gets into an administrator account can use the editor to add code to the site. Turn it off by adding define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php.', 'telltale-dashboard-widgets' ), array( array( 'https://developer.wordpress.org/advanced-administration/security/hardening/#disable-file-editing', __( 'Hardening guide', 'telltale-dashboard-widgets' ) ) ) )
			: self::check( 'config', __( 'Theme and plugin file editor', 'telltale-dashboard-widgets' ), 'good', __( 'Off', 'telltale-dashboard-widgets' ) );

		$debug    = ADVDW_Data::debug();
		$shows    = ( $debug['WP_DEBUG'] && $debug['WP_DEBUG_DISPLAY'] ) || $debug['display_errors'];
		$checks[] = $shows
			? self::check( 'config', __( 'Errors shown on pages', 'telltale-dashboard-widgets' ), 'production' === $debug['environment'] ? 'critical' : 'info', __( 'Yes', 'telltale-dashboard-widgets' ), __( 'PHP errors on the page can reveal file paths and code to visitors. On a live site, set WP_DEBUG_DISPLAY to false in wp-config.php and turn off display_errors.', 'telltale-dashboard-widgets' ) )
			: self::check( 'config', __( 'Errors shown on pages', 'telltale-dashboard-widgets' ), 'good', __( 'No', 'telltale-dashboard-widgets' ) );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reads WordPress core's own filter to see whether XML-RPC is on.
		$xmlrpc   = (bool) apply_filters( 'xmlrpc_enabled', true );
		$jetpack  = in_array( 'jetpack', $active, true );
		$checks[] = $xmlrpc
			? self::check( 'config', __( 'XML-RPC', 'telltale-dashboard-widgets' ), $jetpack ? 'info' : 'recommended', $jetpack ? __( 'On (Jetpack uses it)', 'telltale-dashboard-widgets' ) : __( 'On', 'telltale-dashboard-widgets' ), $jetpack ? '' : __( 'XML-RPC is an old way for apps to post to WordPress. Few sites still need it, and attackers use it to guess passwords quickly. Most security plugins can turn it off.', 'telltale-dashboard-widgets' ) )
			: self::check( 'config', __( 'XML-RPC', 'telltale-dashboard-widgets' ), 'good', __( 'Off', 'telltale-dashboard-widgets' ) );

		global $wpdb;
		if ( 'wp_' === $wpdb->base_prefix ) {
			$checks[] = self::check( 'config', __( 'Database table prefix', 'telltale-dashboard-widgets' ), 'info', 'wp_', __( 'The default prefix makes some automated attacks slightly easier. It\'s a small risk, and changing it on an existing site is fiddly, so only change it if you\'re rebuilding the site.', 'telltale-dashboard-widgets' ) );
		}

		// Files.
		$leftovers = array();
		foreach ( array( 'wp-config.php.bak', 'wp-config.bak', 'wp-config.php~', 'wp-config.old', 'wp-config.php.old', 'wp-config.php.save', 'wp-config.txt', '.env', 'backup.zip', 'backup.sql', 'database.sql', 'dump.sql' ) as $name ) {
			if ( @is_file( ABSPATH . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$leftovers[] = $name;
			}
		}
		$checks[] = $leftovers
			? self::check( 'files', __( 'Backup and config copies', 'telltale-dashboard-widgets' ), 'critical', implode( ', ', $leftovers ), __( 'These files are in the site\'s main folder, where anyone may be able to download them. They can contain your database password. Move them somewhere private or delete them.', 'telltale-dashboard-widgets' ) )
			: self::check( 'files', __( 'Backup and config copies', 'telltale-dashboard-widgets' ), 'good', __( 'None in the main folder', 'telltale-dashboard-widgets' ) );

		$exposed = ADVDW_Error_Log::info() ? ADVDW_Error_Log::is_exposed() : false;
		if ( true === $exposed ) {
			$checks[] = self::check( 'files', __( 'Error log', 'telltale-dashboard-widgets' ), 'critical', __( 'Anyone can download it', 'telltale-dashboard-widgets' ), __( 'The error log can reveal file paths and other details. Move it outside the web root by setting WP_DEBUG_LOG to a path, or block access in your server config.', 'telltale-dashboard-widgets' ), array( array( ADVDW_Error_Log::page_url(), __( 'Error log', 'telltale-dashboard-widgets' ) ) ) );
		} elseif ( false === $exposed ) {
			$checks[] = self::check( 'files', __( 'Error log', 'telltale-dashboard-widgets' ), 'good', __( 'Not publicly readable', 'telltale-dashboard-widgets' ) );
		}

		// Updates.
		$waiting   = count( ADVDW_Data::pending_updates() );
		$core      = ADVDW_Data::core();
		$waiting  += $core['update'] ? 1 : 0;
		$checks[]  = $waiting
			/* translators: %s: count */
			? self::check( 'updates', __( 'Updates waiting', 'telltale-dashboard-widgets' ), 'recommended', sprintf( _n( '%s update', '%s updates', $waiting, 'telltale-dashboard-widgets' ), number_format_i18n( $waiting ) ), __( 'Most hacked sites were running an out-of-date plugin. Install updates soon after they\'re released, ideally after a backup.', 'telltale-dashboard-widgets' ) )
			: self::check( 'updates', __( 'Updates waiting', 'telltale-dashboard-widgets' ), 'good', __( 'None', 'telltale-dashboard-widgets' ) );
		$abandoned = ADVDW_Updates::abandoned();
		if ( $abandoned ) {
			$closed   = wp_list_filter( $abandoned, array( 'status' => 'closed' ) );
			$checks[] = self::check(
				'updates',
				__( 'Abandoned plugins', 'telltale-dashboard-widgets' ),
				$closed ? 'critical' : 'recommended',
				implode( ', ', wp_list_pluck( $abandoned, 'name' ) ),
				__( 'Plugins that are closed on WordPress.org, or haven\'t been updated for two years, won\'t get security fixes. Closed plugins are often closed because of a security problem. Look for a maintained replacement.', 'telltale-dashboard-widgets' )
			);
		}

		return $checks;
	}

	/**
	 * Administrators who haven't set up two-factor, where the plugin's data can be read.
	 *
	 * @return int|null Null when it can't be told.
	 */
	private static function admins_without_two_factor() {
		$active = self::active_folders();
		if ( in_array( 'two-factor', $active, true ) && class_exists( 'Two_Factor_Core' ) && method_exists( 'Two_Factor_Core', 'is_user_using_two_factor' ) ) {
			$missing = 0;
			foreach ( get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) ) as $id ) {
				if ( ! Two_Factor_Core::is_user_using_two_factor( (int) $id ) ) {
					++$missing;
				}
			}
			return $missing;
		}
		if ( in_array( 'wp-2fa', $active, true ) ) {
			$missing = 0;
			foreach ( get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) ) as $id ) {
				if ( ! get_user_meta( (int) $id, 'wp_2fa_enabled_methods', true ) ) {
					++$missing;
				}
			}
			return $missing;
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * Checks that request the site's own pages
	 * ------------------------------------------------------------------ */

	private static function fetch( $url, $args = array() ) {
		return wp_remote_request(
			$url,
			wp_parse_args(
				$args,
				array(
					'timeout'             => 8,
					'redirection'         => 0,
					'sslverify'           => false, // The site's own address; local and staging sites often use self-signed certificates.
					'limit_response_size' => 65536,
					'headers'             => array( 'Cache-Control' => 'no-cache' ),
				)
			)
		);
	}

	/**
	 * @param bool $force Skip the cache.
	 * @return array
	 */
	public static function remote_checks( $force = false ) {
		$cached = get_site_transient( self::REMOTE_CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$checks = array();

		// Security headers on the home page.
		$home = self::fetch( home_url( '/' ), array( 'redirection' => 3 ) );
		if ( is_wp_error( $home ) ) {
			$checks[] = self::check( 'headers', __( 'Security headers', 'telltale-dashboard-widgets' ), 'info', __( 'Couldn\'t load the home page to check', 'telltale-dashboard-widgets' ), $home->get_error_message() );
		} else {
			$headers = wp_remote_retrieve_headers( $home );
			$https   = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
			$has     = function ( $name ) use ( $headers ) {
				return isset( $headers[ $name ] ) && '' !== trim( is_array( $headers[ $name ] ) ? implode( ',', $headers[ $name ] ) : (string) $headers[ $name ] );
			};
			$csp     = $has( 'content-security-policy' ) ? strtolower( is_array( $headers['content-security-policy'] ) ? implode( ',', $headers['content-security-policy'] ) : $headers['content-security-policy'] ) : '';
			$list    = array(
				array( 'strict-transport-security', 'Strict-Transport-Security', $https ? 'recommended' : 'info', __( 'Tells browsers to always use HTTPS for this site.', 'telltale-dashboard-widgets' ) ),
				array( 'x-content-type-options', 'X-Content-Type-Options', 'recommended', __( 'Stops browsers guessing file types, which some attacks rely on. The usual value is "nosniff".', 'telltale-dashboard-widgets' ) ),
				array( 'x-frame-options', 'X-Frame-Options', 'recommended', __( 'Stops other sites showing yours in a frame to trick visitors into clicking things (clickjacking).', 'telltale-dashboard-widgets' ) ),
				array( 'referrer-policy', 'Referrer-Policy', 'info', __( 'Controls how much of your page addresses is passed on when visitors follow links to other sites.', 'telltale-dashboard-widgets' ) ),
				array( 'permissions-policy', 'Permissions-Policy', 'info', __( 'Limits which browser features (camera, location…) pages and embeds can use.', 'telltale-dashboard-widgets' ) ),
				array( 'content-security-policy', 'Content-Security-Policy', 'info', __( 'Limits where scripts and other files can load from. Powerful, but needs care to set up without breaking the site.', 'telltale-dashboard-widgets' ) ),
			);
			$missing = array();
			foreach ( $list as $header ) {
				$present = $has( $header[0] ) || ( 'x-frame-options' === $header[0] && false !== strpos( $csp, 'frame-ancestors' ) );
				if ( ! $present ) {
					$missing[] = $header;
				}
			}
			$worst = 'good';
			foreach ( $missing as $header ) {
				if ( 'recommended' === $header[2] ) {
					$worst = 'recommended';
				}
			}
			$advice = '';
			foreach ( $missing as $header ) {
				$advice .= $header[1] . ': ' . $header[3] . "\n";
			}
			$checks[] = self::check(
				'headers',
				__( 'Security headers', 'telltale-dashboard-widgets' ),
				$missing ? ( 'good' === $worst ? 'info' : $worst ) : 'good',
				$missing
					/* translators: 1: number missing, 2: total */
					? sprintf( __( '%1$s of %2$s missing', 'telltale-dashboard-widgets' ), number_format_i18n( count( $missing ) ), number_format_i18n( count( $list ) ) )
					: __( 'All set', 'telltale-dashboard-widgets' ),
				$missing ? trim( $advice ) . "\n" . __( 'Headers are set by your web server or host. Many security and caching plugins can add the common ones.', 'telltale-dashboard-widgets' ) : '',
				$missing ? array( array( 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers#security', __( 'About security headers', 'telltale-dashboard-widgets' ) ) ) : array()
			);

			$leaks = array();
			foreach ( array( 'x-powered-by', 'server' ) as $name ) {
				if ( $has( $name ) ) {
					$value = is_array( $headers[ $name ] ) ? implode( ', ', $headers[ $name ] ) : (string) $headers[ $name ];
					if ( preg_match( '/\d+\.\d+/', $value ) ) {
						$leaks[] = $value;
					}
				}
			}
			if ( $leaks ) {
				$checks[] = self::check( 'headers', __( 'Software versions in headers', 'telltale-dashboard-widgets' ), 'info', implode( ' · ', $leaks ), __( 'Your server tells every visitor which software versions it runs, which helps attackers pick known weaknesses. Ask your host to hide them (for PHP, expose_php = Off).', 'telltale-dashboard-widgets' ) );
			}
		}

		// Usernames listed by the REST API.
		$rest = self::fetch( rest_url( 'wp/v2/users' ) );
		if ( ! is_wp_error( $rest ) && 200 === (int) wp_remote_retrieve_response_code( $rest ) ) {
			$users    = json_decode( wp_remote_retrieve_body( $rest ), true );
			$slugs    = is_array( $users ) ? array_filter( wp_list_pluck( $users, 'slug' ) ) : array();
			$checks[] = $slugs
				? self::check( 'logins', __( 'Usernames visible to anyone', 'telltale-dashboard-widgets' ), 'info', implode( ', ', array_slice( $slugs, 0, 5 ) ), __( 'WordPress lists the authors of published posts at /wp-json/wp/v2/users, often with their login names. That\'s half of what an attacker needs. Login attempt limits and two-factor make it far less useful; some security plugins can hide the list.', 'telltale-dashboard-widgets' ) )
				: self::check( 'logins', __( 'Usernames visible to anyone', 'telltale-dashboard-widgets' ), 'good', __( 'Not listed', 'telltale-dashboard-widgets' ) );
		}

		// Folder listing in uploads.
		$uploads = wp_get_upload_dir();
		$listing = self::fetch( trailingslashit( $uploads['baseurl'] ) );
		if ( ! is_wp_error( $listing ) ) {
			$body     = (string) wp_remote_retrieve_body( $listing );
			$listed   = 200 === (int) wp_remote_retrieve_response_code( $listing ) && preg_match( '/<title>\s*Index of|Directory listing for/i', $body );
			$checks[] = $listed
				? self::check( 'files', __( 'Folder listings', 'telltale-dashboard-widgets' ), 'recommended', __( 'The uploads folder can be browsed', 'telltale-dashboard-widgets' ), __( 'Anyone can see a list of every file you\'ve uploaded, including ones you haven\'t linked to. Ask your host to turn off directory listing (Options -Indexes on Apache).', 'telltale-dashboard-widgets' ) )
				: self::check( 'files', __( 'Folder listings', 'telltale-dashboard-widgets' ), 'good', __( 'Off', 'telltale-dashboard-widgets' ) );
		}

		set_site_transient( self::REMOTE_CACHE, $checks, 12 * HOUR_IN_SECONDS );
		return $checks;
	}

	/* ------------------------------------------------------------------
	 * Core file check
	 * ------------------------------------------------------------------ */

	/**
	 * Compares WordPress's own files with the official checksums.
	 *
	 * @param bool $force Skip the cache.
	 * @return array|null { time, changed[], missing[], unexpected[], error }
	 */
	public static function core_files( $force = false ) {
		$cached = get_site_transient( self::CHECKSUMS_CACHE );
		if ( ! $force ) {
			return is_array( $cached ) ? $cached : null;
		}
		global $wp_version;
		ADVDW_Data::load_admin_includes();
		if ( ! function_exists( 'get_core_checksums' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		// A translated download differs from the English one in a file or two
		// (version.php), and sites often run the English files with another
		// language set, so a file passes if it matches either set.
		$checksums = get_core_checksums( $wp_version, 'en_US' );
		$local     = 'en_US' !== get_locale() ? get_core_checksums( $wp_version, get_locale() ) : false;
		if ( ! is_array( $checksums ) ) {
			$checksums = $local;
			$local     = false;
		}
		$result = array(
			'time'       => time(),
			'version'    => $wp_version,
			'changed'    => array(),
			'missing'    => array(),
			'unexpected' => array(),
			'error'      => '',
		);
		if ( ! is_array( $checksums ) ) {
			$result['error'] = __( 'WordPress.org didn\'t return checksums for this version.', 'telltale-dashboard-widgets' );
			set_site_transient( self::CHECKSUMS_CACHE, $result, HOUR_IN_SECONDS );
			return $result;
		}
		foreach ( $checksums as $file => $md5 ) {
			if ( 0 === strpos( $file, 'wp-content/' ) ) {
				continue; // Default themes and plugins may be removed or updated.
			}
			$path = ABSPATH . $file;
			if ( ! is_file( $path ) ) {
				$result['missing'][] = $file;
			} else {
				$actual = md5_file( $path );
				if ( $actual !== $md5 && ( ! is_array( $local ) || ! isset( $local[ $file ] ) || $actual !== $local[ $file ] ) ) {
					$result['changed'][] = $file;
				}
			}
		}
		foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH . $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				$relative = ltrim( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $file->getPathname() ) ), '/' );
				if ( ! isset( $checksums[ $relative ] ) && ! isset( $local[ $relative ] ) && preg_match( '/\.(php|phtml|php\d|js|ico)$/i', $relative ) ) {
					$result['unexpected'][] = $relative;
				}
			}
		}
		foreach ( array( 'changed', 'missing', 'unexpected' ) as $key ) {
			$result[ $key ] = array_slice( $result[ $key ], 0, 50 );
		}
		set_site_transient( self::CHECKSUMS_CACHE, $result, DAY_IN_SECONDS );
		return $result;
	}

	/** @return array A check row for the core file result. */
	private static function core_files_check( $result ) {
		if ( ! $result ) {
			return self::check( 'files', __( 'WordPress core files', 'telltale-dashboard-widgets' ), 'info', __( 'Not checked yet', 'telltale-dashboard-widgets' ) );
		}
		if ( $result['error'] ) {
			return self::check( 'files', __( 'WordPress core files', 'telltale-dashboard-widgets' ), 'info', $result['error'] );
		}
		$bad = count( $result['changed'] ) + count( $result['unexpected'] );
		if ( ! $bad && ! $result['missing'] ) {
			/* translators: %s: WordPress version */
			return self::check( 'files', __( 'WordPress core files', 'telltale-dashboard-widgets' ), 'good', sprintf( __( 'Match WordPress %s', 'telltale-dashboard-widgets' ), $result['version'] ) );
		}
		$lines = array();
		if ( $result['changed'] ) {
			$lines[] = __( 'Changed:', 'telltale-dashboard-widgets' ) . ' ' . implode( ', ', $result['changed'] );
		}
		if ( $result['unexpected'] ) {
			$lines[] = __( 'Not part of WordPress:', 'telltale-dashboard-widgets' ) . ' ' . implode( ', ', $result['unexpected'] );
		}
		if ( $result['missing'] ) {
			$lines[] = __( 'Missing:', 'telltale-dashboard-widgets' ) . ' ' . implode( ', ', $result['missing'] );
		}
		$lines[] = __( 'Changed or extra files in wp-admin and wp-includes can be a sign of a hack, though some hosts add their own. A security plugin can scan them, or reinstall WordPress from Dashboard → Updates to restore the originals.', 'telltale-dashboard-widgets' );
		return self::check(
			'files',
			__( 'WordPress core files', 'telltale-dashboard-widgets' ),
			$bad ? 'critical' : 'recommended',
			/* translators: 1: changed count, 2: extra count, 3: missing count */
			sprintf( __( '%1$s changed · %2$s extra · %3$s missing', 'telltale-dashboard-widgets' ), number_format_i18n( count( $result['changed'] ) ), number_format_i18n( count( $result['unexpected'] ) ), number_format_i18n( count( $result['missing'] ) ) ),
			implode( "\n", $lines )
		);
	}

	/* ------------------------------------------------------------------
	 * Widget
	 * ------------------------------------------------------------------ */

	public static function render_widget() {
		?>
		<div class="advdw-widget advdw-security">
			<div id="advdw-security-body" aria-live="polite">
				<?php self::render_body( false ); ?>
			</div>
			<p class="advdw-footnote advdw-pad">
				<?php esc_html_e( 'A report only: Telltale doesn\'t change anything here. Follow the recommendations, or use a security plugin.', 'telltale-dashboard-widgets' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Also returned over AJAX once the background checks have run.
	 *
	 * @param bool $with_remote Include the checks that request the site's pages (from cache or fresh).
	 */
	public static function render_body( $with_remote ) {
		$remote = get_site_transient( self::REMOTE_CACHE );
		$checks = self::checks();
		if ( $with_remote || is_array( $remote ) ) {
			$checks = array_merge( $checks, $with_remote ? self::remote_checks() : $remote );
		}
		$checks[] = self::core_files_check( self::core_files() );
		$pending  = ! $with_remote && ! is_array( $remote );

		$counts = array_count_values( wp_list_pluck( $checks, 'status' ) );
		$groups = array(
			'logins'  => array( __( 'Logins & users', 'telltale-dashboard-widgets' ), 'dashicons-admin-users' ),
			'config'  => array( __( 'Configuration', 'telltale-dashboard-widgets' ), 'dashicons-admin-settings' ),
			'files'   => array( __( 'Files', 'telltale-dashboard-widgets' ), 'dashicons-media-default' ),
			'headers' => array( __( 'Headers', 'telltale-dashboard-widgets' ), 'dashicons-shield' ),
			'updates' => array( __( 'Updates', 'telltale-dashboard-widgets' ), 'dashicons-update' ),
		);
		$rank   = array( 'critical' => 0, 'recommended' => 1, 'info' => 2, 'good' => 3 );
		?>
		<div class="advdw-stats advdw-stats-compact" <?php echo $pending ? 'data-advdw-security-pending="1"' : ''; ?>>
			<?php
			$critical = isset( $counts['critical'] ) ? $counts['critical'] : 0;
			$recom    = isset( $counts['recommended'] ) ? $counts['recommended'] : 0;
			$good     = isset( $counts['good'] ) ? $counts['good'] : 0;
			ADVDW_Dashboard::stat( __( 'Critical', 'telltale-dashboard-widgets' ), number_format_i18n( $critical ), '', $critical ? 'critical' : 'good' );
			ADVDW_Dashboard::stat( __( 'To review', 'telltale-dashboard-widgets' ), number_format_i18n( $recom ), '', $recom ? 'recommended' : 'good' );
			ADVDW_Dashboard::stat( __( 'Passed', 'telltale-dashboard-widgets' ), number_format_i18n( $good ), '', 'good' );
			?>
		</div>
		<?php foreach ( $groups as $group => $meta ) : ?>
			<?php
			$rows = wp_list_filter( $checks, array( 'group' => $group ) );
			if ( ! $rows && ! ( 'headers' === $group && $pending ) ) {
				continue;
			}
			usort(
				$rows,
				function ( $a, $b ) use ( $rank ) {
					return $rank[ $a['status'] ] - $rank[ $b['status'] ];
				}
			);
			$worst = $rows ? $rows[0]['status'] : 'info';
			$issues = count( wp_list_filter( $rows, array( 'status' => 'good' ), 'NOT' ) ) - count( wp_list_filter( $rows, array( 'status' => 'info' ) ) );
			?>
			<details class="advdw-accordion" data-advdw-key="security-<?php echo esc_attr( $group ); ?>">
				<summary>
					<?php echo wp_kses( ADVDW_Dashboard::status_icon( 'info' === $worst ? 'good' : $worst ), ADVDW_Dashboard::allowed_html() ); ?>
					<span class="advdw-accordion-title"><?php echo esc_html( $meta[0] ); ?></span>
					<span class="advdw-accordion-meta">
						<?php
						if ( ! $rows ) {
							esc_html_e( 'Checking…', 'telltale-dashboard-widgets' );
						} else {
							echo esc_html(
								$issues
									/* translators: %s: count */
									? sprintf( _n( '%s to review', '%s to review', $issues, 'telltale-dashboard-widgets' ), number_format_i18n( $issues ) )
									: __( 'All good', 'telltale-dashboard-widgets' )
							);
						}
						?>
					</span>
				</summary>
				<div class="advdw-accordion-body">
					<ul class="advdw-checks">
						<?php foreach ( $rows as $check ) : ?>
							<?php self::render_check( $check ); ?>
						<?php endforeach; ?>
					</ul>
					<?php if ( 'files' === $group ) : ?>
						<p class="advdw-toolbar advdw-pad">
							<button type="button" class="button button-small advdw-security-core"><?php esc_html_e( 'Check WordPress files', 'telltale-dashboard-widgets' ); ?></button>
							<span class="advdw-item-meta">
								<?php
								$files = self::core_files();
								if ( $files ) {
									/* translators: %s: human time diff */
									printf( esc_html__( 'Last checked %s ago.', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $files['time'] ) ) );
								} else {
									esc_html_e( 'Compares wp-admin and wp-includes with WordPress.org\'s checksums.', 'telltale-dashboard-widgets' );
								}
								?>
							</span>
						</p>
					<?php endif; ?>
				</div>
			</details>
		<?php endforeach; ?>
		<?php if ( ! $pending ) : ?>
			<p class="advdw-footnote advdw-pad"><button type="button" class="button-link advdw-security-refresh"><?php esc_html_e( 'Re-check', 'telltale-dashboard-widgets' ); ?></button></p>
		<?php endif; ?>
		<?php
	}

	private static function render_check( $check ) {
		$has_detail = '' !== $check['advice'] || $check['links'];
		?>
		<li class="<?php echo $has_detail ? 'advdw-check-has-detail' : ''; ?>">
			<?php if ( $has_detail ) : ?>
				<details class="advdw-check-detail">
					<summary>
						<?php echo wp_kses( ADVDW_Dashboard::status_icon( $check['status'] ), ADVDW_Dashboard::allowed_html() ); ?>
						<span class="advdw-check-label"><?php echo esc_html( $check['label'] ); ?></span>
						<span class="advdw-check-value"><?php echo esc_html( $check['value'] ); ?></span>
					</summary>
					<div class="advdw-check-body">
						<?php foreach ( array_filter( explode( "\n", $check['advice'] ) ) as $paragraph ) : ?>
							<p><?php echo esc_html( $paragraph ); ?></p>
						<?php endforeach; ?>
						<?php if ( $check['links'] ) : ?>
							<p>
								<?php
								$links = array();
								foreach ( $check['links'] as $link ) {
									$external = 0 !== strpos( $link[0], admin_url() );
									$links[]  = '<a href="' . esc_url( $link[0] ) . '"' . ( $external ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $link[1] ) . '</a>';
								}
								echo wp_kses( implode( ' · ', $links ), array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) );
								?>
							</p>
						<?php endif; ?>
					</div>
				</details>
			<?php else : ?>
				<?php echo wp_kses( ADVDW_Dashboard::status_icon( $check['status'] ), ADVDW_Dashboard::allowed_html() ); ?>
				<span class="advdw-check-label"><?php echo esc_html( $check['label'] ); ?></span>
				<span class="advdw-check-value"><?php echo esc_html( $check['value'] ); ?></span>
			<?php endif; ?>
		</li>
		<?php
	}

	/** Short summary for Telltale Console and the summary email. */
	public static function summary() {
		$checks = self::checks();
		$remote = get_site_transient( self::REMOTE_CACHE );
		if ( is_array( $remote ) ) {
			$checks = array_merge( $checks, $remote );
		}
		$files = self::core_files();
		if ( $files ) {
			$checks[] = self::core_files_check( $files );
		}
		$counts = array_count_values( wp_list_pluck( $checks, 'status' ) );
		return array(
			'critical'    => isset( $counts['critical'] ) ? $counts['critical'] : 0,
			'recommended' => isset( $counts['recommended'] ) ? $counts['recommended'] : 0,
			'issues'      => array_values(
				array_map(
					function ( $check ) {
						return array( 'label' => $check['label'], 'status' => $check['status'], 'value' => $check['value'] );
					},
					array_filter(
						$checks,
						function ( $check ) {
							return in_array( $check['status'], array( 'critical', 'recommended' ), true );
						}
					)
				)
			),
		);
	}
}
