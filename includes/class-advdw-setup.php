<?php
/**
 * Setup, in the welcome banner at the top of the dashboard: a few steps of
 * visual choices (switches, segmented buttons) with the explanations
 * tucked behind "i" buttons. Each step saves as you move on. It shows
 * until it's finished or skipped, and "Run setup" brings it back.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Setup {

	const NOTICE = 'advdw_setup_notice';

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_advdw_setup_dismiss', array( __CLASS__, 'dismiss' ) );
		add_action( 'wp_ajax_advdw_setup_save', array( __CLASS__, 'ajax_save' ) );
		// The old setup screen in Settings now lives on the dashboard.
		add_action( 'load-settings_page_' . ADVDW_Settings::PAGE, array( __CLASS__, 'redirect_old_screen' ) );
	}

	public static function activated() {
		add_option( self::NOTICE, 1 );
	}

	/** Where setup opens: the dashboard, with the banner showing. */
	public static function url() {
		return add_query_arg( 'advdw_setup', 1, admin_url( 'index.php' ) );
	}

	/** Whether this request asked for setup (it shows anyway until it's finished). */
	public static function requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether to show the banner.
		return ! empty( $_GET['advdw_setup'] );
	}

	public static function redirect_old_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
		if ( isset( $_GET['tab'] ) && 'setup' === $_GET['tab'] && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public static function notice() {
		$screen = get_current_screen();
		if ( ! get_option( self::NOTICE ) || ! current_user_can( 'manage_options' ) || ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		?>
		<div class="notice notice-info advdw-setup-notice">
			<p>
				<strong><?php esc_html_e( 'Telltale Widgets is ready.', 'telltale-dashboard-widgets' ); ?></strong>
				<?php esc_html_e( 'Your dashboard already works. The two-minute setup lets you choose alerts, update rules and the rest.', 'telltale-dashboard-widgets' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Run setup', 'telltale-dashboard-widgets' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advdw_setup_dismiss' ), 'advdw_setup_dismiss' ) ); ?>"><?php esc_html_e( 'Not now', 'telltale-dashboard-widgets' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function dismiss() {
		check_admin_referer( 'advdw_setup_dismiss' );
		if ( current_user_can( 'manage_options' ) ) {
			delete_option( self::NOTICE );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'plugins.php' ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * Steps
	 * ------------------------------------------------------------------ */

	/**
	 * The steps and what's on each. Each item has a short label and a tip
	 * that explains it fully on its own, since the settings page's longer
	 * text isn't beside it here. "subs" are options that only show when
	 * the item's switch is on.
	 *
	 * @return array
	 */
	public static function steps() {
		$access = ADVDW_Settings::access_choices();
		$who    = array();
		foreach ( $access as $value => $label ) {
			if ( 'admins' === $value ) {
				$who[ $value ] = __( 'All administrators', 'telltale-dashboard-widgets' );
			} elseif ( 0 === strpos( $value, 'user:' ) && (int) substr( $value, 5 ) === get_current_user_id() ) {
				$who[ $value ] = __( 'Only me', 'telltale-dashboard-widgets' );
			}
		}
		$current = ADVDW_Settings::access_value();
		if ( ! isset( $who[ $current ] ) && isset( $access[ $current ] ) ) {
			$who[ $current ] = $access[ $current ]; // Someone else, or an IP address, chosen in Settings.
		}
		$env   = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		$admin = get_option( 'admin_email' );
		$zone  = wp_timezone_string();

		$steps = array(
			'dashboard' => array(
				'title' => __( 'Dashboard', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-dashboard',
				'intro' => __( 'How your dashboard looks, and who sees Telltale.', 'telltale-dashboard-widgets' ),
				'items' => array(
					array(
						'key'   => 'hide_core_widgets',
						'type'  => 'switch',
						'icon'  => 'dashicons-wordpress',
						'label' => __( 'Hide WordPress\'s own widgets', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'WordPress\'s At a Glance, Activity, Quick Draft, Site Health Status and Events and News widgets, and its Welcome panel, start hidden, because Telltale shows the same things. Nothing is removed: each person can turn any of them back on in Screen Options, at the top right of the Dashboard.', 'telltale-dashboard-widgets' ),
					),
					array(
						'key'     => 'dashboard_columns',
						'type'    => 'visual',
						'icon'    => 'dashicons-columns',
						'label'   => __( 'Columns', 'telltale-dashboard-widgets' ),
						'tip'     => __( 'The most columns the dashboard is split into. Smaller screens use fewer. Widgets are arranged so the columns end up about the same height. Auto uses up to four, depending on the screen.', 'telltale-dashboard-widgets' ),
						'choices' => array(
							'auto' => __( 'Auto', 'telltale-dashboard-widgets' ),
							'2'    => '2',
							'3'    => '3',
							'4'    => '4',
						),
						'preview' => 'cols',
					),
					array(
						'key'   => 'dark_mode',
						'type'  => 'switch',
						'icon'  => 'dashicons-admin-appearance',
						'label' => __( 'Offer a dark mode', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'Adds a light/dark switch to the toolbar at the top of the admin, and to each person\'s profile page. Everyone starts in light mode until they switch.', 'telltale-dashboard-widgets' ),
					),
					array(
						'key'     => 'enabled_for',
						'type'    => 'segmented',
						'icon'    => 'dashicons-admin-users',
						'label'   => __( 'Who sees Telltale', 'telltale-dashboard-widgets' ),
						'tip'     => __( 'Who gets Telltale\'s widgets, tools and settings. Everyone else sees the normal WordPress dashboard. In Settings → Telltale Widgets you can also limit it to your IP address, or share the Content, Notes and Notices widgets with other roles, such as editors.', 'telltale-dashboard-widgets' ),
						'choices' => $who,
					),
				),
			),
			'alerts'    => array(
				'title' => __( 'Alerts', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-email-alt',
				'intro' => __( 'Emails when something needs you. Each is off until you turn it on.', 'telltale-dashboard-widgets' ),
				'items' => array(
					array(
						'key'         => 'alert_recipients',
						'type'        => 'email',
						'icon'        => 'dashicons-email',
						'label'       => __( 'Send alerts to', 'telltale-dashboard-widgets' ),
						/* translators: %s: email address */
						'tip'         => sprintf( __( 'Who gets Telltale\'s emails. Separate several addresses with commas. Leave it empty to use the site\'s admin email address (%s).', 'telltale-dashboard-widgets' ), $admin ),
						'placeholder' => $admin,
					),
					array(
						'key'   => 'update_email_new',
						'type'  => 'switch',
						'icon'  => 'dashicons-update',
						'label' => __( 'Updates waiting', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'An email, at most once a day, when new updates for plugins, themes or WordPress are waiting. Each update is only mentioned once.', 'telltale-dashboard-widgets' ),
					),
					array(
						'key'   => 'error_alerts',
						'type'  => 'switch',
						'icon'  => 'dashicons-warning',
						'label' => __( 'New errors', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'An email when new errors appear in the site\'s PHP error log (the one shown in the Debugging & Error Log widget). Repeats of the same error are grouped into one email. Choose which kinds of error count, and how often to check.', 'telltale-dashboard-widgets' ),
						'subs'  => array(
							array(
								'key'     => 'error_alert_levels',
								'type'    => 'chips',
								'label'   => __( 'Kinds of error', 'telltale-dashboard-widgets' ),
								'choices' => array(
									'fatal'      => __( 'Fatal', 'telltale-dashboard-widgets' ),
									'database'   => __( 'Database', 'telltale-dashboard-widgets' ),
									'warning'    => __( 'Warnings', 'telltale-dashboard-widgets' ),
									'notice'     => __( 'Notices', 'telltale-dashboard-widgets' ),
									'deprecated' => __( 'Deprecated', 'telltale-dashboard-widgets' ),
									'other'      => __( 'Other', 'telltale-dashboard-widgets' ),
								),
							),
							array(
								'key'     => 'error_alert_frequency',
								'type'    => 'segmented',
								'label'   => __( 'Check', 'telltale-dashboard-widgets' ),
								'choices' => array(
									'hourly'     => __( 'Hourly', 'telltale-dashboard-widgets' ),
									'twicedaily' => __( 'Twice a day', 'telltale-dashboard-widgets' ),
									'daily'      => __( 'Daily', 'telltale-dashboard-widgets' ),
								),
							),
						),
					),
					array(
						'key'   => 'log_size_alert',
						'type'  => 'switch',
						'icon'  => 'dashicons-media-text',
						'label' => __( 'Error log getting large', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'One email when the PHP error log grows past the size you set. A log that keeps growing can eventually fill the server\'s disk.', 'telltale-dashboard-widgets' ),
						'subs'  => array(
							array(
								'key'    => 'log_size_limit',
								'type'   => 'number',
								'label'  => __( 'Email when it passes', 'telltale-dashboard-widgets' ),
								'suffix' => __( 'MB', 'telltale-dashboard-widgets' ),
								'min'    => 1,
								'max'    => 10240,
							),
						),
					),
					array(
						'key'     => 'update_email_summary',
						'type'    => 'segmented',
						'icon'    => 'dashicons-calendar-alt',
						'label'   => __( 'Summary email', 'telltale-dashboard-widgets' ),
						'tip'     => __( 'A short report, weekly on Mondays or monthly on the 1st: updates waiting and installed, errors logged, and anything the health and security checks flagged.', 'telltale-dashboard-widgets' ),
						'choices' => array(
							'off'     => __( 'Off', 'telltale-dashboard-widgets' ),
							'weekly'  => __( 'Weekly', 'telltale-dashboard-widgets' ),
							'monthly' => __( 'Monthly', 'telltale-dashboard-widgets' ),
						),
					),
				),
			),
			'updates'   => array(
				'title' => __( 'Updates', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-update',
				'intro' => __( 'Rules for automatic updates. Leave these as they are and WordPress carries on as it does now.', 'telltale-dashboard-widgets' ),
				'items' => array(
					array(
						'key'     => 'update_delay_days',
						'type'    => 'segmented',
						'icon'    => 'dashicons-clock',
						'label'   => __( 'Wait before auto-updating', 'telltale-dashboard-widgets' ),
						'tip'     => __( 'How long a new plugin or theme release must have been out before it\'s installed automatically, so problems in it can be found and fixed first. It only affects plugins and themes set to update automatically; updating by hand is never delayed.', 'telltale-dashboard-widgets' ),
						'choices' => array(
							'0' => __( 'No wait', 'telltale-dashboard-widgets' ),
							'1' => __( '1 day', 'telltale-dashboard-widgets' ),
							'3' => __( '3 days', 'telltale-dashboard-widgets' ),
							'7' => __( '1 week', 'telltale-dashboard-widgets' ),
						),
					),
					array(
						'key'     => 'core_auto_updates',
						'type'    => 'segmented',
						'icon'    => 'dashicons-wordpress',
						'label'   => __( 'WordPress updates itself', 'telltale-dashboard-widgets' ),
						'tip'     => __( 'Which new versions of WordPress install themselves. As now: keep WordPress\'s own choice, set under Dashboard → Updates. Security only: small maintenance and security releases. Everything: major versions too. Never: nothing installs by itself, which isn\'t recommended.', 'telltale-dashboard-widgets' ),
						'choices' => array(
							'wordpress' => __( 'As now', 'telltale-dashboard-widgets' ),
							'minor'     => __( 'Security only', 'telltale-dashboard-widgets' ),
							'all'       => __( 'Everything', 'telltale-dashboard-widgets' ),
							'none'      => __( 'Never', 'telltale-dashboard-widgets' ),
						),
					),
					array(
						'key'   => 'update_window',
						'type'  => 'switch',
						'icon'  => 'dashicons-backup',
						'label' => __( 'Update at a set time', 'telltale-dashboard-widgets' ),
						/* translators: %s: timezone name */
						'tip'   => sprintf( __( 'Run automatic updates once a day at a time you choose, such as overnight, instead of whenever WordPress happens to check (about every 12 hours). The time is in the site\'s timezone (%s).', 'telltale-dashboard-widgets' ), $zone ),
						'subs'  => array(
							array(
								'key'   => 'update_window_start',
								'type'  => 'time',
								'label' => __( 'Starting at', 'telltale-dashboard-widgets' ),
							),
						),
					),
					array(
						'key'   => 'abandoned_check',
						'type'  => 'switch',
						'icon'  => 'dashicons-flag',
						'label' => __( 'Flag abandoned plugins', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'Once a week, asks WordPress.org about each plugin that came from its directory, and flags any that have been closed or haven\'t been updated for two years. Flags show in the Plugins widget.', 'telltale-dashboard-widgets' ),
					),
				),
			),
			'site'      => array(
				'title' => __( 'Site', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-admin-site',
				'intro' => __( 'Know which copy of the site you\'re on, and trim what WordPress adds to every page.', 'telltale-dashboard-widgets' ),
				'items' => array(
					array(
						'key'   => 'site_tag',
						'type'  => 'switch',
						'icon'  => 'dashicons-tag',
						'label' => __( 'Site tag', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'A coloured label, such as LIVE or STAGING, that shows which copy of the site you\'re on, so changes don\'t go to the live site by mistake. It sits in the toolbar at the top of every admin page, and can show on the site too. Custom text and colours are in Settings → Telltale Widgets → Site.', 'telltale-dashboard-widgets' ),
						'subs'  => array(
							array(
								'key'     => 'site_tag_label',
								'type'    => 'segmented',
								'label'   => __( 'Tag says', 'telltale-dashboard-widgets' ),
								/* translators: %s: environment type, e.g. "staging" */
								'tip'     => sprintf( __( 'Automatic uses the environment type WordPress has for this site (currently "%s"). Live is red, staging orange, and development blue.', 'telltale-dashboard-widgets' ), $env ),
								'choices' => array(
									'auto'        => __( 'Automatic', 'telltale-dashboard-widgets' ),
									'live'        => __( 'Live', 'telltale-dashboard-widgets' ),
									'staging'     => __( 'Staging', 'telltale-dashboard-widgets' ),
									'development' => __( 'Dev', 'telltale-dashboard-widgets' ),
								),
							),
							array(
								'key'     => 'site_tag_front',
								'type'    => 'visual',
								'label'   => __( 'On the site', 'telltale-dashboard-widgets' ),
								'tip'     => __( 'Also show the tag on the site itself: a frame around the page, a banner along the bottom, a corner ribbon or a small floating circle. Only logged-in people see it, unless you change that in Settings.', 'telltale-dashboard-widgets' ),
								'choices' => array(
									'none'   => __( 'Hidden', 'telltale-dashboard-widgets' ),
									'frame'  => __( 'Frame', 'telltale-dashboard-widgets' ),
									'banner' => __( 'Banner', 'telltale-dashboard-widgets' ),
									'ribbon' => __( 'Ribbon', 'telltale-dashboard-widgets' ),
									'circle' => __( 'Circle', 'telltale-dashboard-widgets' ),
								),
								'preview' => 'tag',
							),
						),
					),
					array(
						'key'   => 'publish_missed',
						'type'  => 'switch',
						'icon'  => 'dashicons-calendar',
						'label' => __( 'Publish missed scheduled posts', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'WordPress only publishes scheduled posts when someone visits the site, so on quiet sites they can go out late, marked "Missed schedule". This checks every few minutes and publishes any that are overdue.', 'telltale-dashboard-widgets' ),
					),
					array(
						'key'     => 'revisions_limit',
						'type'    => 'segmented',
						'icon'    => 'dashicons-backup',
						'label'   => __( 'Revisions kept per post', 'telltale-dashboard-widgets' ),
						'tip'     => __( 'WordPress saves an earlier version (a revision) every time a post or page is updated, and keeps them all. Set a limit and older ones are removed the next time each post is saved.', 'telltale-dashboard-widgets' ),
						'choices' => array(
							'wordpress' => __( 'All', 'telltale-dashboard-widgets' ),
							'5'         => '5',
							'10'        => '10',
							'20'        => '20',
						),
					),
					array(
						'key'   => 'disable_emojis',
						'type'  => 'switch',
						'icon'  => 'dashicons-smiley',
						'label' => __( 'Remove the emoji script', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'WordPress adds a script and styles to every page so emoji look the same in very old browsers. Modern browsers show emoji themselves, so removing it makes pages a little lighter.', 'telltale-dashboard-widgets' ),
					),
					array(
						'key'   => 'disable_embeds',
						'type'  => 'switch',
						'icon'  => 'dashicons-embed-generic',
						'label' => __( 'Remove the embed script', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'Stops other WordPress sites showing your posts as embedded cards, which saves a script on every page. Embedding YouTube videos and the like in your own posts still works.', 'telltale-dashboard-widgets' ),
					),
				),
			),
			'activity'  => array(
				'title' => __( 'Activity', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-backup',
				'intro' => __( 'A record of who did what, kept on this site. Off unless you turn it on.', 'telltale-dashboard-widgets' ),
				'items' => array(
					array(
						'key'   => 'activity_log',
						'type'  => 'switch',
						'icon'  => 'dashicons-backup',
						'label' => __( 'Keep an activity log', 'telltale-dashboard-widgets' ),
						'tip'   => __( 'Records logins, failed logins, and changes to plugins, themes, users, settings and published content. Recent entries show in an Activity widget on the dashboard, and all of them under Tools → Activity Log. Stored in this site\'s database, nowhere else.', 'telltale-dashboard-widgets' ),
						'subs'  => array(
							array(
								'key'     => 'activity_keep_days',
								'type'    => 'segmented',
								'label'   => __( 'Keep entries for', 'telltale-dashboard-widgets' ),
								'tip'     => __( 'Older entries are deleted once a day.', 'telltale-dashboard-widgets' ),
								'choices' => array(
									'30'  => __( '30 days', 'telltale-dashboard-widgets' ),
									'90'  => __( '90 days', 'telltale-dashboard-widgets' ),
									'365' => __( 'A year', 'telltale-dashboard-widgets' ),
									'0'   => __( 'Always', 'telltale-dashboard-widgets' ),
								),
							),
							array(
								'key'     => 'activity_max_rows',
								'type'    => 'segmented',
								'label'   => __( 'Keep at most', 'telltale-dashboard-widgets' ),
								'tip'     => __( 'When the log is full, the oldest entries are removed first. Each entry takes about 0.3 KB, so 10,000 entries is about 3 MB.', 'telltale-dashboard-widgets' ),
								'choices' => array(
									'1000'  => '1,000',
									'10000' => '10,000',
									'50000' => '50,000',
									'0'     => __( 'No limit', 'telltale-dashboard-widgets' ),
								),
							),
							array(
								'key'   => 'activity_record_ip',
								'type'  => 'switch',
								'label' => __( 'Record IP addresses', 'telltale-dashboard-widgets' ),
								'tip'   => __( 'Stores the IP address with each login and failed login. IP addresses are personal data, so mention it in your privacy policy if you turn this on.', 'telltale-dashboard-widgets' ),
							),
						),
					),
				),
			),
			'services'  => array(
				'title' => __( 'Extras', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-cloud',
				'intro' => __( 'More details, fetched from outside services. Each is off until you turn it on; the "i" says what\'s shared and with whom.', 'telltale-dashboard-widgets' ),
				'items' => array(
					array(
						'key'   => 'ip_lookup',
						'type'  => 'switch',
						'icon'  => 'dashicons-location-alt',
						'label' => __( 'Hosting location', 'telltale-dashboard-widgets' ),
						/* translators: %s: link to the service */
						'tip'   => sprintf( __( 'Shows where your server is and who runs its network, in the Hosting section of the Server, PHP & Database widget. Your server\'s IP address is sent to %s.', 'telltale-dashboard-widgets' ), self::link( 'https://ipinfo.io/privacy-policy', 'ipinfo.io' ) ),
					),
					array(
						'key'   => 'rdap_lookup',
						'type'  => 'switch',
						'icon'  => 'dashicons-admin-site-alt3',
						'label' => __( 'Domain registration', 'telltale-dashboard-widgets' ),
						/* translators: %s: link to IANA */
						'tip'   => sprintf( __( 'Shows who your domain is registered with and when it expires, in the Domain section of the Server, PHP & Database widget. Your domain name is sent to its registry, found using %s.', 'telltale-dashboard-widgets' ), self::link( 'https://www.iana.org/domains/root/db', 'IANA' ) ),
					),
					array(
						'key'   => 'php_releases',
						'type'  => 'switch',
						'icon'  => 'dashicons-editor-code',
						'label' => __( 'Latest PHP releases', 'telltale-dashboard-widgets' ),
						/* translators: %s: link to php.net */
						'tip'   => sprintf( __( 'Compares your PHP version with the latest release and its support dates, shown with PHP on the dashboard. Nothing about your site is sent, though %s sees your server\'s IP address.', 'telltale-dashboard-widgets' ), self::link( 'https://www.php.net/supported-versions.php', 'php.net' ) ),
					),
					array(
						'key'   => 'doh_fallback',
						'type'  => 'switch',
						'icon'  => 'dashicons-networking',
						'label' => __( 'DNS lookup fallback', 'telltale-dashboard-widgets' ),
						/* translators: %s: link to the service */
						'tip'   => sprintf( __( 'Telltale reads your domain\'s DNS records to check email set-up and where the domain points. If your server can\'t look them up itself, this asks %s instead, sending your domain and email sending domain.', 'telltale-dashboard-widgets' ), self::link( 'https://one.one.one.one/', 'Cloudflare' ) ),
					),
					array(
						'key'   => 'pagespeed',
						'type'  => 'switch',
						'icon'  => 'dashicons-performance',
						'label' => __( 'Google PageSpeed', 'telltale-dashboard-widgets' ),
						/* translators: %s: link to the service */
						'tip'   => sprintf( __( 'Adds a "Run test" button to the Health Checks widget that tests your home page with %s and shows its speed score. Your home page address is sent to Google. Only sites the public can reach can be tested.', 'telltale-dashboard-widgets' ), self::link( 'https://policies.google.com/privacy', 'Google PageSpeed Insights' ) ),
					),
				),
			),
		);

		if ( self::offers_remote_updates() ) {
			$steps['services']['items'][] = array(
				'key'   => 'remote_updates',
				'type'  => 'switch',
				'icon'  => 'dashicons-update-alt',
				'label' => __( 'Let Telltale Console install updates', 'telltale-dashboard-widgets' ),
				'tip'   => __( 'If this site is connected to Telltale Console (an alpha preview), it can install the updates waiting here, one at a time, using your WordPress account. You still approve each connection.', 'telltale-dashboard-widgets' ),
				'alpha' => true,
			);
		}
		return $steps;
	}

	private static function link( $url, $text ) {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
	}

	/** Every key the setup can save, including options shown under a switch. */
	private static function keys() {
		$keys = array();
		foreach ( self::steps() as $step ) {
			foreach ( $step['items'] as $item ) {
				$keys[] = $item['key'];
				foreach ( isset( $item['subs'] ) ? $item['subs'] : array() as $sub ) {
					$keys[] = $sub['key'];
				}
			}
		}
		return $keys;
	}

	private static function offers_remote_updates() {
		return class_exists( 'ADVDW_Connections' ) && ADVDW_Connections::enabled() && ADVDW_Connections::updates_allowed() && ADVDW_Connections::can_grant_updates();
	}

	private static function current_value( $key ) {
		if ( 'enabled_for' === $key ) {
			return ADVDW_Settings::access_value();
		}
		if ( 'remote_updates' === $key ) {
			return count( ADVDW_Connections::all() ) ? ADVDW_Connections::all_allow_updates() : ADVDW_Connections::default_allows_updates();
		}
		return ADVDW_Settings::get( $key );
	}

	/* ------------------------------------------------------------------
	 * The banner
	 * ------------------------------------------------------------------ */

	/** Whether the banner shows: until setup is finished or skipped, or when asked for. */
	public static function shows_banner() {
		return current_user_can( 'manage_options' ) && current_user_can( advdw_capability() ) && ( ! ADVDW_Settings::enabled( 'hide_settings_widget' ) || self::requested() );
	}

	public static function render_banner() {
		delete_option( self::NOTICE );
		$steps = self::steps();
		?>
		<div id="advdw-welcome" class="advdw-welcome-banner advdw-setup-banner" hidden data-nonce="<?php echo esc_attr( wp_create_nonce( 'advdw_setup' ) ); ?>">
			<div class="advdw-setup-head">
				<div class="advdw-setup-top">
					<span class="advdw-welcome-badge" aria-hidden="true"><?php echo wp_kses( ADVDW_Icons::logo( 'advdw-welcome-logo' ), ADVDW_Icons::allowed() ); ?></span>
					<div class="advdw-setup-title">
						<h2 class="advdw-welcome-heading"><?php esc_html_e( 'Welcome to Telltale. Let\'s set up your dashboard.', 'telltale-dashboard-widgets' ); ?></h2>
						<p class="advdw-welcome-lead"><?php esc_html_e( 'Everything already works, so change only what you want. You can come back to this any time.', 'telltale-dashboard-widgets' ); ?></p>
					</div>
					<button type="button" class="advdw-setup-close" data-advdw-setup="close">
						<?php ADVDW_Icons::render( 'dashicons-no-alt' ); ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Close setup', 'telltale-dashboard-widgets' ); ?></span>
					</button>
				</div>

				<ol class="advdw-setup-nav">
					<?php $i = 0; ?>
					<?php foreach ( $steps as $step ) : ?>
						<li>
							<button type="button" class="advdw-setup-nav-item<?php echo 0 === $i ? ' is-current' : ''; ?>" data-advdw-goto="<?php echo (int) $i; ?>" <?php echo 0 === $i ? 'aria-current="step"' : ''; ?>>
								<span class="advdw-setup-nav-icon" aria-hidden="true"><?php ADVDW_Icons::render( $step['icon'] ); ?></span>
								<span class="advdw-setup-nav-text"><?php echo esc_html( $step['title'] ); ?></span>
							</button>
						</li>
						<?php ++$i; ?>
					<?php endforeach; ?>
				</ol>
			</div>

			<form class="advdw-setup-form" novalidate>
				<?php $i = 0; ?>
				<?php foreach ( $steps as $step ) : ?>
					<section class="advdw-setup-panel" data-step="<?php echo (int) $i; ?>" <?php echo 0 === $i ? '' : 'hidden'; ?> aria-label="<?php echo esc_attr( $step['title'] ); ?>">
						<p class="advdw-setup-intro" tabindex="-1"><?php echo esc_html( $step['intro'] ); ?></p>
						<div class="advdw-setup-rows<?php echo count( $step['items'] ) < 2 ? ' is-single' : ''; ?>">
							<?php foreach ( self::columns( $step['items'] ) as $column ) : ?>
								<div class="advdw-setup-col">
									<?php foreach ( $column as $item ) : ?>
										<?php self::render_row( $item ); ?>
									<?php endforeach; ?>
								</div>
							<?php endforeach; ?>
						</div>
					</section>
					<?php ++$i; ?>
				<?php endforeach; ?>
				<section class="advdw-setup-panel advdw-setup-finished" data-step="<?php echo (int) $i; ?>" hidden>
					<span class="advdw-setup-finished-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-yes-alt' ); ?></span>
					<h3 tabindex="-1"><?php esc_html_e( 'All set', 'telltale-dashboard-widgets' ); ?></h3>
					<p><?php esc_html_e( 'To choose which widgets show, open Screen Options at the top right of the Dashboard. Everything else is under Settings → Telltale Widgets.', 'telltale-dashboard-widgets' ); ?></p>
				</section>
			</form>

			<div class="advdw-setup-footer">
				<button type="button" class="button-link advdw-setup-skip" data-advdw-setup="close"><?php esc_html_e( 'Skip setup', 'telltale-dashboard-widgets' ); ?></button>
				<span class="advdw-setup-status" role="status" aria-live="polite"></span>
				<button type="button" class="button advdw-setup-back" data-advdw-setup="back" hidden><?php esc_html_e( 'Back', 'telltale-dashboard-widgets' ); ?></button>
				<a class="button advdw-setup-settings" href="<?php echo esc_url( ADVDW_Settings::url() ); ?>" hidden><?php esc_html_e( 'All settings', 'telltale-dashboard-widgets' ); ?></a>
				<button type="button" class="button button-primary advdw-setup-next" data-advdw-setup="next"
					data-next="<?php esc_attr_e( 'Next', 'telltale-dashboard-widgets' ); ?>"
					data-finish="<?php esc_attr_e( 'Finish', 'telltale-dashboard-widgets' ); ?>"
					data-done="<?php esc_attr_e( 'Close', 'telltale-dashboard-widgets' ); ?>"
					data-saving="<?php esc_attr_e( 'Saving…', 'telltale-dashboard-widgets' ); ?>"
					data-error="<?php esc_attr_e( 'Couldn\'t save. Please try again.', 'telltale-dashboard-widgets' ); ?>"><?php esc_html_e( 'Next', 'telltale-dashboard-widgets' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Splits a step's settings into two columns of about the same height,
	 * in order. Each column is its own list, so options opening under a
	 * switch only push down that column.
	 *
	 * @param array $items Settings.
	 * @return array[]
	 */
	private static function columns( $items ) {
		if ( count( $items ) < 2 ) {
			return array( $items );
		}
		$weights = array_map(
			function ( $item ) {
				return 1 + 1.2 * ( isset( $item['subs'] ) ? count( $item['subs'] ) : 0 );
			},
			$items
		);
		$total = array_sum( $weights );
		$best  = 1;
		$gap   = PHP_INT_MAX;
		$left  = 0;
		foreach ( $weights as $n => $weight ) {
			$left += $weight;
			$diff  = abs( $total - 2 * $left );
			if ( $n + 1 < count( $items ) && $diff < $gap ) {
				$gap  = $diff;
				$best = $n + 1;
			}
		}
		return array( array_slice( $items, 0, $best ), array_slice( $items, $best ) );
	}

	/**
	 * One setting as a row: icon, label and "i" button on the left, the
	 * control on the right, and any options that depend on it underneath.
	 *
	 * @param array $item  The setting.
	 * @param bool  $is_sub Shown under another setting's switch.
	 */
	private static function render_row( $item, $is_sub = false ) {
		static $tips = 0;
		$key     = $item['key'];
		$value   = self::current_value( $key );
		$name    = 'values[' . $key . ']';
		$id      = 'advdw-setup-' . str_replace( '_', '-', $key );
		$type    = $item['type'];
		$group   = in_array( $type, array( 'segmented', 'visual', 'chips' ), true );
		$subs    = isset( $item['subs'] ) ? $item['subs'] : array();
		$tip     = isset( $item['tip'] ) ? $item['tip'] : '';
		$tip_id  = 'advdw-tip-' . ( ++$tips );
		$locked  = ADVDW_Settings::locked_reason( $key );
		$classes = 'advdw-opt advdw-opt-' . $type . ( $is_sub ? ' is-sub' : '' ) . ( $subs ? ' has-subs' : '' ) . ( 'visual' === $type ? ' is-visual' : '' );
		if ( $locked ) {
			$tip .= ( $tip ? ' ' : '' ) . $locked;
		}

		// A value chosen in Settings that isn't one of the buttons here still shows, selected.
		if ( in_array( $type, array( 'segmented', 'visual' ), true ) && ! isset( $item['choices'][ (string) $value ] ) ) {
			$fields                               = ADVDW_Settings::fields();
			$item['choices'][ (string) $value ] = isset( $fields[ $key ]['choices'][ $value ] ) ? $fields[ $key ]['choices'][ $value ] : (string) $value;
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<div class="advdw-opt-main">
				<div class="advdw-opt-head">
					<?php if ( ! empty( $item['icon'] ) ) : ?>
						<span class="advdw-opt-icon" aria-hidden="true"><?php ADVDW_Icons::render( $item['icon'] ); ?></span>
					<?php endif; ?>
					<?php if ( $group ) : ?>
						<span class="advdw-opt-label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $item['label'] ); ?></span>
					<?php else : ?>
						<label class="advdw-opt-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $item['label'] ); ?></label>
					<?php endif; ?>
					<?php if ( ! empty( $item['alpha'] ) ) : ?>
						<?php echo wp_kses( ADVDW_Connections::alpha_badge(), array( 'span' => array( 'class' => true ) ) ); ?>
					<?php endif; ?>
					<?php if ( $tip ) : ?>
						<span class="advdw-tip-wrap">
							<button type="button" class="advdw-tip-button" aria-expanded="false" aria-controls="<?php echo esc_attr( $tip_id ); ?>">
								<span aria-hidden="true">i</span>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: setting name */
									echo esc_html( sprintf( __( 'About "%s"', 'telltale-dashboard-widgets' ), $item['label'] ) );
									?>
								</span>
							</button>
							<span class="advdw-tip" id="<?php echo esc_attr( $tip_id ); ?>" role="note" hidden><?php echo wp_kses( $tip, self::tip_tags() ); ?></span>
						</span>
					<?php endif; ?>
				</div>
				<div class="advdw-opt-control">
					<?php self::render_control( $item, $id, $name, $value ); ?>
				</div>
			</div>
			<?php if ( $subs ) : ?>
				<div class="advdw-opt-subs" data-if="<?php echo esc_attr( $key ); ?>">
					<?php foreach ( $subs as $sub ) : ?>
						<?php self::render_row( $sub, true ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function tip_tags() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
		);
	}

	private static function render_control( $item, $id, $name, $value ) {
		$key = $item['key'];
		switch ( $item['type'] ) {
			case 'switch':
				?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
				<input type="checkbox" class="advdw-switch" role="switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" data-key="<?php echo esc_attr( $key ); ?>" <?php checked( (bool) $value ); ?>>
				<?php
				break;

			case 'segmented':
			case 'visual':
				?>
				<div class="advdw-segmented<?php echo 'visual' === $item['type'] ? ' advdw-segmented-visual' : ''; ?>" role="radiogroup" aria-labelledby="<?php echo esc_attr( $id ); ?>-label">
					<?php foreach ( $item['choices'] as $choice => $label ) : ?>
						<label class="advdw-segment">
							<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $choice ); ?>" <?php checked( (string) $value, (string) $choice ); ?>>
							<span class="advdw-segment-face">
								<?php if ( ! empty( $item['preview'] ) ) : ?>
									<?php self::render_preview( $item['preview'], (string) $choice ); ?>
								<?php endif; ?>
								<span class="advdw-segment-label"><?php echo esc_html( $label ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php
				break;

			case 'chips':
				?>
				<div class="advdw-chips" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>-label">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[]" value="">
					<?php foreach ( $item['choices'] as $choice => $label ) : ?>
						<label class="advdw-chip">
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $choice ); ?>" <?php checked( in_array( $choice, (array) $value, true ) ); ?>>
							<span><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php
				break;

			case 'email':
				?>
				<input type="text" inputmode="email" class="regular-text advdw-opt-input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $item['placeholder'] ); ?>" autocomplete="email">
				<?php
				break;

			case 'number':
				?>
				<span class="advdw-opt-unit">
					<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" min="<?php echo (int) $item['min']; ?>" max="<?php echo (int) $item['max']; ?>">
					<?php echo esc_html( $item['suffix'] ); ?>
				</span>
				<?php
				break;

			case 'time':
				?>
				<input type="time" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
				<?php
				break;
		}
	}

	/** Small drawings for visual choices: dashboard columns and site tag styles. */
	private static function render_preview( $kind, $choice ) {
		if ( 'cols' === $kind ) {
			$n = 'auto' === $choice ? 0 : (int) $choice;
			echo '<span class="advdw-mini advdw-mini-cols" aria-hidden="true">';
			if ( $n ) {
				echo str_repeat( '<i></i>', $n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
			} else {
				echo '<i></i><i></i><i class="is-faint"></i>';
			}
			echo '</span>';
			return;
		}
		echo '<span class="advdw-mini advdw-mini-tag advdw-mini-tag-' . esc_attr( $choice ) . '" aria-hidden="true"><b></b></span>';
	}

	/* ------------------------------------------------------------------
	 * Saving
	 * ------------------------------------------------------------------ */

	/** Saves one step's choices; "finish" or "close" also puts the banner away. */
	public static function ajax_save() {
		check_ajax_referer( 'advdw_setup' );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( advdw_capability() ) ) {
			wp_send_json_error( array( 'errorMessage' => __( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is cleaned by the settings schema below.
		$values  = isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array();
		$allowed = self::keys();
		$changes = array();
		foreach ( $values as $key => $value ) {
			$key = (string) $key;
			if ( ! in_array( $key, $allowed, true ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				// Lists of choices (kinds of error); anything that isn't a plain value is dropped.
				$changes[ $key ] = array_values( array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
				continue;
			}
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			if ( 'enabled_for' === $key ) {
				ADVDW_Settings::set_access( (string) $value );
			} elseif ( 'remote_updates' === $key ) {
				if ( self::offers_remote_updates() ) {
					ADVDW_Connections::apply_update_choice( '1' === (string) $value );
				}
			} else {
				$changes[ $key ] = (string) $value;
			}
		}
		if ( ! empty( $_POST['finish'] ) ) {
			$changes['hide_settings_widget'] = true;
		}
		if ( $changes ) {
			ADVDW_Settings::set( $changes );
		}
		wp_send_json_success();
	}
}
