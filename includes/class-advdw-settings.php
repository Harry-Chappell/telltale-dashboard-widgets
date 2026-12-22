<?php
/**
 * Settings → Telltale Widgets.
 *
 * Everything that talks to a third-party service, sends email, or changes
 * how WordPress behaves is opt-in and off by default. The page is split
 * into tabs; each tab saves only its own settings.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Settings {

	const OPTION = 'advdw_settings';
	const PAGE   = 'telltale-dashboard-widgets';

	/** Widgets an administrator can also show to other roles. Others show server details or need admin rights. */
	const SHAREABLE_WIDGETS = array( 'advdw_content', 'advdw_notes', 'advdw_notices' );

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ADVDW_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/* ------------------------------------------------------------------
	 * Schema: types and defaults. Used on every request, before init, so
	 * nothing here is translated. Labels live in fields().
	 * ------------------------------------------------------------------ */

	/**
	 * @return array key => [ type, default, tab, choices (for select/multi) ]
	 */
	public static function schema() {
		return array(
			// Dashboard.
			'hide_core_widgets'     => array( 'bool', true, 'dashboard' ),
			'hide_settings_widget'  => array( 'bool', false, 'dashboard' ),
			'dashboard_columns'     => array( 'select', 'auto', 'dashboard', array( 'auto', '1', '2', '3', '4' ) ),
			'dark_mode'             => array( 'bool', false, 'dashboard' ),
			'ai_prompt'             => array( 'bool', true, 'dashboard' ),
			'widget_roles'          => array( 'roles', array(), 'dashboard' ),

			// Emails & alerts.
			'alert_recipients'      => array( 'emails', '', 'alerts' ),
			'error_alerts'          => array( 'bool', false, 'alerts' ),
			'error_alert_levels'    => array( 'multi', array( 'fatal', 'database' ), 'alerts', array( 'fatal', 'warning', 'notice', 'deprecated', 'database', 'other' ) ),
			'error_alert_frequency' => array( 'select', 'hourly', 'alerts', array( 'hourly', 'twicedaily', 'daily' ) ),
			'log_size_alert'        => array( 'bool', false, 'alerts' ),
			'log_size_limit'        => array( 'int', 100, 'alerts', array( 1, 10240 ) ),
			'update_email_new'      => array( 'bool', false, 'alerts' ),
			'update_email_summary'  => array( 'select', 'off', 'alerts', array( 'off', 'weekly', 'monthly' ) ),
			'wp_emails_off'         => array( 'multi', array(), 'alerts', array( 'core', 'plugin', 'theme', 'notify' ) ),

			// Updates.
			'update_delay_days'     => array( 'int', 0, 'updates', array( 0, 30 ) ),
			'update_window'         => array( 'bool', false, 'updates' ),
			'update_window_start'   => array( 'time', '03:00', 'updates' ),
			'core_auto_updates'     => array( 'select', 'wordpress', 'updates', array( 'wordpress', 'minor', 'all', 'none' ) ),
			'translation_updates'   => array( 'select', 'wordpress', 'updates', array( 'wordpress', 'on', 'off' ) ),
			'abandoned_check'       => array( 'bool', true, 'updates' ),

			// Site.
			'site_tag'              => array( 'bool', false, 'site' ),
			'site_tag_label'        => array( 'select', 'auto', 'site', array( 'auto', 'live', 'staging', 'development', 'local', 'testing', 'custom' ) ),
			'site_tag_text'         => array( 'text', '', 'site' ),
			'site_tag_color'        => array( 'color', '', 'site' ),
			'site_tag_front'        => array( 'select', 'none', 'site', array( 'none', 'frame', 'banner', 'ribbon', 'circle' ) ),
			'site_tag_front_who'    => array( 'select', 'loggedin', 'site', array( 'loggedin', 'everyone' ) ),
			'site_tag_adminbar'     => array( 'bool', true, 'site' ),
			'maintenance_mode'      => array( 'bool', false, 'site' ),
			'maintenance_heading'   => array( 'text', '', 'site' ),
			'maintenance_message'   => array( 'textarea', '', 'site' ),
			'maintenance_bypass'    => array( 'select', 'admins', 'site', array( 'admins', 'loggedin' ) ),
			'publish_missed'        => array( 'bool', false, 'site' ),
			'revisions_limit'       => array( 'select', 'wordpress', 'site', array( 'wordpress', '0', '3', '5', '10', '20', '50' ) ),
			'disable_comments'      => array( 'bool', false, 'site' ),
			'disable_emojis'        => array( 'bool', false, 'site' ),
			'disable_embeds'        => array( 'bool', false, 'site' ),

			// Activity log.
			'activity_log'          => array( 'bool', false, 'activity' ),
			'activity_keep_days'    => array( 'select', '90', 'activity', array( '0', '30', '90', '180', '365' ) ),
			'activity_max_rows'     => array( 'select', '10000', 'activity', array( '0', '1000', '5000', '10000', '50000' ) ),
			'activity_record_ip'    => array( 'bool', false, 'activity' ),

			// External services.
			'ip_lookup'             => array( 'bool', false, 'services' ),
			'rdap_lookup'           => array( 'bool', false, 'services' ),
			'php_releases'          => array( 'bool', false, 'services' ),
			'doh_fallback'          => array( 'bool', false, 'services' ),
			'pagespeed'             => array( 'bool', false, 'services' ),
			'pagespeed_key'         => array( 'text', '', 'services' ),
		);
	}

	public static function defaults() {
		$defaults = array();
		foreach ( self::schema() as $key => $def ) {
			$defaults[ $key ] = $def[1];
		}
		return $defaults;
	}

	/** @return array All saved settings over the defaults. */
	public static function all() {
		static $cache = null;
		$saved = get_option( self::OPTION, array() );
		if ( null !== $cache && $cache[0] === $saved ) {
			return $cache[1];
		}
		$all   = wp_parse_args( (array) $saved, self::defaults() );
		$cache = array( $saved, $all );
		return $all;
	}

	/**
	 * A setting's value, typed as in schema().
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all   = self::all();
		$value = isset( $all[ $key ] ) ? $all[ $key ] : null;
		return apply_filters( 'advdw_setting_' . $key, $value );
	}

	/**
	 * Whether a setting is on. Each can also be forced with a filter,
	 * e.g. add_filter( 'advdw_enable_ip_lookup', '__return_true' ).
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public static function enabled( $key ) {
		$all   = self::all();
		$value = ! empty( $all[ $key ] );

		$legacy = array(
			'hide_core_widgets'    => 'advdw_hide_core_widgets',
			'disable_comments'     => 'advdw_disable_comments',
			'hide_settings_widget' => 'advdw_hide_settings_widget',
			'ip_lookup'            => 'advdw_enable_ip_lookup',
			'rdap_lookup'          => 'advdw_enable_rdap_lookup',
			'php_releases'         => 'advdw_enable_php_releases',
			'doh_fallback'         => 'advdw_enable_doh_fallback',
		);
		$filter = isset( $legacy[ $key ] ) ? $legacy[ $key ] : 'advdw_enable_' . $key;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Always advdw_enable_{key}, or one of this plugin's earlier advdw_ filter names.
		return (bool) apply_filters( $filter, $value );
	}

	/**
	 * Change some settings and save. Runs them through sanitize(), so
	 * unknown keys and bad values are dropped.
	 *
	 * @param array $changes key => value.
	 */
	public static function set( $changes ) {
		$saved = (array) get_option( self::OPTION, array() );
		$clean = self::sanitize_values( $changes, array_keys( $changes ) );
		update_option( self::OPTION, array_merge( $saved, $clean ) );
	}

	/**
	 * Set "Enable for" from one of access_choices()' values (the setup uses this).
	 *
	 * @param string $value 'admins', 'user:{id}' or 'ip:{address}'.
	 */
	public static function set_access( $value ) {
		$access = self::sanitize_access( $value );
		$saved  = (array) get_option( self::OPTION, array() );
		update_option(
			self::OPTION,
			array_merge(
				$saved,
				array(
					'enabled_for'  => $access['scope'],
					'enabled_user' => $access['user'],
					'enabled_ip'   => $access['ip'],
				)
			)
		);
	}

	/** @return string[] Addresses that alerts go to (the site's admin email if none are set). */
	public static function recipients() {
		$list = array_filter( array_map( 'trim', explode( ',', (string) self::get( 'alert_recipients' ) ) ), 'is_email' );
		return $list ? array_values( $list ) : array( get_option( 'admin_email' ) );
	}

	/* ------------------------------------------------------------------
	 * Labels
	 * ------------------------------------------------------------------ */

	/** @return array tab => title */
	public static function tabs() {
		return array(
			'dashboard' => __( 'Dashboard', 'telltale-dashboard-widgets' ),
			'alerts'    => __( 'Emails & alerts', 'telltale-dashboard-widgets' ),
			'updates'   => __( 'Updates', 'telltale-dashboard-widgets' ),
			'site'      => __( 'Site', 'telltale-dashboard-widgets' ),
			'activity'  => __( 'Activity log', 'telltale-dashboard-widgets' ),
			'services'  => __( 'External services', 'telltale-dashboard-widgets' ),
			'transfer'  => __( 'Import & export', 'telltale-dashboard-widgets' ),
		);
	}

	/**
	 * Sections within each tab.
	 *
	 * @return array id => [ tab, title, intro ]
	 */
	public static function sections() {
		return array(
			'dashboard'   => array( 'dashboard', __( 'Dashboard', 'telltale-dashboard-widgets' ), '' ),
			'roles'       => array( 'dashboard', __( 'Who sees which widgets', 'telltale-dashboard-widgets' ), __( 'Administrators see every widget. You can also show these widgets to other roles. The rest show server details or controls that need administrator rights, so they stay with administrators.', 'telltale-dashboard-widgets' ) ),
			'alerts'      => array( 'alerts', __( 'Alerts', 'telltale-dashboard-widgets' ), __( 'Emails are only sent for the alerts you turn on here.', 'telltale-dashboard-widgets' ) ),
			'update_mail' => array( 'alerts', __( 'Update emails', 'telltale-dashboard-widgets' ), '' ),
			'wp_mail'     => array( 'alerts', __( 'WordPress\'s own update emails', 'telltale-dashboard-widgets' ), __( 'WordPress emails the site\'s admin address after automatic updates. Untick any you don\'t want.', 'telltale-dashboard-widgets' ) ),
			'auto'        => array( 'updates', __( 'Automatic updates', 'telltale-dashboard-widgets' ), __( 'These only affect plugins and themes you\'ve set to update automatically, and WordPress itself. Nothing is updated automatically that wasn\'t before.', 'telltale-dashboard-widgets' ) ),
			'core'        => array( 'updates', __( 'WordPress and translations', 'telltale-dashboard-widgets' ), '' ),
			'plugins'     => array( 'updates', __( 'Plugin checks', 'telltale-dashboard-widgets' ), '' ),
			'tag'         => array( 'site', __( 'Site tag', 'telltale-dashboard-widgets' ), __( 'Label this site, for example "Staging", so it\'s never mistaken for another copy.', 'telltale-dashboard-widgets' ) ),
			'maintenance' => array( 'site', __( 'Maintenance mode', 'telltale-dashboard-widgets' ), '' ),
			'content'     => array( 'site', __( 'Content', 'telltale-dashboard-widgets' ), '' ),
			'trims'       => array( 'site', __( 'Speed', 'telltale-dashboard-widgets' ), __( 'Small front-end savings. Each removes a script most sites don\'t need.', 'telltale-dashboard-widgets' ) ),
			'activity'    => array( 'activity', __( 'Activity log', 'telltale-dashboard-widgets' ), __( 'Records logins, failed logins, and changes to plugins, themes, users, settings and published content. It\'s off by default and stored in its own database table.', 'telltale-dashboard-widgets' ) ),
			'services'    => array( 'services', __( 'External services', 'telltale-dashboard-widgets' ), __( 'These optional features send a small amount of information to a third-party service. Each one is off until you turn it on. Results are cached, and nothing is sent until a widget needs the data.', 'telltale-dashboard-widgets' ) ),
		);
	}

	/**
	 * Labels, descriptions and choices: key => [ section, label, description, choices ].
	 *
	 * @return array
	 */
	public static function fields() {
		$link = function ( $url, $text ) {
			return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
		};
		$env  = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';

		return array(
			'hide_core_widgets'     => array(
				'section'     => 'dashboard',
				'label'       => __( 'Start with WordPress\'s widgets hidden', 'telltale-dashboard-widgets' ),
				'description' => __( 'The "Welcome to WordPress" panel and WordPress\'s At a Glance, Activity, Quick Draft, Site Health Status and Events & News widgets start hidden, since this plugin covers the same information. Each person can switch them back on in Screen Options, at the top right of the Dashboard. Widgets from other plugins are not affected.', 'telltale-dashboard-widgets' ),
			),
			'hide_settings_widget'  => array(
				'section'     => 'dashboard',
				'label'       => __( 'Hide the welcome banner', 'telltale-dashboard-widgets' ),
				'description' => __( 'Hides the welcome banner at the top of the dashboard. Untick this to show it again.', 'telltale-dashboard-widgets' ),
			),
			'dashboard_columns'     => array(
				'section'     => 'dashboard',
				'label'       => __( 'Dashboard columns', 'telltale-dashboard-widgets' ),
				'description' => __( 'The most columns the dashboard uses. Narrower screens use fewer, and widgets are spread so the columns end up about the same height.', 'telltale-dashboard-widgets' ),
				'choices'     => array(
					'auto' => __( 'Automatic (up to 4)', 'telltale-dashboard-widgets' ),
					'1'    => __( '1 column', 'telltale-dashboard-widgets' ),
					'2'    => __( '2 columns', 'telltale-dashboard-widgets' ),
					'3'    => __( '3 columns', 'telltale-dashboard-widgets' ),
					'4'    => __( '4 columns', 'telltale-dashboard-widgets' ),
				),
			),
			'dark_mode'             => array(
				'section'     => 'dashboard',
				'label'       => __( 'Offer a dark mode', 'telltale-dashboard-widgets' ),
				'description' => __( 'Adds a light/dark switch to the toolbar and each person\'s profile. Everyone starts in light mode, whatever their computer is set to, until they choose otherwise.', 'telltale-dashboard-widgets' ),
			),
			'ai_prompt'             => array(
				'section'     => 'dashboard',
				'label'       => __( 'Show "Copy AI prompt"', 'telltale-dashboard-widgets' ),
				'description' => __( 'A link at the foot of the System Overview that copies everything Telltale has flagged, written as a prompt you can paste into an AI assistant to plan and fix it. Nothing is sent anywhere: it only goes to your clipboard. Only administrators see it.', 'telltale-dashboard-widgets' ),
			),
			'widget_roles'          => array(
				'section' => 'roles',
				'label'   => __( 'Show to', 'telltale-dashboard-widgets' ),
			),

			'alert_recipients'      => array(
				'section'     => 'alerts',
				'label'       => __( 'Send alerts to', 'telltale-dashboard-widgets' ),
				/* translators: %s: email address */
				'description' => sprintf( __( 'One or more email addresses, separated by commas. Leave empty to use the site\'s admin email (%s).', 'telltale-dashboard-widgets' ), get_option( 'admin_email' ) ),
			),
			'error_alerts'          => array(
				'section'     => 'alerts',
				'label'       => __( 'New errors', 'telltale-dashboard-widgets' ),
				'description' => __( 'Email when new entries of the chosen kinds appear in the PHP error log. Repeats of the same message are grouped into one email.', 'telltale-dashboard-widgets' ),
			),
			'error_alert_levels'    => array(
				'section' => 'alerts',
				'label'   => __( 'Error types', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'fatal'      => __( 'Fatal errors', 'telltale-dashboard-widgets' ),
					'database'   => __( 'Database errors', 'telltale-dashboard-widgets' ),
					'warning'    => __( 'Warnings', 'telltale-dashboard-widgets' ),
					'notice'     => __( 'Notices', 'telltale-dashboard-widgets' ),
					'deprecated' => __( 'Deprecated', 'telltale-dashboard-widgets' ),
					'other'      => __( 'Other', 'telltale-dashboard-widgets' ),
				),
			),
			'error_alert_frequency' => array(
				'section' => 'alerts',
				'label'   => __( 'Check for new errors', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'hourly'     => __( 'Every hour', 'telltale-dashboard-widgets' ),
					'twicedaily' => __( 'Twice a day', 'telltale-dashboard-widgets' ),
					'daily'      => __( 'Once a day', 'telltale-dashboard-widgets' ),
				),
			),
			'log_size_alert'        => array(
				'section'     => 'alerts',
				'label'       => __( 'Large error log', 'telltale-dashboard-widgets' ),
				'description' => __( 'Email once when the PHP error log grows past the size below. A log that keeps growing can eventually fill the server\'s disk.', 'telltale-dashboard-widgets' ),
			),
			'log_size_limit'        => array(
				'section' => 'alerts',
				'label'   => __( 'Email when larger than', 'telltale-dashboard-widgets' ),
				'suffix'  => __( 'MB', 'telltale-dashboard-widgets' ),
			),
			'update_email_new'      => array(
				'section'     => 'update_mail',
				'label'       => __( 'New updates', 'telltale-dashboard-widgets' ),
				'description' => __( 'Email once a day when new updates are waiting. Each update is only mentioned once.', 'telltale-dashboard-widgets' ),
			),
			'update_email_summary'  => array(
				'section'     => 'update_mail',
				'label'       => __( 'Summary', 'telltale-dashboard-widgets' ),
				'description' => __( 'A short report: updates waiting and installed, errors logged, and anything flagged by the health and security checks.', 'telltale-dashboard-widgets' ),
				'choices'     => array(
					'off'     => __( 'Off', 'telltale-dashboard-widgets' ),
					'weekly'  => __( 'Weekly (Mondays)', 'telltale-dashboard-widgets' ),
					'monthly' => __( 'Monthly (1st of the month)', 'telltale-dashboard-widgets' ),
				),
			),
			'wp_emails_off'         => array(
				'section' => 'wp_mail',
				'label'   => __( 'Send', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'core'   => __( 'After WordPress updates itself', 'telltale-dashboard-widgets' ),
					'plugin' => __( 'After plugins update automatically', 'telltale-dashboard-widgets' ),
					'theme'  => __( 'After themes update automatically', 'telltale-dashboard-widgets' ),
					'notify' => __( 'When a new WordPress version needs installing by hand', 'telltale-dashboard-widgets' ),
				),
			),

			'update_delay_days'     => array(
				'section'     => 'auto',
				'label'       => __( 'Wait before updating', 'telltale-dashboard-widgets' ),
				'suffix'      => __( 'days', 'telltale-dashboard-widgets' ),
				'description' => __( 'How long a new plugin or theme release must have been out before it\'s installed automatically, so problems in it can be found and fixed first. 0 means no wait. Counted from when this site first saw the update. Updating by hand is never delayed.', 'telltale-dashboard-widgets' ),
			),
			'update_window'         => array(
				'section'     => 'auto',
				'label'       => __( 'Only at a set time', 'telltale-dashboard-widgets' ),
				'description' => __( 'Run automatic updates once a day at the time below, instead of whenever WordPress checks (about every 12 hours).', 'telltale-dashboard-widgets' ),
			),
			'update_window_start'   => array(
				'section'     => 'auto',
				'label'       => __( 'Update time', 'telltale-dashboard-widgets' ),
				/* translators: %s: timezone name */
				'description' => sprintf( __( 'In the site\'s timezone (%s).', 'telltale-dashboard-widgets' ), wp_timezone_string() ),
			),
			'core_auto_updates'     => array(
				'section' => 'core',
				'label'   => __( 'WordPress updates', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'wordpress' => __( 'Use WordPress\'s own setting (Dashboard → Updates)', 'telltale-dashboard-widgets' ),
					'minor'     => __( 'Security and maintenance releases only', 'telltale-dashboard-widgets' ),
					'all'       => __( 'All releases, including major versions', 'telltale-dashboard-widgets' ),
					'none'      => __( 'Never update automatically (not recommended)', 'telltale-dashboard-widgets' ),
				),
			),
			'translation_updates'   => array(
				'section' => 'core',
				'label'   => __( 'Translation updates', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'wordpress' => __( 'WordPress default (on)', 'telltale-dashboard-widgets' ),
					'on'        => __( 'Always install automatically', 'telltale-dashboard-widgets' ),
					'off'       => __( 'Never install automatically', 'telltale-dashboard-widgets' ),
				),
			),
			'abandoned_check'       => array(
				'section'     => 'plugins',
				'label'       => __( 'Flag abandoned plugins', 'telltale-dashboard-widgets' ),
				'description' => __( 'Once a week, asks WordPress.org about each plugin from its directory, and flags any that have been closed or not updated for two years.', 'telltale-dashboard-widgets' ),
			),

			'site_tag'              => array(
				'section'     => 'tag',
				'label'       => __( 'Show a site tag', 'telltale-dashboard-widgets' ),
				'description' => __( 'A coloured label, such as LIVE or STAGING, that shows which copy of the site you\'re on, so changes don\'t go to the live site by mistake. It sits in the toolbar, and on the site itself if you choose below. Telltale Console shows it too.', 'telltale-dashboard-widgets' ),
			),
			'site_tag_label'        => array(
				'section' => 'tag',
				'label'   => __( 'Tag', 'telltale-dashboard-widgets' ),
				'choices' => array(
					/* translators: %s: environment type, e.g. "staging" */
					'auto'        => sprintf( __( 'From WordPress\'s environment type (currently "%s")', 'telltale-dashboard-widgets' ), $env ),
					'live'        => __( 'Live', 'telltale-dashboard-widgets' ),
					'staging'     => __( 'Staging', 'telltale-dashboard-widgets' ),
					'development' => __( 'Development', 'telltale-dashboard-widgets' ),
					'local'       => __( 'Local', 'telltale-dashboard-widgets' ),
					'testing'     => __( 'Testing', 'telltale-dashboard-widgets' ),
					'custom'      => __( 'Custom text…', 'telltale-dashboard-widgets' ),
				),
			),
			'site_tag_text'         => array(
				'section' => 'tag',
				'label'   => __( 'Custom text', 'telltale-dashboard-widgets' ),
			),
			'site_tag_color'        => array(
				'section'     => 'tag',
				'label'       => __( 'Colour', 'telltale-dashboard-widgets' ),
				'description' => __( 'Leave empty to use the tag\'s usual colour: red for live, orange for staging, blue for development and local.', 'telltale-dashboard-widgets' ),
			),
			'site_tag_adminbar'     => array(
				'section'     => 'tag',
				'label'       => __( 'Tint the toolbar', 'telltale-dashboard-widgets' ),
				'description' => __( 'Colours the whole toolbar in the tag\'s colour, not just the tag.', 'telltale-dashboard-widgets' ),
			),
			'site_tag_front'        => array(
				'section' => 'tag',
				'label'   => __( 'On the site', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'none'   => __( 'Don\'t show', 'telltale-dashboard-widgets' ),
					'frame'  => __( 'Frame around the page', 'telltale-dashboard-widgets' ),
					'banner' => __( 'Banner along the bottom', 'telltale-dashboard-widgets' ),
					'ribbon' => __( 'Corner ribbon', 'telltale-dashboard-widgets' ),
					'circle' => __( 'Floating circle', 'telltale-dashboard-widgets' ),
				),
			),
			'site_tag_front_who'    => array(
				'section' => 'tag',
				'label'   => __( 'Shown to', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'loggedin' => __( 'Logged-in users only', 'telltale-dashboard-widgets' ),
					'everyone' => __( 'Everyone, including visitors', 'telltale-dashboard-widgets' ),
				),
			),
			'maintenance_mode'      => array(
				'section'     => 'maintenance',
				'label'       => __( 'Maintenance mode', 'telltale-dashboard-widgets' ),
				'description' => __( 'Visitors see a "back soon" page instead of the site. Search engines are told it\'s temporary (HTTP 503), so rankings aren\'t affected. The login page and admin keep working.', 'telltale-dashboard-widgets' ),
			),
			'maintenance_heading'   => array(
				'section'     => 'maintenance',
				'label'       => __( 'Heading', 'telltale-dashboard-widgets' ),
				'placeholder' => __( 'We\'ll be back soon', 'telltale-dashboard-widgets' ),
			),
			'maintenance_message'   => array(
				'section'     => 'maintenance',
				'label'       => __( 'Message', 'telltale-dashboard-widgets' ),
				'placeholder' => __( 'We\'re doing some maintenance. Please check back shortly.', 'telltale-dashboard-widgets' ),
			),
			'maintenance_bypass'    => array(
				'section' => 'maintenance',
				'label'   => __( 'Who can still see the site', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'admins'   => __( 'Administrators', 'telltale-dashboard-widgets' ),
					'loggedin' => __( 'Anyone logged in', 'telltale-dashboard-widgets' ),
				),
			),
			'publish_missed'        => array(
				'section'     => 'content',
				'label'       => __( 'Publish missed scheduled posts', 'telltale-dashboard-widgets' ),
				'description' => __( 'WordPress publishes scheduled posts when someone visits the site, so on quiet sites they can be late or show "Missed schedule". This checks every few minutes and publishes any that are overdue.', 'telltale-dashboard-widgets' ),
			),
			'revisions_limit'       => array(
				'section'     => 'content',
				'label'       => __( 'Revisions to keep', 'telltale-dashboard-widgets' ),
				'description' => __( 'The most revisions kept for each post or page. Older ones are removed the next time it\'s saved. To remove extra revisions straight away, use the Database section of the De-bloat widget, which appears on the dashboard when there\'s something to clean up.', 'telltale-dashboard-widgets' ),
				'choices'     => array(
					'wordpress' => __( 'WordPress default (all)', 'telltale-dashboard-widgets' ),
					'0'         => __( 'None', 'telltale-dashboard-widgets' ),
					'3'         => '3',
					'5'         => '5',
					'10'        => '10',
					'20'        => '20',
					'50'        => '50',
				),
			),
			'disable_comments'      => array(
				'section'     => 'content',
				'label'       => __( 'Disable comments site-wide', 'telltale-dashboard-widgets' ),
				'description' => __( 'Closes comments and pingbacks on every post type, hides existing comments on the site, and removes Comments from the admin menu and toolbar. Existing comments are kept, so turning this off brings everything back.', 'telltale-dashboard-widgets' ),
			),
			'disable_emojis'        => array(
				'section'     => 'trims',
				'label'       => __( 'Remove the emoji script', 'telltale-dashboard-widgets' ),
				'description' => __( 'WordPress adds a script and styles to every page so emoji look the same in very old browsers. Modern browsers show emoji themselves.', 'telltale-dashboard-widgets' ),
			),
			'disable_embeds'        => array(
				'section'     => 'trims',
				'label'       => __( 'Remove the embed script', 'telltale-dashboard-widgets' ),
				'description' => __( 'Stops other WordPress sites embedding your posts as cards, which saves a script on every page. Embedding YouTube videos and similar in your own posts still works.', 'telltale-dashboard-widgets' ),
			),

			'activity_log'          => array(
				'section'     => 'activity',
				'label'       => __( 'Record activity', 'telltale-dashboard-widgets' ),
				'description' => __( 'Shows recent activity in a dashboard widget and in full under Tools → Activity Log.', 'telltale-dashboard-widgets' ),
			),
			'activity_keep_days'    => array(
				'section' => 'activity',
				'label'   => __( 'Keep entries for', 'telltale-dashboard-widgets' ),
				'choices' => array(
					'30'  => __( '30 days', 'telltale-dashboard-widgets' ),
					'90'  => __( '90 days', 'telltale-dashboard-widgets' ),
					'180' => __( '6 months', 'telltale-dashboard-widgets' ),
					'365' => __( '1 year', 'telltale-dashboard-widgets' ),
					'0'   => __( 'Forever', 'telltale-dashboard-widgets' ),
				),
			),
			'activity_max_rows'     => array(
				'section'     => 'activity',
				'label'       => __( 'Keep at most', 'telltale-dashboard-widgets' ),
				'description' => __( 'When the log is full, the oldest entries are removed first. Each entry takes up around 0.3 KB, so 10,000 entries is about 3 MB.', 'telltale-dashboard-widgets' ),
				'choices'     => array(
					'1000'  => __( '1,000 entries', 'telltale-dashboard-widgets' ),
					'5000'  => __( '5,000 entries', 'telltale-dashboard-widgets' ),
					'10000' => __( '10,000 entries', 'telltale-dashboard-widgets' ),
					'50000' => __( '50,000 entries', 'telltale-dashboard-widgets' ),
					'0'     => __( 'No limit', 'telltale-dashboard-widgets' ),
				),
			),
			'activity_record_ip'    => array(
				'section'     => 'activity',
				'label'       => __( 'Record IP addresses', 'telltale-dashboard-widgets' ),
				'description' => __( 'Stores the IP address with each login and failed login. This is personal data, so mention it in your privacy policy if you turn it on.', 'telltale-dashboard-widgets' ),
			),

			'ip_lookup'             => array(
				'section'     => 'services',
				'label'       => __( 'Hosting location', 'telltale-dashboard-widgets' ),
				/* translators: %s: service name */
				'description' => sprintf( __( 'Looks up your server\'s public IP address, location and network provider using %s. Your server\'s IP address is shared with this service.', 'telltale-dashboard-widgets' ), $link( 'https://ipinfo.io/', 'ipinfo.io' ) ) . ' ' . $link( 'https://ipinfo.io/privacy-policy', __( 'Privacy policy', 'telltale-dashboard-widgets' ) ),
			),
			'rdap_lookup'           => array(
				'section'     => 'services',
				'label'       => __( 'Domain registration details', 'telltale-dashboard-widgets' ),
				/* translators: %s: service name */
				'description' => sprintf( __( 'Fetches registrar, registration and expiry dates for your domain from your domain\'s registry, found using %s. Your site\'s domain name is shared with the registry.', 'telltale-dashboard-widgets' ), $link( 'https://www.iana.org/domains/root/db', 'IANA' ) ),
			),
			'php_releases'          => array(
				'section'     => 'services',
				'label'       => __( 'Latest PHP releases', 'telltale-dashboard-widgets' ),
				/* translators: %s: service name */
				'description' => sprintf( __( 'Checks your PHP version against the latest release and support dates for its branch, using %s. No site details are sent, but php.net receives your server\'s IP address with the request.', 'telltale-dashboard-widgets' ), $link( 'https://www.php.net/supported-versions.php', 'php.net' ) ),
			),
			'doh_fallback'          => array(
				'section'     => 'services',
				'label'       => __( 'DNS lookup fallback', 'telltale-dashboard-widgets' ),
				/* translators: %s: service name */
				'description' => sprintf( __( 'DNS records are normally looked up with your server\'s own resolver. If that isn\'t available, use %s instead. Your site\'s domain and email sending domain are shared.', 'telltale-dashboard-widgets' ), $link( 'https://one.one.one.one/', 'Cloudflare DNS-over-HTTPS' ) ),
			),
			'pagespeed'             => array(
				'section'     => 'services',
				'label'       => __( 'PageSpeed scores', 'telltale-dashboard-widgets' ),
				/* translators: %s: service name */
				'description' => sprintf( __( 'Tests your home page with %s when you click "Run test" in the Health Checks widget, and shows its performance score and Core Web Vitals. Your home page address is sent to Google. Only public sites can be tested.', 'telltale-dashboard-widgets' ), $link( 'https://pagespeed.web.dev/', 'Google PageSpeed Insights' ) ) . ' ' . $link( 'https://developers.google.com/terms', __( 'Terms', 'telltale-dashboard-widgets' ) ) . ' · ' . $link( 'https://policies.google.com/privacy', __( 'Privacy policy', 'telltale-dashboard-widgets' ) ),
			),
			'pagespeed_key'         => array(
				'section'     => 'services',
				'label'       => __( 'PageSpeed API key (optional)', 'telltale-dashboard-widgets' ),
				/* translators: %s: link to Google's instructions */
				'description' => sprintf( __( 'Without a key, Google shares a small allowance between everyone and tests sometimes fail. A free key from %s avoids that.', 'telltale-dashboard-widgets' ), $link( 'https://developers.google.com/speed/docs/insights/v5/get-started', __( 'Google', 'telltale-dashboard-widgets' ) ) ),
			),
		);
	}

	/* ------------------------------------------------------------------
	 * "Enable for": everyone, one user, or one IP address
	 * ------------------------------------------------------------------ */

	/**
	 * Who the plugin is switched on for.
	 *
	 * @return array{scope:string,user:int,ip:string} scope is 'admins' (default), 'user' or 'ip'.
	 */
	public static function access() {
		$settings = (array) get_option( self::OPTION, array() );
		$scope    = isset( $settings['enabled_for'] ) && in_array( $settings['enabled_for'], array( 'user', 'ip' ), true ) ? $settings['enabled_for'] : 'admins';
		return array(
			'scope' => $scope,
			'user'  => isset( $settings['enabled_user'] ) ? (int) $settings['enabled_user'] : 0,
			'ip'    => isset( $settings['enabled_ip'] ) ? (string) $settings['enabled_ip'] : '',
		);
	}

	/**
	 * The visitor's IP address. Uses REMOTE_ADDR only, since forwarded
	 * headers can be faked. Behind a proxy, filter 'advdw_client_ip'.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'advdw_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether the plugin is switched on for the current request.
	 *
	 * @return bool
	 */
	public static function active_for_current() {
		$access = self::access();
		switch ( $access['scope'] ) {
			case 'user':
				$active = $access['user'] && get_current_user_id() === $access['user'];
				break;
			case 'ip':
				$active = $access['ip'] && self::client_ip() === $access['ip'];
				break;
			default:
				$active = true;
		}
		return (bool) apply_filters( 'advdw_active_for_current', $active, $access );
	}

	/**
	 * Widgets the current user can see because of their role, for users
	 * who don't have the plugin's own capability.
	 *
	 * @return string[] Widget IDs.
	 */
	public static function shared_widgets_for_current() {
		if ( 'admins' !== self::access()['scope'] || ! is_user_logged_in() ) {
			return array();
		}
		$roles = (array) wp_get_current_user()->roles;
		$shown = array();
		foreach ( (array) self::get( 'widget_roles' ) as $widget => $allowed ) {
			if ( in_array( $widget, self::SHAREABLE_WIDGETS, true ) && array_intersect( $roles, (array) $allowed ) ) {
				$shown[] = $widget;
			}
		}
		return $shown;
	}

	/**
	 * Choices for the "Enable for" radios: value => label. Values carry the
	 * user ID or IP address, so saving keeps the current choice as it is.
	 * "Only me" and "Only my IP" use whoever is saving the form.
	 *
	 * @return array
	 */
	public static function access_choices() {
		$access  = self::access();
		$me      = wp_get_current_user();
		$ip      = self::client_ip();
		$choices = array( 'admins' => __( 'Administrators only', 'telltale-dashboard-widgets' ) );

		/* translators: %s: username */
		$choices[ 'user:' . $me->ID ] = sprintf( __( 'Only me (%s)', 'telltale-dashboard-widgets' ), $me->user_login );
		if ( 'user' === $access['scope'] && $access['user'] !== $me->ID ) {
			$other = get_userdata( $access['user'] );
			/* translators: %s: username */
			$choices[ 'user:' . $access['user'] ] = sprintf( __( 'Only %s', 'telltale-dashboard-widgets' ), $other ? $other->user_login : '#' . $access['user'] );
		}
		if ( $ip ) {
			/* translators: %s: IP address */
			$choices[ 'ip:' . $ip ] = sprintf( __( 'Only my IP address (%s)', 'telltale-dashboard-widgets' ), $ip );
		}
		if ( 'ip' === $access['scope'] && $access['ip'] !== $ip ) {
			/* translators: %s: IP address */
			$choices[ 'ip:' . $access['ip'] ] = sprintf( __( 'Only IP address %s', 'telltale-dashboard-widgets' ), $access['ip'] );
		}
		return $choices;
	}

	/** @return string The checked "Enable for" value. */
	public static function access_value() {
		$access = self::access();
		if ( 'user' === $access['scope'] ) {
			return 'user:' . $access['user'];
		}
		if ( 'ip' === $access['scope'] ) {
			return 'ip:' . $access['ip'];
		}
		return $access['scope'];
	}

	/**
	 * Radios for "Enable for", shared by the settings page and the welcome banner.
	 *
	 * @param string $id_prefix Prefix for input IDs.
	 * @param bool   $breaks    Line breaks between choices (settings page, where the plugin CSS isn't loaded).
	 */
	public static function render_access_radios( $id_prefix, $breaks = false ) {
		$current = self::access_value();
		$i       = 0;
		foreach ( self::access_choices() as $value => $label ) {
			$id = $id_prefix . '_' . ( $i++ );
			printf(
				'<label class="advdw-access-choice" for="%1$s"><input type="radio" id="%1$s" name="%2$s" value="%3$s" %4$s> %5$s</label>',
				esc_attr( $id ),
				esc_attr( self::OPTION . '[enabled_for]' ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $label )
			);
			if ( $breaks ) {
				echo '<br>';
			}
		}
	}

	public static function render_access_field() {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Enable for', 'telltale-dashboard-widgets' ); ?></legend>
			<?php self::render_access_radios( 'advdw_enabled_for', true ); ?>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Everyone else sees the standard WordPress dashboard, without this plugin\'s widgets, tools or welcome banner. Every administrator can still open this settings page to change it. If you pick an IP address and yours changes, the plugin switches off until you select the new one here.', 'telltale-dashboard-widgets' ); ?></p>
		<?php
	}

	/**
	 * Parse a posted "Enable for" value. Only "everyone", the person saving
	 * (or their IP), or the choice already saved are accepted.
	 *
	 * @param string $value Posted value.
	 * @return array{scope:string,user:int,ip:string}
	 */
	private static function sanitize_access( $value ) {
		$value = is_string( $value ) ? $value : 'admins';
		$old   = self::access();
		if ( 0 === strpos( $value, 'user:' ) ) {
			$id = (int) substr( $value, 5 );
			if ( $id && ( get_current_user_id() === $id || ( 'user' === $old['scope'] && $old['user'] === $id ) ) ) {
				return array( 'scope' => 'user', 'user' => $id, 'ip' => '' );
			}
		} elseif ( 0 === strpos( $value, 'ip:' ) ) {
			$ip = substr( $value, 3 );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) && ( self::client_ip() === $ip || ( 'ip' === $old['scope'] && $old['ip'] === $ip ) ) ) {
				return array( 'scope' => 'ip', 'user' => 0, 'ip' => $ip );
			}
		} elseif ( 'admins' === $value ) {
			return array( 'scope' => 'admins', 'user' => 0, 'ip' => '' );
		}
		return $old;
	}

	/**
	 * @param string $tab Optional tab.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		return admin_url( 'options-general.php?page=' . self::PAGE . ( $tab ? '&tab=' . $tab : '' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'telltale-dashboard-widgets' ) . '</a>' );
		return $links;
	}

	/* ------------------------------------------------------------------
	 * Settings API
	 * ------------------------------------------------------------------ */

	public static function register_page() {
		add_options_page(
			__( 'Telltale Widgets', 'telltale-dashboard-widgets' ),
			__( 'Telltale Widgets', 'telltale-dashboard-widgets' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/** @return string The tab being shown. */
	public static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which tab to show; nothing is changed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		return isset( self::tabs()[ $tab ] ) ? $tab : 'dashboard';
	}

	public static function register_settings() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		foreach ( self::sections() as $id => $section ) {
			add_settings_section(
				'advdw_' . $id,
				$section[1],
				function () use ( $section ) {
					if ( $section[2] ) {
						echo '<p>' . esc_html( $section[2] ) . '</p>';
					}
				},
				self::PAGE . '-' . $section[0]
			);
		}

		add_settings_field( 'advdw_enabled_for', __( 'Enable for', 'telltale-dashboard-widgets' ), array( __CLASS__, 'render_access_field' ), self::PAGE . '-dashboard', 'advdw_dashboard' );

		$sections = self::sections();
		foreach ( self::fields() as $key => $field ) {
			$tab = $sections[ $field['section'] ][0];
			add_settings_field(
				'advdw_' . $key,
				$field['label'],
				array( __CLASS__, 'render_field' ),
				self::PAGE . '-' . $tab,
				'advdw_' . $field['section'],
				array(
					'key'       => $key,
					'label_for' => in_array( self::schema()[ $key ][0], array( 'multi', 'roles' ), true ) ? '' : 'advdw_' . $key,
					'class'     => 'advdw-field-' . $key . ( isset( self::dependencies()[ $key ] ) ? ' advdw-sub-field' : '' ),
				)
			);
		}
	}

	/**
	 * Settings that only matter when another one is set: key => conditions,
	 * each [ other key, value it must have ] (true for a ticked box, or
	 * '!none' for "anything but none"). The settings page hides them until then.
	 *
	 * @return array
	 */
	public static function dependencies() {
		$on = function ( $key ) {
			return array( array( $key, true ) );
		};
		return array(
			'error_alert_levels'    => $on( 'error_alerts' ),
			'error_alert_frequency' => $on( 'error_alerts' ),
			'log_size_limit'        => $on( 'log_size_alert' ),
			'update_window_start'   => $on( 'update_window' ),
			'site_tag_label'        => $on( 'site_tag' ),
			'site_tag_text'         => array( array( 'site_tag', true ), array( 'site_tag_label', 'custom' ) ),
			'site_tag_color'        => $on( 'site_tag' ),
			'site_tag_adminbar'     => $on( 'site_tag' ),
			'site_tag_front'        => $on( 'site_tag' ),
			'site_tag_front_who'    => array( array( 'site_tag', true ), array( 'site_tag_front', '!none' ) ),
			'maintenance_heading'   => $on( 'maintenance_mode' ),
			'maintenance_message'   => $on( 'maintenance_mode' ),
			'maintenance_bypass'    => $on( 'maintenance_mode' ),
			'activity_keep_days'    => $on( 'activity_log' ),
			'activity_max_rows'     => $on( 'activity_log' ),
			'activity_record_ip'    => $on( 'activity_log' ),
			'pagespeed_key'         => $on( 'pagespeed' ),
		);
	}

	/**
	 * Keys of the settings that contact a third-party service.
	 *
	 * @return string[]
	 */
	public static function service_keys() {
		return array( 'ip_lookup', 'rdap_lookup', 'php_releases', 'doh_fallback' );
	}

	/**
	 * Clean one value for its schema type.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	private static function clean_value( $key, $value ) {
		$def     = self::schema()[ $key ];
		$choices = isset( $def[3] ) ? $def[3] : array();
		switch ( $def[0] ) {
			case 'bool':
				return ! empty( $value );
			case 'int':
				return max( $choices[0], min( $choices[1], (int) $value ) );
			case 'select':
				$value = (string) $value;
				return in_array( $value, $choices, true ) ? $value : $def[1];
			case 'multi':
				return array_values( array_intersect( $choices, array_map( 'strval', (array) $value ) ) );
			case 'time':
				return is_string( $value ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $def[1];
			case 'color':
				$color = sanitize_hex_color( (string) $value );
				return $color ? $color : '';
			case 'emails':
				$list = array_filter( array_map( 'trim', explode( ',', (string) $value ) ), 'is_email' );
				return implode( ', ', array_map( 'sanitize_email', $list ) );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'roles':
				$roles = array_keys( wp_roles()->roles );
				$clean = array();
				foreach ( (array) $value as $widget => $allowed ) {
					if ( in_array( $widget, self::SHAREABLE_WIDGETS, true ) ) {
						$allowed = array_values( array_intersect( $roles, (array) $allowed ) );
						if ( $allowed ) {
							$clean[ $widget ] = $allowed;
						}
					}
				}
				return $clean;
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * @param array    $input Raw values.
	 * @param string[] $keys  Keys to take from $input; missing booleans and lists count as empty.
	 * @return array
	 */
	private static function sanitize_values( $input, $keys ) {
		$schema = self::schema();
		$clean  = array();
		foreach ( $keys as $key ) {
			if ( ! isset( $schema[ $key ] ) ) {
				continue;
			}
			$type = $schema[ $key ][0];
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = self::clean_value( $key, $input[ $key ] );
			} elseif ( in_array( $type, array( 'bool', 'multi', 'roles' ), true ) ) {
				$clean[ $key ] = self::clean_value( $key, 'multi' === $type || 'roles' === $type ? array() : false );
			}
		}
		return $clean;
	}

	/** @return string[] Keys of the settings shown on a tab. */
	public static function tab_keys( $tab ) {
		return array_keys( wp_list_filter( self::schema(), array( 2 => $tab ) ) );
	}

	/**
	 * Sanitize callback. A tab's form only changes that tab's settings; the
	 * welcome banner only its own; anything else (import, code) only the
	 * keys it includes.
	 *
	 * @param mixed $input Posted or saved values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$saved = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );

		if ( ! empty( $input['_tab'] ) && isset( self::tabs()[ $input['_tab'] ] ) ) {
			$keys = self::tab_keys( $input['_tab'] );
			if ( 'alerts' === $input['_tab'] ) {
				// The form ticks the emails to send; what's stored is the ones turned off.
				// Emails another plugin already turns off keep their saved value.
				$on    = isset( $input['wp_emails_on'] ) ? array_map( 'strval', (array) $input['wp_emails_on'] ) : array();
				$taken = class_exists( 'ADVDW_Alerts' ) ? array_keys( ADVDW_Alerts::wp_email_owners() ) : array();
				$off   = array();
				foreach ( self::schema()['wp_emails_off'][3] as $choice ) {
					$was_off = in_array( $choice, (array) $saved['wp_emails_off'], true );
					if ( in_array( $choice, $taken, true ) ? $was_off : ! in_array( $choice, $on, true ) ) {
						$off[] = $choice;
					}
				}
				$input['wp_emails_off'] = $off;
			}
		} else {
			// Import or code: only the keys given change.
			$keys = array_keys( array_intersect_key( $input, self::schema() ) );
		}

		$clean = array_merge( $saved, self::sanitize_values( $input, $keys ) );

		// "Enable for" (kept as it is if the form didn't include it).
		if ( isset( $input['enabled_for'], $input['enabled_user'], $input['enabled_ip'] ) && in_array( $input['enabled_for'], array( 'admins', 'user', 'ip' ), true ) ) {
			// Already clean (WordPress can sanitize twice when the option is first added).
			$access = array(
				'scope' => $input['enabled_for'],
				'user'  => (int) $input['enabled_user'],
				'ip'    => filter_var( $input['enabled_ip'], FILTER_VALIDATE_IP ) ? $input['enabled_ip'] : '',
			);
		} else {
			$access = isset( $input['enabled_for'] ) ? self::sanitize_access( $input['enabled_for'] ) : self::access();
		}
		$clean['enabled_for']  = $access['scope'];
		$clean['enabled_user'] = $access['user'];
		$clean['enabled_ip']   = $access['ip'];

		// Only known keys are stored.
		$clean = array_intersect_key( $clean, array_merge( self::schema(), array_flip( array( 'enabled_for', 'enabled_user', 'enabled_ip' ) ) ) );

		// Drop cached lookups so the dashboard reflects the new settings straight away.
		delete_site_transient( 'advdw_geo' );
		delete_site_transient( 'advdw_php_branches' );
		delete_site_transient( 'advdw_domain_' . md5( ADVDW_DNS::site_host() ) );

		/**
		 * Fires after Telltale's settings are cleaned, before they're saved.
		 * Schedules are updated from here (see ADVDW_Alerts and ADVDW_Updates).
		 */
		do_action( 'advdw_settings_sanitized', $clean, $saved );

		return $clean;
	}

	/* ------------------------------------------------------------------
	 * Fields
	 * ------------------------------------------------------------------ */

	public static function render_field( $args ) {
		$key    = $args['key'];
		$field  = self::fields()[ $key ];
		$def    = self::schema()[ $key ];
		$value  = 'bool' === $def[0] ? self::enabled( $key ) : self::get( $key );
		$name   = self::OPTION . '[' . $key . ']';
		$id     = 'advdw_' . $key;
		$locked = self::locked_reason( $key );
		$allow  = array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) );

		switch ( $def[0] ) {
			case 'bool':
				?>
				<label for="<?php echo esc_attr( $id ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $value ); ?>>
					<?php esc_html_e( 'Enable', 'telltale-dashboard-widgets' ); ?>
				</label>
				<?php
				break;

			case 'select':
				?>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php disabled( self::blocked( $key ) ); ?>>
					<?php foreach ( $field['choices'] as $choice => $label ) : ?>
						<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( (string) $value, (string) $choice ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
				break;

			case 'multi':
				$taken = 'wp_emails_off' === $key ? ADVDW_Alerts::wp_email_owners() : array();
				?>
				<fieldset>
					<legend class="screen-reader-text"><?php echo esc_html( $field['label'] ); ?></legend>
					<?php foreach ( $field['choices'] as $choice => $label ) : ?>
						<?php
						// "Send" lists the emails that are on, so it's stored inverted.
						$on       = 'wp_emails_off' === $key ? ! in_array( $choice, (array) $value, true ) : in_array( $choice, (array) $value, true );
						$disabled = isset( $taken[ $choice ] );
						?>
						<label>
							<?php if ( 'wp_emails_off' === $key ) : ?>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION . '[wp_emails_on][]' ); ?>" value="<?php echo esc_attr( $choice ); ?>" <?php checked( $on && ! $disabled ); ?> <?php disabled( $disabled ); ?>>
							<?php else : ?>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $choice ); ?>" <?php checked( $on ); ?>>
							<?php endif; ?>
							<?php echo esc_html( $label ); ?>
							<?php if ( $disabled ) : ?>
								<span class="description">
									<?php
									/* translators: %s: plugin name */
									printf( esc_html__( '— turned off by %s', 'telltale-dashboard-widgets' ), esc_html( $taken[ $choice ] ) );
									?>
								</span>
							<?php endif; ?>
						</label><br>
					<?php endforeach; ?>
				</fieldset>
				<?php
				break;

			case 'roles':
				$roles = wp_roles()->get_names();
				unset( $roles['administrator'] );
				$titles = array(
					'advdw_content' => __( 'Content', 'telltale-dashboard-widgets' ),
					'advdw_notes'   => __( 'Notes', 'telltale-dashboard-widgets' ),
					'advdw_notices' => __( 'Notices', 'telltale-dashboard-widgets' ),
				);
				$disabled = 'admins' !== self::access()['scope'];
				?>
				<table class="widefat striped advdw-roles-table" style="max-width:720px">
					<thead><tr><th><?php esc_html_e( 'Widget', 'telltale-dashboard-widgets' ); ?></th>
						<?php foreach ( $roles as $role_name ) : ?>
							<th><?php echo esc_html( translate_user_role( $role_name ) ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
					<?php foreach ( $titles as $widget => $title ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $title ); ?></th>
							<?php foreach ( $roles as $role => $role_name ) : ?>
								<td>
									<input type="checkbox" aria-label="<?php echo esc_attr( sprintf( '%s: %s', $title, translate_user_role( $role_name ) ) ); ?>" name="<?php echo esc_attr( $name . '[' . $widget . '][]' ); ?>" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, isset( $value[ $widget ] ) ? (array) $value[ $widget ] : array(), true ) ); ?> <?php disabled( $disabled ); ?>>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $disabled ) : ?>
					<p class="description"><?php esc_html_e( 'Not available while "Enable for" is set to one person or IP address.', 'telltale-dashboard-widgets' ); ?></p>
				<?php endif; ?>
				<?php
				break;

			case 'int':
				?>
				<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" min="<?php echo esc_attr( $def[3][0] ); ?>" max="<?php echo esc_attr( $def[3][1] ); ?>">
				<?php if ( ! empty( $field['suffix'] ) ) : ?>
					<?php echo esc_html( $field['suffix'] ); ?>
				<?php endif; ?>
				<?php
				break;

			case 'time':
				?>
				<input type="time" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<?php
				break;

			case 'color':
				?>
				<input type="text" class="advdw-color" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" pattern="#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?" size="9">
				<?php
				break;

			case 'textarea':
				?>
				<textarea class="large-text" rows="3" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
				<?php
				break;

			default:
				$type = 'emails' === $def[0] ? 'text' : ( 'pagespeed_key' === $key ? 'password' : 'text' );
				?>
				<input type="<?php echo esc_attr( $type ); ?>" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( isset( $field['placeholder'] ) ? $field['placeholder'] : ( 'emails' === $def[0] ? get_option( 'admin_email' ) : '' ) ); ?>" autocomplete="off">
				<?php
		}

		if ( ! empty( $field['description'] ) ) {
			echo '<p class="description">' . wp_kses( $field['description'], $allow ) . '</p>';
		}
		if ( $locked ) {
			echo '<p class="description advdw-locked">' . esc_html( $locked ) . '</p>';
		}
		$extra = apply_filters( 'advdw_settings_field_note', '', $key );
		if ( $extra ) {
			echo '<p class="description">' . wp_kses( $extra, $allow + array( 'code' => array(), 'strong' => array() ) ) . '</p>';
		}
	}

	/** Whether a setting can't take effect at all here (not just overriding wp-config.php). */
	public static function blocked( $key ) {
		return 'core_auto_updates' === $key && defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED;
	}

	/**
	 * Why a setting can't take effect here, e.g. a constant in wp-config.php.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function locked_reason( $key ) {
		switch ( $key ) {
			case 'core_auto_updates':
				if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
					return __( 'Automatic updates are turned off in wp-config.php (AUTOMATIC_UPDATER_DISABLED), so this has no effect.', 'telltale-dashboard-widgets' );
				}
				if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
					/* translators: %s: constant value */
					return sprintf( __( 'wp-config.php sets WP_AUTO_UPDATE_CORE to %s. This setting overrides it while Telltale is active.', 'telltale-dashboard-widgets' ), var_export( WP_AUTO_UPDATE_CORE, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Shown to an admin.
				}
				return '';
			case 'revisions_limit':
				if ( defined( 'WP_POST_REVISIONS' ) ) {
					/* translators: %s: constant value */
					return sprintf( __( 'wp-config.php sets WP_POST_REVISIONS to %s. This setting overrides it while Telltale is active.', 'telltale-dashboard-widgets' ), var_export( WP_POST_REVISIONS, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Shown to an admin.
				}
				return '';
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * Welcome banner
	 * ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------ */

	/**
	 * One tab's sections and fields, in a form that saves only that tab.
	 *
	 * @param string $tab      Tab key.
	 * @param string $redirect Where to go after saving (empty: back here).
	 * @param string $button   Submit button text.
	 */
	public static function render_tab_form( $tab, $redirect = '', $button = '' ) {
		?>
		<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post" class="advdw-settings-form">
			<?php settings_fields( self::PAGE ); ?>
			<?php if ( $redirect ) : ?>
				<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( wp_make_link_relative( $redirect ) ); ?>">
			<?php endif; ?>
			<input type="hidden" name="<?php echo esc_attr( self::OPTION . '[_tab]' ); ?>" value="<?php echo esc_attr( $tab ); ?>">
			<?php do_settings_sections( self::PAGE . '-' . $tab ); ?>
			<?php submit_button( $button ? $button : null ); ?>
		</form>
		<?php
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ADVDW_Connections::is_connect_screen() ) {
			ADVDW_Connections::render_connect_screen();
			return;
		}
		$tab = self::current_tab();
		?>
		<div class="wrap advdw-settings">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Telltale Widgets', 'telltale-dashboard-widgets' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( ADVDW_Setup::url() ); ?>"><?php esc_html_e( 'Run setup', 'telltale-dashboard-widgets' ); ?></a>
			<hr class="wp-header-end">
			<?php ADVDW_Connections::render_messages(); ?>
			<?php ADVDW_Transfer::render_messages(); ?>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'telltale-dashboard-widgets' ); ?>">
				<?php foreach ( self::tabs() as $key => $title ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="nav-tab<?php echo $tab === $key ? ' nav-tab-active' : ''; ?>" <?php echo $tab === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $title ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'transfer' === $tab ) {
				ADVDW_Transfer::render_tab();
			} else {
				if ( 'alerts' === $tab ) {
					ADVDW_Alerts::render_cron_note();
				}
				self::render_tab_form( $tab );
				if ( 'alerts' === $tab ) {
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="advdw_test_alert">
						<?php wp_nonce_field( 'advdw_test_alert' ); ?>
						<p class="advdw-sample">
							<?php submit_button( __( 'Send a sample summary', 'telltale-dashboard-widgets' ), 'secondary', 'submit', false ); ?>
							<span class="description">
								<?php
								/* translators: %s: email addresses */
								echo esc_html( sprintf( __( 'Sends the summary email to %s now, so you can see what it looks like.', 'telltale-dashboard-widgets' ), implode( ', ', self::recipients() ) ) );
								?>
							</span>
						</p>
					</form>
					<?php
				}
				if ( 'activity' === $tab ) {
					ADVDW_Activity::render_storage_note();
				}
			}
			if ( 'dashboard' === $tab ) {
				if ( ADVDW_Connections::enabled() ) {
					echo '<hr>';
					ADVDW_Connections::render_settings_section();
				}
				echo '<hr>';
				ADVDW_Connections::render_preview_toggle();
			}
			?>
		</div>
		<?php
	}
}
