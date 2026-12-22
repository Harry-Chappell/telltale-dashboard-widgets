<?php
/**
 * Dashboard widget registration and rendering.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Dashboard {

	/** WordPress's own dashboard widgets, which start hidden when hide_core_widgets is on. */
	const CORE_WIDGETS = array( 'dashboard_site_health', 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_php_nag', 'dashboard_browser_nag' );

	/** User meta: the WordPress widgets (and 'welcome-panel') this person switched back on. */
	const CORE_SHOWN = 'advdw_core_widgets_shown';

	public static function init() {
		// WordPress's widgets start hidden, but stay in Screen Options so anyone can bring them back.
		add_filter( 'hidden_meta_boxes', array( __CLASS__, 'hide_core_widgets' ), 10, 2 );
		add_action( 'wp_ajax_closed-postboxes', array( __CLASS__, 'note_core_choice' ), 0 );
		add_filter( 'get_user_metadata', array( __CLASS__, 'welcome_panel_default' ), 10, 4 );
		add_action( 'wp_ajax_update-welcome-panel', array( __CLASS__, 'note_welcome_choice' ), 0 );

		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		// 'admin_footer' runs before footer scripts are printed; 'admin_footer-index.php' runs after,
		// which left the dialog and popover missing when admin.js initialised.
		add_action( 'admin_footer', array( __CLASS__, 'maybe_render_dialog' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_render_welcome' ) );
	}

	/**
	 * Marks the dashboard when this plugin's widgets are shown, so its layout
	 * rules (advdw-dashboard) apply only then and never reach other screens.
	 * The System Overview is always a full-width panel above the columns;
	 * advdw-overview-is-wide lets CSS hide it until admin.js has moved it.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && 'dashboard' === $screen->id && ( current_user_can( advdw_capability() ) || ADVDW_Settings::shared_widgets_for_current() ) ) {
			$classes .= ' advdw-dashboard advdw-overview-is-wide';
		}
		return $classes;
	}

	/**
	 * The welcome banner, which holds the setup (see ADVDW_Setup). Printed
	 * with the admin notices; admin.js moves it above the widgets.
	 */
	public static function maybe_render_welcome() {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id || ! ADVDW_Setup::shows_banner() ) {
			return;
		}
		ADVDW_Setup::render_banner();
	}

	/**
	 * What the visual widget picker in Screen Options shows for each widget:
	 * an icon and a line about what it's for. Other widgets get a generic icon.
	 *
	 * @param bool $full Whether the user sees every widget (administrators).
	 * @return array
	 */
	private static function widget_picker_data( $full ) {
		$widgets = array(
			'advdw_overview' => array( 'dashicons-dashboard', __( 'Versions, updates and site status at a glance.', 'telltale-dashboard-widgets' ) ),
			'advdw_security' => array( 'dashicons-shield', __( 'Security checks and recommendations.', 'telltale-dashboard-widgets' ) ),
			'advdw_health'   => array( 'dashicons-heart', __( 'Site Health results, extra checks and PageSpeed.', 'telltale-dashboard-widgets' ) ),
			'advdw_plugins'  => array( 'dashicons-admin-plugins', __( 'Every plugin, with updates and quick actions.', 'telltale-dashboard-widgets' ) ),
			'advdw_themes'   => array( 'dashicons-admin-appearance', __( 'Installed themes and their updates.', 'telltale-dashboard-widgets' ) ),
			'advdw_server'   => array( 'dashicons-database', __( 'Hosting, PHP, database, domain and live load.', 'telltale-dashboard-widgets' ) ),
			'advdw_debug'    => array( 'dashicons-editor-code', __( 'Recent errors and debug settings.', 'telltale-dashboard-widgets' ) ),
			'advdw_email'    => array( 'dashicons-email-alt', __( 'How email is sent, failures and domain checks.', 'telltale-dashboard-widgets' ) ),
			'advdw_content'  => array( 'dashicons-admin-page', __( 'Posts, media, users and comments in numbers.', 'telltale-dashboard-widgets' ) ),
			'advdw_debloat'  => array( 'dashicons-performance', __( 'Clear out unused themes, old revisions and more.', 'telltale-dashboard-widgets' ) ),
			'advdw_notices'  => array( 'dashicons-megaphone', __( 'Admin notices gathered in one place.', 'telltale-dashboard-widgets' ) ),
			'advdw_notes'    => array( 'dashicons-edit', __( 'Notes and checklists for you or the team.', 'telltale-dashboard-widgets' ) ),
			'advdw_activity' => array( 'dashicons-backup', __( 'Recent logins and changes to the site.', 'telltale-dashboard-widgets' ) ),
		);
		$core    = array( 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_site_health', 'dashboard_primary', 'dashboard_php_nag', 'dashboard_browser_nag' );
		$data    = array();
		foreach ( $widgets as $id => $widget ) {
			$data[ $id ] = array(
				'icon' => ADVDW_Icons::get( $widget[0] ),
				'text' => $widget[1],
			);
		}
		$core_info = array(
			'dashboard_right_now'   => array( __( 'At a Glance', 'telltale-dashboard-widgets' ), __( 'Post and page counts, and your WordPress version.', 'telltale-dashboard-widgets' ) ),
			'dashboard_activity'    => array( __( 'Activity', 'telltale-dashboard-widgets' ), __( 'Recently published posts and comments.', 'telltale-dashboard-widgets' ) ),
			'dashboard_quick_press' => array( __( 'Quick Draft', 'telltale-dashboard-widgets' ), __( 'Jot down a draft post, and your recent drafts.', 'telltale-dashboard-widgets' ) ),
			'dashboard_site_health' => array( __( 'Site Health Status', 'telltale-dashboard-widgets' ), __( 'WordPress\'s own health summary.', 'telltale-dashboard-widgets' ) ),
			'dashboard_primary'     => array( __( 'Events and News', 'telltale-dashboard-widgets' ), __( 'WordPress events near you and project news.', 'telltale-dashboard-widgets' ) ),
			'welcome-panel'         => array( __( 'Welcome', 'telltale-dashboard-widgets' ), __( 'WordPress\'s "Welcome to WordPress" panel.', 'telltale-dashboard-widgets' ) ),
		);
		foreach ( $core_info as $id => $info ) {
			$data[ $id ] = array(
				'icon' => ADVDW_Icons::get( 'dashicons-wordpress' ),
				'name' => $info[0],
				'text' => $info[1],
				'core' => true,
			);
		}
		return array(
			'widgets'     => $data,
			'core'        => $core,
			'iconOther'   => ADVDW_Icons::get( 'dashicons-admin-plugins' ),
			'iconCore'    => ADVDW_Icons::get( 'dashicons-wordpress' ),
			'settingsUrl' => $full && current_user_can( 'manage_options' ) ? ADVDW_Settings::url( 'dashboard' ) : '',
			'i18n'        => array(
				'heading'   => __( 'Dashboard widgets', 'telltale-dashboard-widgets' ),
				'intro'     => __( 'Choose what appears on your dashboard. This only changes your own view. Drag widgets by their title to move them.', 'telltale-dashboard-widgets' ),
				'telltale'  => __( 'Telltale', 'telltale-dashboard-widgets' ),
				'plugins'   => __( 'From other plugins', 'telltale-dashboard-widgets' ),
				'wordpress' => __( 'WordPress', 'telltale-dashboard-widgets' ),
				'showAll'   => __( 'Show all', 'telltale-dashboard-widgets' ),
				'hideAll'   => __( 'Hide all', 'telltale-dashboard-widgets' ),
				'showing'   => __( 'Showing', 'telltale-dashboard-widgets' ),
				'hidden'    => __( 'Hidden', 'telltale-dashboard-widgets' ),
				/* translators: 1: number shown, 2: total */
				'count'     => __( '%1$s of %2$s showing', 'telltale-dashboard-widgets' ),
				'settings'  => __( 'Columns, sharing and more settings', 'telltale-dashboard-widgets' ),
				'more'      => __( 'More options', 'telltale-dashboard-widgets' ),
			),
		);
	}

	public static function register() {
		$full   = current_user_can( advdw_capability() );
		$shared = $full ? array() : ADVDW_Settings::shared_widgets_for_current();
		if ( ! $full && ! $shared ) {
			return;
		}

		// Default layout across the four dashboard columns (normal, side,
		// column3, column4), in order. The System Overview is always moved
		// above the columns (see admin.js). Users who have dragged widgets
		// around keep their own layout.
		$widgets = array(
			'advdw_overview' => array( __( 'System Overview', 'telltale-dashboard-widgets' ), 'render_overview', 'normal', 'high' ),
			'advdw_debloat'  => array( __( 'De-bloat', 'telltale-dashboard-widgets' ), 'render_debloat', 'normal', 'high' ),
			'advdw_health'   => array( __( 'Health Checks', 'telltale-dashboard-widgets' ), 'render_health', 'normal', 'high' ),
			'advdw_notices'  => array( __( 'Notices', 'telltale-dashboard-widgets' ), 'render_notices', 'side', 'high' ),
			'advdw_security' => array( __( 'Security', 'telltale-dashboard-widgets' ), array( 'ADVDW_Security', 'render_widget' ), 'side', 'high' ),
			'advdw_email'    => array( __( 'Email Delivery', 'telltale-dashboard-widgets' ), 'render_email', 'side', 'high' ),
			'advdw_server'   => array( __( 'Server, PHP & Database', 'telltale-dashboard-widgets' ), 'render_server', 'column3', 'high' ),
			'advdw_plugins'  => array( __( 'Plugins', 'telltale-dashboard-widgets' ), 'render_plugins', 'column3', 'high' ),
			'advdw_debug'    => array( __( 'Debugging & Error Log', 'telltale-dashboard-widgets' ), 'render_debug', 'column4', 'high' ),
			'advdw_content'  => array( __( 'Content', 'telltale-dashboard-widgets' ), 'render_content', 'column4', 'high' ),
			'advdw_themes'   => array( __( 'Themes', 'telltale-dashboard-widgets' ), 'render_themes', 'column4', 'high' ),
			'advdw_notes'    => array( __( 'Notes', 'telltale-dashboard-widgets' ), array( 'ADVDW_Notes', 'render_widget' ), 'column3', 'core' ),
		);

		if ( ADVDW_Activity::enabled() ) {
			$widgets['advdw_activity'] = array( __( 'Activity', 'telltale-dashboard-widgets' ), array( 'ADVDW_Activity', 'render_widget' ), 'column4', 'core' );
		}

		// People who see some widgets because of their role get only those.
		if ( ! $full ) {
			$widgets = array_intersect_key( $widgets, array_flip( $shared ) );
		}

		// De-bloat only shows when there's something to clean up.
		if ( ADVDW_Cleanup::is_clear() ) {
			unset( $widgets['advdw_debloat'] );
		}

		foreach ( apply_filters( 'advdw_widgets', $widgets ) as $id => $widget ) {
			wp_add_dashboard_widget( $id, $widget[0], is_array( $widget[1] ) ? $widget[1] : array( __CLASS__, $widget[1] ), null, null, $widget[2], $widget[3] );
		}

		self::prefix_screen_options_labels( $widgets );
	}

	/** @return string[] WordPress widgets this person switched back on. */
	private static function core_shown() {
		return array_map( 'strval', (array) get_user_meta( get_current_user_id(), self::CORE_SHOWN, true ) );
	}

	/**
	 * Adds WordPress's widgets to the hidden list, unless this person turned
	 * them back on.
	 *
	 * @param string[]  $hidden Hidden meta box IDs.
	 * @param WP_Screen $screen Current screen.
	 * @return string[]
	 */
	public static function hide_core_widgets( $hidden, $screen ) {
		if ( ! $screen || 'dashboard' !== $screen->id || ! ADVDW_Settings::enabled( 'hide_core_widgets' ) || ! current_user_can( advdw_capability() ) ) {
			return $hidden;
		}
		$shown = self::core_shown();
		foreach ( self::CORE_WIDGETS as $id ) {
			if ( ! in_array( $id, $shown, true ) ) {
				$hidden[] = $id;
			}
		}
		return array_values( array_unique( (array) $hidden ) );
	}

	/**
	 * When the dashboard saves which boxes are hidden (WordPress does this on
	 * every Screen Options click), note which of WordPress's widgets are now
	 * showing, so hide_core_widgets() leaves them be. Runs before WordPress's
	 * own handler, which then saves as usual.
	 */
	public static function note_core_choice() {
		if ( ! ADVDW_Settings::enabled( 'hide_core_widgets' ) || ! check_ajax_referer( 'closedpostboxes', 'closedpostboxesnonce', false ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$page = isset( $_POST['page'] ) ? sanitize_key( wp_unslash( $_POST['page'] ) ) : '';
		if ( 'dashboard' !== $page ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$hidden = isset( $_POST['hidden'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['hidden'] ) ) ) ) : array();
		$shown  = array_diff( self::core_shown(), self::CORE_WIDGETS );
		foreach ( self::CORE_WIDGETS as $id ) {
			if ( ! in_array( $id, $hidden, true ) ) {
				$shown[] = $id;
			}
		}
		if ( in_array( 'welcome-panel', self::core_shown(), true ) ) {
			$shown[] = 'welcome-panel';
		}
		update_user_meta( get_current_user_id(), self::CORE_SHOWN, array_values( array_unique( $shown ) ) );
	}

	/**
	 * The Welcome panel has its own setting (show_welcome_panel). While
	 * WordPress's widgets start hidden, it reads as "hidden" unless this
	 * person switched it on.
	 *
	 * @return mixed
	 */
	public static function welcome_panel_default( $value, $user_id, $meta_key, $single ) {
		if ( 'show_welcome_panel' !== $meta_key || null !== $value || ! is_admin() || (int) get_current_user_id() !== (int) $user_id ) {
			return $value;
		}
		if ( ! ADVDW_Settings::enabled( 'hide_core_widgets' ) || ! current_user_can( advdw_capability() ) || in_array( 'welcome-panel', self::core_shown(), true ) ) {
			return $value;
		}
		return $single ? '0' : array( '0' );
	}

	/** Note when someone switches the Welcome panel on or off in Screen Options. */
	public static function note_welcome_choice() {
		if ( ! ADVDW_Settings::enabled( 'hide_core_widgets' ) || ! check_ajax_referer( 'welcome-panel-nonce', 'welcomepanelnonce', false ) ) {
			return;
		}
		$shown = array_diff( self::core_shown(), array( 'welcome-panel' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		if ( ! empty( $_POST['visible'] ) ) {
			$shown[] = 'welcome-panel';
		}
		update_user_meta( get_current_user_id(), self::CORE_SHOWN, array_values( $shown ) );
	}

	/**
	 * Prefix this plugin's widgets with "Telltale" in Screen Options only. Core uses
	 * the '__widget_basename' arg for that list, and the title for the heading.
	 *
	 * @param array $widgets Widget definitions keyed by ID.
	 */
	private static function prefix_screen_options_labels( $widgets ) {
		global $wp_meta_boxes;

		if ( empty( $wp_meta_boxes['dashboard'] ) ) {
			return;
		}

		foreach ( $wp_meta_boxes['dashboard'] as $context => $priorities ) {
			foreach ( $priorities as $priority => $boxes ) {
				foreach ( $boxes as $id => $box ) {
					if ( ! $box || ! isset( $widgets[ $id ] ) || ! is_array( $box['args'] ) ) {
						continue;
					}
					/* translators: %s: widget title */
					$wp_meta_boxes['dashboard'][ $context ][ $priority ][ $id ]['args']['__widget_basename'] = sprintf( __( 'Telltale %s', 'telltale-dashboard-widgets' ), $widgets[ $id ][0] );
				}
			}
		}
	}

	/**
	 * Sort the Screen Options checkboxes alphabetically. Core lists them by
	 * column and priority, and has no filter for the order, so this runs in JS.
	 */
	private static function sort_screen_options_script() {
		return "document.querySelectorAll( '#screen-options-wrap .metabox-prefs-container' ).forEach( function ( list ) {
	Array.prototype.slice.call( list.querySelectorAll( ':scope > label' ) )
		.sort( function ( a, b ) {
			return a.textContent.trim().localeCompare( b.textContent.trim(), undefined, { sensitivity: 'base', numeric: true } );
		} )
		.forEach( function ( label ) {
			list.appendChild( label );
		} );
} );";
	}

	/**
	 * Plugin version plus the file's modification time, so browsers never
	 * keep a stale copy after the file changes.
	 *
	 * @param string $file Path relative to the plugin folder.
	 * @return string
	 */
	private static function asset_version( $file ) {
		$mtime = @filemtime( ADVDW_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return ADVDW_VERSION . ( $mtime ? '.' . $mtime : '' );
	}

	/**
	 * Asset URL with the version in its own query arg. Security and
	 * optimisation plugins often strip "?ver=" from static resources, which
	 * leaves browsers holding a stale copy for as long as the server's
	 * cache headers allow. Pass null as the enqueue version alongside this.
	 *
	 * @param string $file Path relative to the plugin folder.
	 * @return string
	 */
	private static function asset_url( $file ) {
		return add_query_arg( 'advdw', self::asset_version( $file ), ADVDW_URL . $file );
	}

	public static function enqueue( $hook ) {
		if ( in_array( $hook, array( 'tools_page_' . ADVDW_Error_Log::PAGE, 'tools_page_' . ADVDW_Activity::PAGE, 'tools_page_' . ADVDW_Server_Info::PAGE ), true ) ) {
			wp_enqueue_style( 'advdw-admin', self::asset_url( 'assets/css/admin.css' ), array(), ADVDW_VERSION );
			wp_enqueue_style( 'advdw-extras', self::asset_url( 'assets/css/extras.css' ), array( 'advdw-admin' ), ADVDW_VERSION );
			return;
		}

		if ( 'settings_page_' . ADVDW_Settings::PAGE === $hook ) {
			wp_enqueue_style( 'advdw-extras', self::asset_url( 'assets/css/extras.css' ), array( 'wp-color-picker' ), ADVDW_VERSION );
			wp_enqueue_script( 'advdw-settings', self::asset_url( 'assets/js/settings.js' ), array( 'jquery', 'wp-color-picker' ), ADVDW_VERSION, true );
			wp_localize_script( 'advdw-settings', 'advdwSettings', array( 'dependencies' => ADVDW_Settings::dependencies() ) );
			// The Connections section and approval screen only need the alpha label.
			wp_register_style( 'advdw-settings', false, array(), ADVDW_VERSION );
			wp_enqueue_style( 'advdw-settings' );
			wp_add_inline_style( 'advdw-settings', '.advdw-alpha-badge{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:999px;background:#fcf0e3;color:#8a4d00;font-size:11px;font-weight:600;line-height:1.6;letter-spacing:.04em;text-transform:uppercase;vertical-align:middle}.advdw-preview-notice{max-width:900px}.advdw-preview-toggle{margin:24px 0 8px;color:#646970}.advdw-preview-toggle label{margin-right:8px}.advdw-preview-toggle .description{margin-top:4px}' );
			return;
		}

		if ( 'index.php' !== $hook ) {
			return;
		}

		$full = current_user_can( advdw_capability() );
		if ( ! $full && ! ADVDW_Settings::shared_widgets_for_current() ) {
			return;
		}

		add_thickbox();
		wp_enqueue_style( 'advdw-admin', self::asset_url( 'assets/css/admin.css' ), array( 'dashicons' ), ADVDW_VERSION );
		wp_enqueue_style( 'advdw-extras', self::asset_url( 'assets/css/extras.css' ), array( 'advdw-admin' ), ADVDW_VERSION );
		wp_enqueue_script( 'advdw-admin', self::asset_url( 'assets/js/admin.js' ), array( 'jquery', 'wp-a11y' ), ADVDW_VERSION, true );
		$icon_css = ADVDW_Icons::css_variables();
		if ( $icon_css ) {
			wp_add_inline_style( 'advdw-admin', $icon_css );
		}
		// Sort the Screen Options checkboxes, which list this plugin's widgets among the rest.
		wp_add_inline_script( 'advdw-admin', self::sort_screen_options_script() );
		wp_enqueue_script( 'advdw-extras', self::asset_url( 'assets/js/extras.js' ), array( 'jquery', 'wp-a11y', 'advdw-admin' ), ADVDW_VERSION, true );
		wp_localize_script(
			'advdw-extras',
			'advdwExtras',
			array(
				'columns' => ADVDW_Settings::get( 'dashboard_columns' ),
				'picker'  => self::widget_picker_data( $full ),
				'i18n'    => array(
					'confirmDeleteNote' => __( 'Delete this note?', 'telltale-dashboard-widgets' ),
					'saving'            => __( 'Saving…', 'telltale-dashboard-widgets' ),
					'testing'           => __( 'Testing… this can take up to a minute.', 'telltale-dashboard-widgets' ),
					'checkingFiles'     => __( 'Checking files…', 'telltale-dashboard-widgets' ),
					'cleaning'          => __( 'Cleaning…', 'telltale-dashboard-widgets' ),
					/* translators: %s: number removed */
					'cleaned'           => __( 'Removed %s.', 'telltale-dashboard-widgets' ),
					'promptButton'      => __( 'Copy AI prompt', 'telltale-dashboard-widgets' ),
					'promptBuilding'    => __( 'Gathering issues…', 'telltale-dashboard-widgets' ),
					'promptCopied'      => __( 'Copied', 'telltale-dashboard-widgets' ),
					/* translators: %s: number of issues */
					'promptDone'        => __( 'Copied a prompt listing %s issues. Paste it into an AI assistant, such as ChatGPT, Claude or Gemini, to get a plan for fixing them.', 'telltale-dashboard-widgets' ),
					'promptManual'      => __( 'Your browser didn\'t allow copying. Select the text below and copy it yourself.', 'telltale-dashboard-widgets' ),
					'promptPrivacy'     => __( 'It includes your site\'s address, plugin names and recent error messages, but no passwords or email addresses. Have a read before you paste it anywhere.', 'telltale-dashboard-widgets' ),
					'promptShow'        => __( 'Show prompt', 'telltale-dashboard-widgets' ),
					'promptClose'       => __( 'Dismiss', 'telltale-dashboard-widgets' ),
				),
			)
		);

		if ( ! $full ) {
			// Only what the shared widgets need: no update details.
			wp_localize_script(
				'advdw-admin',
				'advdwData',
				array(
					'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
					'nonce'         => wp_create_nonce( 'advdw_action' ),
					'updatesNonce'  => '',
					'updates'       => array(),
					'core'          => null,
					'translations'  => 0,
					'hiddenNotices' => ADVDW_Notices::hidden(),
					'icons'         => array(
						'yes'      => ADVDW_Icons::get( 'dashicons-yes' ),
						'good'     => ADVDW_Icons::get( 'dashicons-yes-alt', 'advdw-status advdw-status-good' ),
						'critical' => ADVDW_Icons::get( 'dashicons-dismiss', 'advdw-status advdw-status-critical' ),
					),
					'can'           => array( 'updatePlugins' => false, 'updateThemes' => false ),
					'i18n'          => array(
						'loading'          => __( 'Loading…', 'telltale-dashboard-widgets' ),
						'genericError'     => __( 'Something went wrong. Please try again.', 'telltale-dashboard-widgets' ),
						'noticeHide'       => __( 'Hide', 'telltale-dashboard-widgets' ),
						'noticeRestore'    => __( 'Show again', 'telltale-dashboard-widgets' ),
						'noticesDismissed' => __( 'All notices dismissed.', 'telltale-dashboard-widgets' ),
						'close'            => __( 'Close', 'telltale-dashboard-widgets' ),
						'errSession'       => __( 'Your login session or security token has expired. Reload the dashboard and try again.', 'telltale-dashboard-widgets' ),
						'errNetwork'       => __( 'Couldn\'t reach the server. Check your connection and try again.', 'telltale-dashboard-widgets' ),
					),
				)
			);
			return;
		}

		$core = ADVDW_Data::core();

		wp_localize_script(
			'advdw-admin',
			'advdwData',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'advdw_action' ),
				'updatesNonce' => wp_create_nonce( 'updates' ),
				'updates'      => ADVDW_Data::pending_updates(),
				'core'         => $core['update'] && current_user_can( 'update_core' ) ? array(
					'from'       => $core['version'],
					'to'         => $core['update']['version'],
					'locale'     => $core['update']['locale'],
					'compatible' => $core['update']['compatible'],
				) : null,
				'translations' => current_user_can( 'update_languages' ) ? $core['translations'] : 0,
				'hiddenNotices' => ADVDW_Notices::hidden(),
				'icons'        => array(
					'yes'      => ADVDW_Icons::get( 'dashicons-yes' ),
					'good'     => ADVDW_Icons::get( 'dashicons-yes-alt', 'advdw-status advdw-status-good' ),
					'critical' => ADVDW_Icons::get( 'dashicons-dismiss', 'advdw-status advdw-status-critical' ),
				),
				'can'          => array(
					'updatePlugins' => current_user_can( 'update_plugins' ),
					'updateThemes'  => current_user_can( 'update_themes' ),
				),
				'i18n'         => array(
					'updating'         => __( 'Updating…', 'telltale-dashboard-widgets' ),
					'updated'          => __( 'Updated!', 'telltale-dashboard-widgets' ),
					'updateFailed'     => __( 'Update failed', 'telltale-dashboard-widgets' ),
					'retry'            => __( 'Retry', 'telltale-dashboard-widgets' ),
					'deactivating'     => __( 'Deactivating…', 'telltale-dashboard-widgets' ),
					'activating'       => __( 'Activating…', 'telltale-dashboard-widgets' ),
					'deleting'         => __( 'Deleting…', 'telltale-dashboard-widgets' ),
					'activate'         => __( 'Activate', 'telltale-dashboard-widgets' ),
					'deactivate'       => __( 'Deactivate', 'telltale-dashboard-widgets' ),
					'active'           => __( 'Active', 'telltale-dashboard-widgets' ),
					'inactive'         => __( 'Inactive', 'telltale-dashboard-widgets' ),
					'enableAuto'       => __( 'Enable auto-updates', 'telltale-dashboard-widgets' ),
					'disableAuto'      => __( 'Disable auto-updates', 'telltale-dashboard-widgets' ),
					'autoOn'           => __( 'Auto-updates on', 'telltale-dashboard-widgets' ),
					/* translators: %s: plugin name */
					'confirmDeactivate' => __( 'Deactivate "%s"?', 'telltale-dashboard-widgets' ),
					/* translators: %s: plugin name */
					'confirmDeactivateSelf' => __( 'Deactivate "%s"? These dashboard widgets will disappear.', 'telltale-dashboard-widgets' ),
					/* translators: %s: plugin name */
					'confirmActivate'  => __( 'Activate "%s"?', 'telltale-dashboard-widgets' ),
					/* translators: %s: plugin name */
					'confirmDelete'    => __( "Permanently delete \"%s\" and all of its files?\n\nThis cannot be undone.", 'telltale-dashboard-widgets' ),
					/* translators: %s: plugin name */
					'confirmDeleteActive' => __( "\"%s\" is active. It will be deactivated and then permanently deleted along with all of its files.\n\nThis cannot be undone. Continue?", 'telltale-dashboard-widgets' ),
					/* translators: %s: theme name */
					'confirmActivateTheme' => __( 'Switch the site\'s theme to "%s"? Visitors will see the change immediately.', 'telltale-dashboard-widgets' ),
					'genericError'     => __( 'Something went wrong. Please try again.', 'telltale-dashboard-widgets' ),
					'errHandlerMissing' => __( 'The server didn\'t recognise this request. This usually means Telltale Widgets has been deactivated (for example by a database migration) or this page is out of date. Reload the dashboard and try again.', 'telltale-dashboard-widgets' ),
					'errSession'       => __( 'Your login session or security token has expired. Reload the dashboard and try again.', 'telltale-dashboard-widgets' ),
					'errTimeout'       => __( 'The server took too long to respond. The update may still finish in the background — reload the dashboard to check.', 'telltale-dashboard-widgets' ),
					'errNetwork'       => __( 'Couldn\'t reach the server. Check your connection and try again.', 'telltale-dashboard-widgets' ),
					/* translators: %s: HTTP status code */
					'errServer'        => __( 'The server returned an error (HTTP %s). Check the error log for details.', 'telltale-dashboard-widgets' ),
					/* translators: %s: HTTP status code */
					'errUnexpected'    => __( 'Unexpected response from the server (HTTP %s).', 'telltale-dashboard-widgets' ),
					'fsError'          => __( 'WordPress needs FTP/SSH credentials to modify files on this server. Please use the Plugins or Themes screen instead.', 'telltale-dashboard-widgets' ),
					'activationFailed' => __( 'Activation failed. The plugin may have triggered a fatal error — check the error log.', 'telltale-dashboard-widgets' ),
					'loading'          => __( 'Loading…', 'telltale-dashboard-widgets' ),
					'copied'           => __( 'Copied!', 'telltale-dashboard-widgets' ),
					'checking'         => __( 'Checking…', 'telltale-dashboard-widgets' ),
					'noticeHide'       => __( 'Hide', 'telltale-dashboard-widgets' ),
					'noticeRestore'    => __( 'Show again', 'telltale-dashboard-widgets' ),
					'noticesDismissed' => __( 'All notices dismissed.', 'telltale-dashboard-widgets' ),
					'confirmDeletePlugins' => __( "Permanently delete every inactive plugin and its files?\n\nThis cannot be undone.", 'telltale-dashboard-widgets' ),
					'confirmDeleteThemes'  => __( "Permanently delete every inactive theme listed?\n\nThis cannot be undone.", 'telltale-dashboard-widgets' ),
					'confirmDeleteSpam'    => __( 'Permanently delete all spam comments?', 'telltale-dashboard-widgets' ),
					'confirmDeleteTrash'   => __( 'Permanently delete all comments in the trash?', 'telltale-dashboard-widgets' ),
					'confirmDeleteAll'     => __( "Permanently delete EVERY comment on the site, including approved ones?\n\nThis cannot be undone.", 'telltale-dashboard-widgets' ),
					'confirmCommentsOff'   => __( 'Turn comments off across the whole site? Comment forms close, existing comments are hidden, and Comments disappears from the admin. Nothing is deleted, and you can turn them back on here.', 'telltale-dashboard-widgets' ),
					'confirmDeactivateSelected' => __( 'Deactivate the selected plugins?', 'telltale-dashboard-widgets' ),
					'healthRunning'    => __( 'Running the WordPress Site Health tests…', 'telltale-dashboard-widgets' ),
					'testUnavailable'  => __( 'A test is unavailable', 'telltale-dashboard-widgets' ),
					'unavailable'      => __( 'Unavailable', 'telltale-dashboard-widgets' ),
					'sending'          => __( 'Sending…', 'telltale-dashboard-widgets' ),
					'testSent'         => __( 'Test email sent.', 'telltale-dashboard-widgets' ),
					'testFailed'       => __( 'Test email failed.', 'telltale-dashboard-widgets' ),
					'mailCleared'      => __( 'Failed emails cleared.', 'telltale-dashboard-widgets' ),
					'nothingSelected'  => __( 'Nothing selected.', 'telltale-dashboard-widgets' ),
					/* translators: %d: number of updates */
					'updateSelected'   => __( 'Update selected (%d)', 'telltale-dashboard-widgets' ),
					'reload'           => __( 'Reload dashboard', 'telltale-dashboard-widgets' ),
					'done'             => __( 'Done', 'telltale-dashboard-widgets' ),
					'coreReloadNote'   => __( 'WordPress was updated — reload the dashboard to load the new admin files.', 'telltale-dashboard-widgets' ),
					'close'            => __( 'Close', 'telltale-dashboard-widgets' ),
					'plugin'           => __( 'Plugin', 'telltale-dashboard-widgets' ),
					'theme'            => __( 'Theme', 'telltale-dashboard-widgets' ),
					'core'             => __( 'WordPress', 'telltale-dashboard-widgets' ),
					'translationsLabel' => __( 'Translations', 'telltale-dashboard-widgets' ),
					'incompatible'     => __( 'Not compatible with your PHP or WordPress version', 'telltale-dashboard-widgets' ),
					'noPackage'        => __( 'Update package unavailable (licence may be required)', 'telltale-dashboard-widgets' ),
					'coreNote'         => __( 'Runs last. The site briefly enters maintenance mode while files are replaced.', 'telltale-dashboard-widgets' ),
					'translationsNote' => '',
					/* translators: %s: version */
					'confirmCore'      => __( "Update WordPress to %s now?\n\nThe site will be in maintenance mode for a few moments. Make sure you have a recent backup.", 'telltale-dashboard-widgets' ),
					'coreFallback'     => __( 'Try the WordPress Updates screen', 'telltale-dashboard-widgets' ),
					'coreFallbackUrl'  => admin_url( 'update-core.php' ),
					/* translators: 1: number succeeded, 2: number failed */
					'doneSummary'      => __( 'Finished: %1$d updated, %2$d failed.', 'telltale-dashboard-widgets' ),
					'allUpToDate'      => __( 'Everything is up to date.', 'telltale-dashboard-widgets' ),
					'upToDate'         => __( 'Up to date', 'telltale-dashboard-widgets' ),
					'everythingUpToDate' => __( 'Everything is up to date', 'telltale-dashboard-widgets' ),
					/* translators: %s: count */
					'nUpdateShort'     => __( '%s update', 'telltale-dashboard-widgets' ),
					/* translators: %s: count */
					'nUpdatesShort'    => __( '%s updates', 'telltale-dashboard-widgets' ),
					/* translators: %s: count */
					'nUpdate'          => __( '%s update available', 'telltale-dashboard-widgets' ),
					/* translators: %s: count */
					'nUpdates'         => __( '%s updates available', 'telltale-dashboard-widgets' ),
					'active_theme'     => __( 'active', 'telltale-dashboard-widgets' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Small render helpers
	 * ------------------------------------------------------------------ */

	public static function badge( $text, $class = '' ) {
		return '<span class="advdw-badge ' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Red "N updates" pill, or a green "Up to date" tick when there's nothing to do.
	 * The JS swaps between the two as updates complete (keyed by data-pill).
	 *
	 * @param int    $count Pending updates.
	 * @param string $key   Stat key the JS recounts.
	 * @return string
	 */
	private static function update_pill( $count, $key ) {
		if ( ! $count ) {
			return self::up_to_date_pill();
		}
		return '<span class="advdw-pill advdw-pill-update" data-pill="' . esc_attr( $key ) . '">' . esc_html(
			/* translators: %s: number of updates */
			sprintf( _n( '%s update', '%s updates', $count, 'telltale-dashboard-widgets' ), number_format_i18n( $count ) )
		) . '</span>';
	}

	private static function up_to_date_pill() {
		return '<span class="advdw-pill advdw-pill-good">' . ADVDW_Icons::get( 'dashicons-yes' ) . esc_html__( 'Up to date', 'telltale-dashboard-widgets' ) . '</span>';
	}

	/**
	 * Markup the dashboard's own helpers emit (badges, pills, icons, info
	 * buttons, action links), for escaping it at the point of output.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array_merge(
			ADVDW_Icons::allowed(),
			array(
				'span'   => array(
					'class'       => true,
					'aria-hidden' => true,
					'data-pill'   => true,
					'title'       => true,
				),
				'a'      => array(
					'class' => true,
					'href'  => true,
				),
				'code'   => array(),
				'br'     => array(),
				'button' => array(
					'type'          => true,
					'class'         => true,
					'aria-label'    => true,
					'aria-expanded' => true,
					'data-kind'     => true,
					'data-slug'     => true,
					'data-name'     => true,
					'data-from'     => true,
					'data-to'       => true,
				),
			)
		);
	}

	public static function status_icon( $status ) {
		$map = array(
			'good'        => 'dashicons-yes-alt',
			'recommended' => 'dashicons-warning',
			'critical'    => 'dashicons-dismiss',
			'info'        => 'dashicons-info-outline',
			'update'      => 'dashicons-update',
		);
		$icon = isset( $map[ $status ] ) ? $map[ $status ] : 'dashicons-marker';
		return ADVDW_Icons::get( $icon, 'advdw-status advdw-status-' . sanitize_html_class( $status ) );
	}

	/**
	 * Info icon that reveals a changelog tooltip.
	 */
	private static function info_button( $kind, $slug, $name, $from, $to ) {
		return sprintf(
			'<button type="button" class="advdw-info" data-kind="%1$s" data-slug="%2$s" data-name="%3$s" data-from="%4$s" data-to="%5$s" aria-label="%6$s" aria-expanded="false">%7$s</button>',
			esc_attr( $kind ),
			esc_attr( $slug ),
			esc_attr( $name ),
			esc_attr( $from ),
			esc_attr( $to ),
			/* translators: 1: name, 2: version */
			esc_attr( sprintf( __( 'What\'s new in %1$s %2$s', 'telltale-dashboard-widgets' ), $name, $to ) ),
			ADVDW_Icons::get( 'dashicons-info-outline' )
		);
	}

	public static function stat( $label, $value, $sub = '', $status = '', $stat_key = '', $url = '', $icon = '', $class = '' ) {
		$tag = $url ? 'a' : 'div';
		?>
		<<?php echo tag_escape( $tag ); ?> class="advdw-stat <?php echo $status ? 'advdw-stat-' . esc_attr( $status ) : ''; ?> <?php echo esc_attr( $class ); ?>" <?php echo $url ? 'href="' . esc_url( $url ) . '"' : ''; ?>>
			<span class="advdw-stat-label">
				<?php if ( $icon ) : ?>
					<?php ADVDW_Icons::render( $icon ); ?>
				<?php endif; ?>
				<?php echo esc_html( $label ); ?>
			</span>
			<span class="advdw-stat-value" <?php echo $stat_key ? 'data-stat="' . esc_attr( $stat_key ) . '"' : ''; ?>><?php echo esc_html( $value ); ?></span>
			<?php if ( $sub ) : ?>
				<span class="advdw-stat-sub"><?php echo wp_kses_post( $sub ); ?></span>
			<?php endif; ?>
		</<?php echo tag_escape( $tag ); ?>>
		<?php
	}

	private static function row( $label, $value, $allow_html = false ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . ( $allow_html ? wp_kses_post( $value ) : esc_html( $value ) ) . '</td></tr>';
	}

	/* ------------------------------------------------------------------
	 * Widget: System Overview
	 * ------------------------------------------------------------------ */

	public static function render_overview() {
		$core     = ADVDW_Data::core();
		$plugins  = ADVDW_Data::plugins();
		$themes   = ADVDW_Data::themes();
		$pending  = ADVDW_Data::pending_updates();
		$total    = count( $pending ) + ( $core['update'] ? 1 : 0 ) + ( $core['translations'] ? 1 : 0 );
		$p_update = wp_list_filter( $pending, array( 'type' => 'plugin' ) );
		$t_update = wp_list_filter( $pending, array( 'type' => 'theme' ) );
		$active   = $themes['active'];
		$public   = (bool) get_option( 'blog_public' );
		$new_mail = get_option( 'new_admin_email' );

		$n_updates = function ( $n ) {
			/* translators: %s: number of updates */
			return sprintf( _n( '%s update available', '%s updates available', $n, 'telltale-dashboard-widgets' ), number_format_i18n( $n ) );
		};
		$ok        = self::status_icon( 'good' ) . esc_html__( 'Up to date', 'telltale-dashboard-widgets' );
		?>
		<div class="advdw-widget advdw-overview">
			<div class="advdw-cards">
				<?php
				// PHP.
				$php       = self::php_state();
				$php_class = array(
					'good'        => '',
					'recommended' => 'is-warning',
					'critical'    => 'is-critical',
				);
				?>
				<div class="advdw-card <?php echo esc_attr( $php_class[ $php['status'] ] ); ?>">
					<div class="advdw-card-head">
						<span class="advdw-card-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-editor-code' ); ?></span>
						<div>
							<span class="advdw-card-label">PHP</span>
							<span class="advdw-card-value"><?php echo esc_html( PHP_VERSION ); ?></span>
						</div>
					</div>
					<div class="advdw-card-status">
						<span class="advdw-item-meta"><?php echo wp_kses( self::status_icon( $php['status'] ) . esc_html( $php['summary'] ), self::allowed_html() ); ?></span>
					</div>
					<div class="advdw-item-actions">
						<a class="button button-small advdw-jump" href="<?php echo esc_url( admin_url( 'site-health.php?tab=debug' ) ); ?>" data-widget="advdw_server"><?php esc_html_e( 'View details', 'telltale-dashboard-widgets' ); ?></a>
					</div>
				</div>

				<?php // WordPress. ?>
				<div class="advdw-card <?php echo $core['update'] ? 'has-update' : ''; ?>" data-update-row="core">
					<div class="advdw-card-head">
						<span class="advdw-card-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-wordpress' ); ?></span>
						<div>
							<span class="advdw-card-label">WordPress</span>
							<span class="advdw-card-value" data-stat="core-version"><?php echo esc_html( $core['version'] ); ?></span>
						</div>
					</div>
					<div class="advdw-card-status">
						<?php if ( $core['update'] ) : ?>
							<span class="advdw-item-update advdw-row-status">
								<?php
								printf(
									/* translators: 1: version, 2: minor or major */
									esc_html__( '%1$s available (%2$s)', 'telltale-dashboard-widgets' ),
									esc_html( $core['update']['version'] ),
									$core['update']['major'] ? esc_html__( 'major release', 'telltale-dashboard-widgets' ) : esc_html__( 'maintenance release', 'telltale-dashboard-widgets' )
								);
								echo wp_kses( self::info_button( 'core', 'wordpress', 'WordPress', $core['version'], $core['update']['version'] ), self::allowed_html() );
								?>
							</span>
						<?php else : ?>
							<span class="advdw-item-meta advdw-row-status"><?php echo wp_kses( $ok, self::allowed_html() ); ?></span>
						<?php endif; ?>
						<span class="advdw-item-error" role="alert" hidden></span>
					</div>
					<?php if ( $core['update'] && current_user_can( 'update_core' ) ) : ?>
						<div class="advdw-item-actions">
							<?php if ( $core['update']['compatible'] ) : ?>
								<button type="button" class="button button-small advdw-core-update"><?php esc_html_e( 'Update WordPress', 'telltale-dashboard-widgets' ); ?></button>
							<?php else : ?>
								<span class="advdw-text-error">
									<?php
									/* translators: %s: PHP version */
									printf( esc_html__( 'Requires PHP %s', 'telltale-dashboard-widgets' ), esc_html( $core['update']['requires_php'] ) );
									?>
								</span>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>

				<?php // Theme. ?>
				<div class="advdw-card <?php echo $t_update ? 'has-update' : ''; ?>" data-update-row="theme">
					<div class="advdw-card-head">
						<span class="advdw-card-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-admin-appearance' ); ?></span>
						<div>
							<span class="advdw-card-label"><?php esc_html_e( 'Theme', 'telltale-dashboard-widgets' ); ?></span>
							<span class="advdw-card-value advdw-card-value-text"><?php echo esc_html( $active ? $active['name'] : '—' ); ?></span>
							<?php if ( $active ) : ?>
								<span class="advdw-item-meta"><?php echo esc_html( $active['version'] . ( $active['parent'] ? ' · ' . sprintf( /* translators: %s: parent theme */ __( 'child of %s', 'telltale-dashboard-widgets' ), $active['parent'] ) : '' ) ); ?></span>
							<?php endif; ?>
						</div>
					</div>
					<div class="advdw-card-status">
						<?php if ( $t_update ) : ?>
							<span class="advdw-item-update advdw-row-status"><?php echo esc_html( $n_updates( count( $t_update ) ) ); ?></span>
						<?php else : ?>
							<span class="advdw-item-meta advdw-row-status"><?php echo wp_kses( $ok, self::allowed_html() ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $t_update && current_user_can( 'update_themes' ) ) : ?>
						<div class="advdw-item-actions">
							<button type="button" class="button button-small advdw-update-all" data-scope="theme"><?php echo esc_html( _n( 'Update theme', 'Update themes', count( $t_update ), 'telltale-dashboard-widgets' ) ); ?></button>
						</div>
					<?php endif; ?>
				</div>

				<?php // Plugins. ?>
				<div class="advdw-card <?php echo $p_update ? 'has-update' : ''; ?>" data-update-row="plugin">
					<div class="advdw-card-head">
						<span class="advdw-card-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-admin-plugins' ); ?></span>
						<div>
							<span class="advdw-card-label"><?php esc_html_e( 'Plugins', 'telltale-dashboard-widgets' ); ?></span>
							<span class="advdw-card-value" data-stat="plugins-total"><?php echo esc_html( number_format_i18n( $plugins['total'] ) ); ?></span>
							<span class="advdw-item-meta">
								<?php
								/* translators: %s: count */
								printf( esc_html__( '%s active', 'telltale-dashboard-widgets' ), '<span data-stat="plugins-active">' . esc_html( number_format_i18n( $plugins['active'] ) ) . '</span>' );
								?>
							</span>
						</div>
					</div>
					<div class="advdw-card-status">
						<?php if ( $p_update ) : ?>
							<span class="advdw-item-update advdw-row-status"><?php echo esc_html( $n_updates( count( $p_update ) ) ); ?></span>
						<?php else : ?>
							<span class="advdw-item-meta advdw-row-status"><?php echo wp_kses( $ok, self::allowed_html() ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $p_update && current_user_can( 'update_plugins' ) ) : ?>
						<div class="advdw-item-actions">
							<button type="button" class="button button-small advdw-update-all" data-scope="plugin"><?php echo esc_html( _n( 'Update plugin', 'Update plugins', count( $p_update ), 'telltale-dashboard-widgets' ) ); ?></button>
						</div>
					<?php endif; ?>
				</div>

				<?php // Translations. ?>
				<div class="advdw-card <?php echo $core['translations'] ? 'has-update' : ''; ?>" data-update-row="translations">
					<div class="advdw-card-head">
						<span class="advdw-card-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-translation' ); ?></span>
						<div>
							<span class="advdw-card-label"><?php esc_html_e( 'Translations', 'telltale-dashboard-widgets' ); ?></span>
							<span class="advdw-card-value advdw-card-value-text"><?php echo esc_html( $core['locale'] ); ?></span>
						</div>
					</div>
					<div class="advdw-card-status">
						<?php if ( $core['translations'] ) : ?>
							<span class="advdw-item-update advdw-row-status"><?php echo esc_html( $n_updates( $core['translations'] ) ); ?></span>
						<?php else : ?>
							<span class="advdw-item-meta advdw-row-status"><?php echo wp_kses( $ok, self::allowed_html() ); ?></span>
						<?php endif; ?>
						<span class="advdw-item-error" role="alert" hidden></span>
					</div>
					<?php if ( $core['translations'] && current_user_can( 'update_languages' ) ) : ?>
						<div class="advdw-item-actions">
							<button type="button" class="button button-small advdw-translations-update"><?php esc_html_e( 'Update translations', 'telltale-dashboard-widgets' ); ?></button>
						</div>
					<?php endif; ?>
				</div>

				<?php self::render_status_cards(); ?>
			</div>

			<?php // Updates, plus site settings worth keeping an eye on: one row when there's room. ?>
			<div class="advdw-facts">
				<?php // Overall update status. ?>
				<div class="advdw-banner <?php echo $total ? 'is-update' : 'is-good'; ?>" data-banner>
					<span class="advdw-banner-icon" aria-hidden="true"><?php ADVDW_Icons::render( $total ? 'dashicons-update' : 'dashicons-yes' ); ?></span>
					<div class="advdw-banner-text">
						<strong data-banner-title><?php echo esc_html( $total ? $n_updates( $total ) : __( 'Everything is up to date', 'telltale-dashboard-widgets' ) ); ?></strong>
						<span class="advdw-footnote">
							<?php
							if ( $core['last_checked'] ) {
								/* translators: %s: human time diff */
								printf( esc_html__( 'Last checked %s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $core['last_checked'] ) ) );
							} else {
								esc_html_e( 'Not checked for updates yet', 'telltale-dashboard-widgets' );
							}
							?>
							<?php // A reload arrow, not the update icon: this only checks, it never installs anything. ?>
							<button type="button" class="advdw-icon-button advdw-icon-button-text advdw-check-updates" title="<?php esc_attr_e( 'Check for updates now (nothing is installed)', 'telltale-dashboard-widgets' ); ?>">
								<?php ADVDW_Icons::render( 'dashicons-image-rotate' ); ?>
								<span><?php esc_html_e( 'Check now', 'telltale-dashboard-widgets' ); ?></span>
							</button>
						</span>
					</div>
					<?php if ( $total ) : ?>
						<button type="button" class="button button-primary advdw-update-all" data-scope="all">
							<?php ADVDW_Icons::render( 'dashicons-update' ); ?>
							<span>
								<?php
								/* translators: %s: count */
								printf( esc_html__( 'Update all (%s)', 'telltale-dashboard-widgets' ), '<span data-stat="updates-total">' . esc_html( number_format_i18n( $total ) ) . '</span>' );
								?>
							</span>
						</button>
					<?php endif; ?>
				</div>

				<div class="advdw-fact <?php echo $public ? 'is-good' : ( 'production' === $core['environment'] ? 'is-critical' : 'is-warning' ); ?>">
					<span class="advdw-fact-icon" aria-hidden="true"><?php ADVDW_Icons::render( $public ? 'dashicons-visibility' : 'dashicons-hidden' ); ?></span>
					<div>
						<span class="advdw-card-label"><?php esc_html_e( 'Search engines', 'telltale-dashboard-widgets' ); ?></span>
						<?php if ( $public ) : ?>
							<span><?php echo wp_kses( self::status_icon( 'good' ), self::allowed_html() ); ?><?php esc_html_e( 'Visible', 'telltale-dashboard-widgets' ); ?></span>
						<?php else : ?>
							<span><?php echo wp_kses( self::status_icon( 'production' === $core['environment'] ? 'critical' : 'recommended' ), self::allowed_html() ); ?><?php esc_html_e( 'Hidden from search engines', 'telltale-dashboard-widgets' ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a class="advdw-fact-link" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Change', 'telltale-dashboard-widgets' ); ?></a>
					<?php endif; ?>
				</div>
				<div class="advdw-fact">
					<span class="advdw-fact-icon" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-email-alt' ); ?></span>
					<div>
						<span class="advdw-card-label"><?php esc_html_e( 'Admin email', 'telltale-dashboard-widgets' ); ?></span>
						<a href="mailto:<?php echo esc_attr( $core['admin_email'] ); ?>"><?php echo esc_html( $core['admin_email'] ); ?></a>
						<?php if ( $new_mail && $new_mail !== $core['admin_email'] ) : ?>
							<span class="advdw-item-meta">
								<?php
								/* translators: %s: email */
								printf( esc_html__( 'Change to %s awaiting confirmation', 'telltale-dashboard-widgets' ), esc_html( $new_mail ) );
								?>
							</span>
						<?php endif; ?>
					</div>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a class="advdw-fact-link" href="<?php echo esc_url( admin_url( 'options-general.php#new_admin_email' ) ); ?>"><?php esc_html_e( 'Change', 'telltale-dashboard-widgets' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php self::render_update_history(); ?>

			<?php if ( current_user_can( 'manage_options' ) && ADVDW_Settings::enabled( 'ai_prompt' ) ) : ?>
				<p class="advdw-ai-row">
					<?php ADVDW_Icons::render( 'dashicons-clipboard' ); ?>
					<button type="button" class="button-link advdw-ai-prompt"><?php esc_html_e( 'Copy AI prompt', 'telltale-dashboard-widgets' ); ?></button>
					<span class="advdw-item-meta"><?php esc_html_e( 'Everything flagged here, written up for an AI assistant to plan the fixes.', 'telltale-dashboard-widgets' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The last updates installed, by anyone or automatically. */
	private static function render_update_history() {
		$history = array_slice( ADVDW_Updates::history(), 0, 12 );
		if ( ! $history ) {
			return;
		}
		$labels = array(
			'plugin'      => __( 'Plugin', 'telltale-dashboard-widgets' ),
			'theme'       => __( 'Theme', 'telltale-dashboard-widgets' ),
			'core'        => __( 'WordPress', 'telltale-dashboard-widgets' ),
			'translation' => __( 'Translations', 'telltale-dashboard-widgets' ),
		);
		?>
		<details class="advdw-accordion advdw-update-history" data-advdw-key="update-history">
			<summary>
				<?php ADVDW_Icons::render( 'dashicons-backup' ); ?>
				<span class="advdw-accordion-title"><?php esc_html_e( 'Recently updated', 'telltale-dashboard-widgets' ); ?></span>
				<span class="advdw-accordion-meta">
					<?php
					/* translators: 1: what was updated, 2: human time diff */
					echo esc_html( sprintf( __( '%1$s, %2$s ago', 'telltale-dashboard-widgets' ), ADVDW_Updates::history_label( $history[0] ), human_time_diff( $history[0]['time'] ) ) );
					?>
				</span>
			</summary>
			<div class="advdw-accordion-body">
				<ul class="advdw-items advdw-history-list">
					<?php foreach ( $history as $row ) : ?>
						<li class="advdw-item">
							<span class="advdw-badge"><?php echo esc_html( isset( $labels[ $row['type'] ] ) ? $labels[ $row['type'] ] : $row['type'] ); ?></span>
							<span class="advdw-item-name"><?php echo esc_html( ADVDW_Updates::history_label( $row ) ); ?></span>
							<span class="advdw-item-meta">
								<?php
								if ( $row['auto'] ) {
									/* translators: %s: human time diff */
									echo esc_html( sprintf( __( 'automatically, %s ago', 'telltale-dashboard-widgets' ), human_time_diff( $row['time'] ) ) );
								} elseif ( $row['by'] ) {
									/* translators: 1: username, 2: human time diff */
									echo esc_html( sprintf( __( 'by %1$s, %2$s ago', 'telltale-dashboard-widgets' ), $row['by'], human_time_diff( $row['time'] ) ) );
								} else {
									/* translators: %s: human time diff */
									echo esc_html( sprintf( __( '%s ago', 'telltale-dashboard-widgets' ), human_time_diff( $row['time'] ) ) );
								}
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</details>
		<?php
	}

	/**
	 * Overview cards summarising the Email, Health and Debugging widgets.
	 * Each links to its full widget (or the matching admin screen if hidden).
	 */
	private static function render_status_cards() {
		$cards = array();

		// Email delivery.
		$mail     = ADVDW_Mail::detect();
		$failures = ADVDW_Mail::open_failures();
		$errors   = ! empty( $mail['config']['errors'] );
		if ( $failures || $errors ) {
			$status = 'critical';
			$text   = $failures
				/* translators: %s: count */
				? sprintf( _n( '%s failed email in the last 7 days', '%s failed emails in the last 7 days', count( $failures ), 'telltale-dashboard-widgets' ), number_format_i18n( count( $failures ) ) )
				/* translators: %s: plugin name */
				: sprintf( __( '%s is reporting errors', 'telltale-dashboard-widgets' ), $mail['primary']['name'] );
		} elseif ( ! $mail['primary'] ) {
			$status = 'recommended';
			$text   = __( 'No SMTP plugin — using PHP mail()', 'telltale-dashboard-widgets' );
		} else {
			$status = 'good';
			$text   = __( 'No failed emails in the last 7 days', 'telltale-dashboard-widgets' );
		}
		$cards[] = array(
			'widget' => 'advdw_email',
			'url'    => $mail['config']['settings_url'] ?? '',
			'icon'   => 'dashicons-email-alt',
			'label'  => __( 'Email delivery', 'telltale-dashboard-widgets' ),
			'value'  => $mail['primary'] ? $mail['primary']['name'] : __( 'PHP mail()', 'telltale-dashboard-widgets' ),
			'text'   => $text,
			'status' => $status,
		);

		// Health checks: the same WordPress Site Health results as the Health widget.
		$health   = ADVDW_Data::health();
		$sh       = $health['site_health'];
		$critical = $sh ? $sh['counts']['critical'] : 0;
		$review   = $sh ? $sh['counts']['recommended'] : 0;
		$passed   = $sh ? $sh['counts']['good'] : 0;
		if ( ! $sh ) {
			$value  = __( 'Not checked yet', 'telltale-dashboard-widgets' );
			$status = 'info';
		} elseif ( $critical ) {
			/* translators: %s: count */
			$value  = sprintf( _n( '%s critical issue', '%s critical issues', $critical, 'telltale-dashboard-widgets' ), number_format_i18n( $critical ) );
			$status = 'critical';
		} elseif ( $review ) {
			/* translators: %s: count */
			$value  = sprintf( _n( '%s to review', '%s to review', $review, 'telltale-dashboard-widgets' ), number_format_i18n( $review ) );
			$status = 'recommended';
		} else {
			$value  = __( 'All good', 'telltale-dashboard-widgets' );
			$status = 'good';
		}
		$cards[] = array(
			'widget' => 'advdw_health',
			'url'    => admin_url( 'site-health.php' ),
			'icon'   => 'dashicons-heart',
			'label'  => __( 'Health checks', 'telltale-dashboard-widgets' ),
			'value'  => $value,
			'text'   => $sh
				? sprintf(
					/* translators: 1: passed count, 2: recommended count */
					__( '%1$s passed · %2$s recommended', 'telltale-dashboard-widgets' ),
					number_format_i18n( $passed ),
					number_format_i18n( $review )
				)
				: __( 'Not run yet. See the Health Checks widget.', 'telltale-dashboard-widgets' ),
			'status' => $status,
		);

		// Debugging & error log.
		$debug   = ADVDW_Data::debug();
		$summary = ADVDW_Error_Log::info() ? ADVDW_Error_Log::summary() : null;
		$mode    = $debug['WP_DEBUG']
			/* translators: %s: environment type */
			? sprintf( __( 'Debug mode on (%s)', 'telltale-dashboard-widgets' ), $debug['environment'] )
			: __( 'Debug mode off', 'telltale-dashboard-widgets' );
		if ( ! $summary ) {
			$value  = __( 'No error log', 'telltale-dashboard-widgets' );
			$status = $debug['WP_DEBUG'] && 'production' === $debug['environment'] ? 'recommended' : 'good';
		} else {
			/* translators: %s: count */
			$value  = sprintf( _n( '%s error in 24h', '%s errors in 24h', $summary['day'], 'telltale-dashboard-widgets' ), number_format_i18n( $summary['day'] ) );
			$status = $summary['counts']['fatal'] ? 'critical' : ( $summary['day'] ? 'recommended' : 'good' );
			if ( $summary['counts']['fatal'] ) {
				/* translators: %s: count */
				$mode = sprintf( _n( '%s fatal error in recent log', '%s fatal errors in recent log', $summary['counts']['fatal'], 'telltale-dashboard-widgets' ), number_format_i18n( $summary['counts']['fatal'] ) ) . ' · ' . $mode;
			}
		}
		if ( $debug['WP_DEBUG'] && $debug['WP_DEBUG_DISPLAY'] && 'production' === $debug['environment'] ) {
			$status = 'critical';
		}
		$cards[] = array(
			'widget' => 'advdw_debug',
			'url'    => ADVDW_Error_Log::page_url(),
			'icon'   => 'dashicons-code-standards',
			'label'  => __( 'Debugging & error log', 'telltale-dashboard-widgets' ),
			'value'  => $value,
			'text'   => $mode,
			'status' => $status,
		);

		$classes = array(
			'good'        => '',
			'info'        => 'is-info',
			'recommended' => 'is-warning',
			'critical'    => 'is-critical',
		);

		foreach ( $cards as $card ) :
			?>
			<div class="advdw-card <?php echo esc_attr( $classes[ $card['status'] ] ); ?>">
				<div class="advdw-card-head">
					<span class="advdw-card-icon" aria-hidden="true"><?php ADVDW_Icons::render( $card['icon'] ); ?></span>
					<div>
						<span class="advdw-card-label"><?php echo esc_html( $card['label'] ); ?></span>
						<span class="advdw-card-value advdw-card-value-text"><?php echo esc_html( $card['value'] ); ?></span>
					</div>
				</div>
				<div class="advdw-card-status">
					<span class="advdw-item-meta"><?php echo wp_kses( self::status_icon( $card['status'] ) . esc_html( $card['text'] ), self::allowed_html() ); ?></span>
				</div>
				<div class="advdw-item-actions">
					<a class="button button-small advdw-jump" href="<?php echo esc_url( $card['url'] ? $card['url'] : admin_url() ); ?>" data-widget="<?php echo esc_attr( $card['widget'] ); ?>"><?php esc_html_e( 'View details', 'telltale-dashboard-widgets' ); ?></a>
				</div>
			</div>
			<?php
		endforeach;
	}

	/* ------------------------------------------------------------------
	 * Widget: Plugins
	 * ------------------------------------------------------------------ */

	public static function render_plugins() {
		$data = ADVDW_Data::plugins();
		?>
		<div class="advdw-widget advdw-plugins" data-list="plugin">
			<div class="advdw-stats advdw-stats-compact">
				<?php
				self::stat( __( 'Installed', 'telltale-dashboard-widgets' ), $data['total'], '', '', 'plugins-total' );
				self::stat( __( 'Active', 'telltale-dashboard-widgets' ), $data['active'], '', 'good', 'plugins-active' );
				self::stat( __( 'Inactive', 'telltale-dashboard-widgets' ), $data['inactive'], '', $data['inactive'] ? 'recommended' : '', 'plugins-inactive' );
				self::stat( __( 'Updates', 'telltale-dashboard-widgets' ), $data['updates'], '', $data['updates'] ? 'update' : 'good', 'plugins-updates' );
				?>
			</div>

			<?php if ( $data['updates'] && current_user_can( 'update_plugins' ) ) : ?>
				<p class="advdw-toolbar">
					<button type="button" class="button button-primary advdw-update-all" data-scope="plugin">
						<?php ADVDW_Icons::render( 'dashicons-update' ); ?>
						<?php
						/* translators: %s: count */
						printf( esc_html( _n( 'Update %s plugin', 'Update %s plugins', $data['updates'], 'telltale-dashboard-widgets' ) ), '<span data-stat="plugins-updates">' . esc_html( number_format_i18n( $data['updates'] ) ) . '</span>' );
						?>
					</button>
				</p>
			<?php endif; ?>

			<details class="advdw-accordion" data-advdw-key="plugins">
				<summary>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Installed plugins', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-count" data-stat="plugins-total"><?php echo esc_html( number_format_i18n( $data['total'] ) ); ?></span>
					<?php echo wp_kses( self::update_pill( $data['updates'], 'plugins-updates' ), self::allowed_html() ); ?>
				</summary>
				<div class="advdw-accordion-body">
					<?php if ( $data['total'] > 6 ) : ?>
						<p class="advdw-filter-wrap">
							<label class="screen-reader-text" for="advdw-filter-plugins"><?php esc_html_e( 'Filter plugins', 'telltale-dashboard-widgets' ); ?></label>
							<input type="search" id="advdw-filter-plugins" class="advdw-filter" placeholder="<?php esc_attr_e( 'Filter plugins…', 'telltale-dashboard-widgets' ); ?>">
						</p>
					<?php endif; ?>
					<ul class="advdw-items">
						<?php
						foreach ( $data['items'] as $plugin ) {
							self::render_plugin_item( $plugin, $data['auto'] );
						}
						?>
					</ul>
				</div>
			</details>

			<?php if ( $data['mu'] || $data['dropins'] ) : ?>
				<details class="advdw-accordion" data-advdw-key="mu-plugins">
					<summary>
						<span class="advdw-accordion-title"><?php esc_html_e( 'Must-use plugins & drop-ins', 'telltale-dashboard-widgets' ); ?></span>
						<span class="advdw-count"><?php echo esc_html( number_format_i18n( count( $data['mu'] ) + count( $data['dropins'] ) ) ); ?></span>
					</summary>
					<div class="advdw-accordion-body">
						<ul class="advdw-items">
							<?php foreach ( $data['mu'] as $file => $mu ) : ?>
								<li class="advdw-item">
									<div class="advdw-item-main">
										<span class="advdw-item-name"><?php echo esc_html( $mu['Name'] ? $mu['Name'] : $file ); ?></span>
										<?php if ( $mu['Version'] ) : ?>
											<span class="advdw-item-version"><?php echo esc_html( $mu['Version'] ); ?></span>
										<?php endif; ?>
										<?php echo wp_kses( self::badge( __( 'Must-use', 'telltale-dashboard-widgets' ), 'advdw-badge-info' ), self::allowed_html() ); ?>
									</div>
								</li>
							<?php endforeach; ?>
							<?php foreach ( $data['dropins'] as $file => $dropin ) : ?>
								<li class="advdw-item">
									<div class="advdw-item-main">
										<span class="advdw-item-name"><code><?php echo esc_html( $file ); ?></code></span>
										<?php if ( $dropin['Name'] ) : ?>
											<span class="advdw-item-meta"><?php echo esc_html( $dropin['Name'] ); ?></span>
										<?php endif; ?>
										<?php echo wp_kses( self::badge( __( 'Drop-in', 'telltale-dashboard-widgets' ), 'advdw-badge-info' ), self::allowed_html() ); ?>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				</details>
			<?php endif; ?>

			<p class="advdw-footer-links">
				<a href="<?php echo esc_url( self_admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Manage plugins', 'telltale-dashboard-widgets' ); ?></a>
				<?php if ( current_user_can( 'install_plugins' ) ) : ?>
					| <a href="<?php echo esc_url( self_admin_url( 'plugin-install.php' ) ); ?>"><?php esc_html_e( 'Add new', 'telltale-dashboard-widgets' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	private static function render_plugin_item( $plugin, $auto_enabled ) {
		$update  = $plugin['update'];
		$classes = array( 'advdw-item', $plugin['active'] ? 'is-active' : 'is-inactive' );
		if ( $update ) {
			$classes[] = 'has-update';
		}
		?>
		<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			data-type="plugin"
			data-id="<?php echo esc_attr( $plugin['file'] ); ?>"
			data-slug="<?php echo esc_attr( $plugin['slug'] ); ?>"
			data-name="<?php echo esc_attr( $plugin['name'] ); ?>"
			data-self="<?php echo $plugin['self'] ? '1' : '0'; ?>"
			data-search="<?php echo esc_attr( strtolower( $plugin['name'] . ' ' . $plugin['author'] . ' ' . $plugin['slug'] ) ); ?>">
			<div class="advdw-item-main">
				<span class="advdw-item-name" title="<?php echo esc_attr( $plugin['description'] ); ?>"><?php echo esc_html( $plugin['name'] ); ?></span>
				<span class="advdw-item-version"><?php echo esc_html( $plugin['version'] ); ?></span>
				<span class="advdw-badge advdw-state-badge <?php echo $plugin['active'] ? 'advdw-badge-good' : ''; ?>">
					<?php $plugin['active'] ? esc_html_e( 'Active', 'telltale-dashboard-widgets' ) : esc_html_e( 'Inactive', 'telltale-dashboard-widgets' ); ?>
				</span>
				<?php
				if ( $plugin['network'] ) {
					echo wp_kses( self::badge( __( 'Network active', 'telltale-dashboard-widgets' ), 'advdw-badge-info' ), self::allowed_html() );
				}
				?>
				<span class="advdw-badge advdw-badge-info advdw-auto-badge" <?php echo $plugin['auto_update'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Auto-updates on', 'telltale-dashboard-widgets' ); ?></span>
				<?php if ( $plugin['author'] ) : ?>
					<span class="advdw-item-meta">
						<?php
						/* translators: %s: author */
						printf( esc_html__( 'by %s', 'telltale-dashboard-widgets' ), esc_html( $plugin['author'] ) );
						?>
					</span>
				<?php endif; ?>
				<?php
				$abandoned = ADVDW_Updates::abandoned();
				if ( isset( $abandoned[ $plugin['slug'] ] ) && $abandoned[ $plugin['slug'] ]['file'] === $plugin['file'] ) :
					$flag = $abandoned[ $plugin['slug'] ];
					?>
					<span class="advdw-item-flag advdw-flag-<?php echo esc_attr( $flag['status'] ); ?>">
						<?php echo wp_kses( self::status_icon( 'closed' === $flag['status'] ? 'critical' : 'recommended' ), self::allowed_html() ); ?>
						<?php echo esc_html( $flag['reason'] ); ?>
					</span>
				<?php endif; ?>
				<?php if ( $update ) : ?>
					<span class="advdw-item-update">
						<?php echo wp_kses( self::status_icon( 'update' ), self::allowed_html() ); ?>
						<?php
						/* translators: %s: version */
						printf( esc_html__( 'Version %s available', 'telltale-dashboard-widgets' ), esc_html( $update['version'] ) );
						$held = $plugin['auto_update'] ? ADVDW_Updates::delayed_until( 'plugin', $plugin['file'], $update['version'] ) : 0;
						if ( $held ) {
							/* translators: %s: date */
							echo ' <span class="advdw-item-meta">' . esc_html( sprintf( __( 'Installs automatically on %s', 'telltale-dashboard-widgets' ), wp_date( get_option( 'date_format' ), $held ) ) ) . '</span>';
						}
						echo wp_kses( self::info_button( 'plugin', $plugin['slug'], $plugin['name'], $plugin['version'], $update['version'] ), self::allowed_html() );
						if ( ! $update['compatible'] ) {
							echo ' <span class="advdw-text-error">' . esc_html__( 'Not compatible with your PHP/WordPress version', 'telltale-dashboard-widgets' ) . '</span>';
						} elseif ( $update['tested'] && ! is_wp_version_compatible( $update['tested'] ) ) {
							// Tested-up-to is lower than the installed WP version.
							echo ' <span class="advdw-item-meta">' . esc_html(
								/* translators: %s: WP version */
								sprintf( __( 'Tested up to WP %s', 'telltale-dashboard-widgets' ), $update['tested'] )
							) . '</span>';
						}
						?>
					</span>
					<?php if ( $update['notice'] ) : ?>
						<span class="advdw-upgrade-notice"><?php echo esc_html( $update['notice'] ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
				<span class="advdw-item-error" role="alert" hidden></span>
			</div>
			<div class="advdw-item-actions">
				<?php if ( $update && current_user_can( 'update_plugins' ) ) : ?>
					<?php if ( ! $update['has_package'] ) : ?>
						<span class="advdw-item-meta" title="<?php esc_attr_e( 'The update package is unavailable — a licence may be required.', 'telltale-dashboard-widgets' ); ?>"><?php esc_html_e( 'Update unavailable', 'telltale-dashboard-widgets' ); ?></span>
					<?php else : ?>
						<button type="button" class="button button-primary button-small advdw-do-update" data-to="<?php echo esc_attr( $update['version'] ); ?>" <?php disabled( ! $update['compatible'] ); ?>>
							<?php
							/* translators: %s: version */
							printf( esc_html__( 'Update to %s', 'telltale-dashboard-widgets' ), esc_html( $update['version'] ) );
							?>
						</button>
					<?php endif; ?>
				<?php endif; ?>
				<span class="visible row-actions">
					<?php if ( current_user_can( 'activate_plugins' ) && ! $plugin['network'] ) : ?>
						<button type="button" class="button-link advdw-do-toggle" data-state="<?php echo $plugin['active'] ? 'deactivate' : 'activate'; ?>">
							<?php $plugin['active'] ? esc_html_e( 'Deactivate', 'telltale-dashboard-widgets' ) : esc_html_e( 'Activate', 'telltale-dashboard-widgets' ); ?>
						</button>
					<?php endif; ?>
					<?php if ( $auto_enabled && current_user_can( 'update_plugins' ) ) : ?>
						<span class="advdw-sep">|</span>
						<button type="button" class="button-link advdw-do-auto" data-state="<?php echo $plugin['auto_update'] ? 'disable' : 'enable'; ?>">
							<?php $plugin['auto_update'] ? esc_html_e( 'Disable auto-updates', 'telltale-dashboard-widgets' ) : esc_html_e( 'Enable auto-updates', 'telltale-dashboard-widgets' ); ?>
						</button>
					<?php endif; ?>
					<?php if ( current_user_can( 'delete_plugins' ) && ! $plugin['network'] ) : ?>
						<span class="advdw-sep">|</span>
						<button type="button" class="button-link button-link-delete advdw-do-delete"><?php esc_html_e( 'Delete', 'telltale-dashboard-widgets' ); ?></button>
					<?php endif; ?>
				</span>
			</div>
		</li>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Widget: Themes
	 * ------------------------------------------------------------------ */

	public static function render_themes() {
		$data   = ADVDW_Data::themes();
		$active = $data['active'];
		?>
		<div class="advdw-widget advdw-themes" data-list="theme">
			<?php if ( $data['updates'] && current_user_can( 'update_themes' ) ) : ?>
				<p class="advdw-toolbar">
					<button type="button" class="button button-primary advdw-update-all" data-scope="theme">
						<?php ADVDW_Icons::render( 'dashicons-update' ); ?>
						<?php
						/* translators: %s: count */
						printf( esc_html( _n( 'Update %s theme', 'Update %s themes', $data['updates'], 'telltale-dashboard-widgets' ) ), '<span data-stat="themes-updates">' . esc_html( number_format_i18n( $data['updates'] ) ) . '</span>' );
						?>
					</button>
				</p>
			<?php endif; ?>

			<?php if ( $active ) : ?>
				<ul class="advdw-items advdw-active-theme">
					<?php self::render_theme_item( $active ); ?>
				</ul>
			<?php endif; ?>

			<?php if ( $data['others'] ) : ?>
				<details class="advdw-accordion" data-advdw-key="themes">
					<summary>
						<span class="advdw-accordion-title"><?php esc_html_e( 'Other installed themes', 'telltale-dashboard-widgets' ); ?></span>
						<span class="advdw-count" data-stat="themes-others"><?php echo esc_html( number_format_i18n( count( $data['others'] ) ) ); ?></span>
						<?php echo wp_kses( self::update_pill( count( array_filter( wp_list_pluck( $data['others'], 'update' ) ) ), 'themes-others-updates' ), self::allowed_html() ); ?>
					</summary>
					<div class="advdw-accordion-body">
						<ul class="advdw-items">
							<?php
							foreach ( $data['others'] as $theme ) {
								self::render_theme_item( $theme );
							}
							?>
						</ul>
					</div>
				</details>
			<?php endif; ?>

			<p class="advdw-footer-links">
				<a href="<?php echo esc_url( admin_url( 'themes.php' ) ); ?>"><?php esc_html_e( 'Manage themes', 'telltale-dashboard-widgets' ); ?></a>
				<?php if ( $active && current_user_can( 'edit_theme_options' ) ) : ?>
					| <a href="<?php echo esc_url( $active['block'] ? admin_url( 'site-editor.php' ) : admin_url( 'customize.php' ) ); ?>">
						<?php $active['block'] ? esc_html_e( 'Open Site Editor', 'telltale-dashboard-widgets' ) : esc_html_e( 'Customize', 'telltale-dashboard-widgets' ); ?>
					</a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	private static function render_theme_item( $theme ) {
		$update  = $theme['update'];
		$classes = array( 'advdw-item', 'advdw-theme-item', $theme['active'] ? 'is-active' : 'is-inactive' );
		if ( $update ) {
			$classes[] = 'has-update';
		}
		?>
		<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			data-type="theme"
			data-id="<?php echo esc_attr( $theme['stylesheet'] ); ?>"
			data-slug="<?php echo esc_attr( $theme['stylesheet'] ); ?>"
			data-name="<?php echo esc_attr( $theme['name'] ); ?>"
			data-search="<?php echo esc_attr( strtolower( $theme['name'] . ' ' . $theme['author'] ) ); ?>">
			<?php if ( $theme['screenshot'] ) : ?>
				<img class="advdw-theme-shot" src="<?php echo esc_url( $theme['screenshot'] ); ?>" alt="" loading="lazy" width="<?php echo $theme['active'] ? 96 : 64; ?>">
			<?php else : ?>
				<span class="advdw-theme-shot advdw-theme-shot-empty" aria-hidden="true"><?php ADVDW_Icons::render( 'dashicons-admin-appearance' ); ?></span>
			<?php endif; ?>
			<div class="advdw-item-main">
				<span class="advdw-item-name"><?php echo esc_html( $theme['name'] ); ?></span>
				<span class="advdw-item-version"><?php echo esc_html( $theme['version'] ); ?></span>
				<?php
				if ( $theme['active'] ) {
					echo wp_kses( self::badge( __( 'Active theme', 'telltale-dashboard-widgets' ), 'advdw-badge-good' ), self::allowed_html() );
				}
				if ( $theme['is_parent'] ) {
					echo wp_kses( self::badge( __( 'Parent of active theme', 'telltale-dashboard-widgets' ), 'advdw-badge-info' ), self::allowed_html() );
				}
				echo wp_kses( self::badge( $theme['block'] ? __( 'Block theme', 'telltale-dashboard-widgets' ) : __( 'Classic theme', 'telltale-dashboard-widgets' ) ), self::allowed_html() );
				?>
				<span class="advdw-badge advdw-badge-info advdw-auto-badge" <?php echo $theme['auto_update'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Auto-updates on', 'telltale-dashboard-widgets' ); ?></span>
				<span class="advdw-item-meta">
					<?php
					if ( $theme['author'] ) {
						/* translators: %s: author */
						printf( esc_html__( 'by %s', 'telltale-dashboard-widgets' ), esc_html( $theme['author'] ) );
					}
					if ( $theme['parent'] ) {
						echo ' · ';
						/* translators: %s: parent theme */
						printf( esc_html__( 'child of %s', 'telltale-dashboard-widgets' ), esc_html( $theme['parent'] ) );
					}
					?>
				</span>
				<?php if ( $update ) : ?>
					<span class="advdw-item-update">
						<?php echo wp_kses( self::status_icon( 'update' ), self::allowed_html() ); ?>
						<?php
						/* translators: %s: version */
						printf( esc_html__( 'Version %s available', 'telltale-dashboard-widgets' ), esc_html( $update['version'] ) );
						echo wp_kses( self::info_button( 'theme', $theme['stylesheet'], $theme['name'], $theme['version'], $update['version'] ), self::allowed_html() );
						if ( ! $update['compatible'] ) {
							echo ' <span class="advdw-text-error">' . esc_html__( 'Not compatible with your PHP/WordPress version', 'telltale-dashboard-widgets' ) . '</span>';
						}
						?>
					</span>
				<?php endif; ?>
				<span class="advdw-item-error" role="alert" hidden></span>
			</div>
			<div class="advdw-item-actions">
				<?php if ( $update && current_user_can( 'update_themes' ) ) : ?>
					<?php if ( ! $update['has_package'] ) : ?>
						<span class="advdw-item-meta"><?php esc_html_e( 'Update unavailable', 'telltale-dashboard-widgets' ); ?></span>
					<?php else : ?>
						<button type="button" class="button button-primary button-small advdw-do-update" data-to="<?php echo esc_attr( $update['version'] ); ?>" <?php disabled( ! $update['compatible'] ); ?>>
							<?php
							/* translators: %s: version */
							printf( esc_html__( 'Update to %s', 'telltale-dashboard-widgets' ), esc_html( $update['version'] ) );
							?>
						</button>
					<?php endif; ?>
				<?php endif; ?>
				<span class="visible row-actions">
					<?php
					$links = array();
					if ( ! $theme['active'] && current_user_can( 'switch_themes' ) ) {
						$links[] = '<button type="button" class="button-link advdw-do-activate-theme">' . esc_html__( 'Activate', 'telltale-dashboard-widgets' ) . '</button>';
					}
					if ( ! $theme['active'] && ! $theme['is_parent'] && current_user_can( 'delete_themes' ) ) {
						$links[] = '<button type="button" class="button-link button-link-delete advdw-do-delete">' . esc_html__( 'Delete', 'telltale-dashboard-widgets' ) . '</button>';
					}
					echo wp_kses( implode( ' <span class="advdw-sep">|</span> ', $links ), self::allowed_html() );
					?>
				</span>
			</div>
		</li>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Widget: Server, PHP & Database
	 * ------------------------------------------------------------------ */

	/**
	 * PHP version status, shared by the Overview card and the Server widget.
	 * Combines WordPress's own check with the latest release for this branch
	 * from php.net (when that lookup is turned on).
	 *
	 * @return array [ status, notes[], release|null, summary ]
	 */
	public static function php_state() {
		$server     = ADVDW_Data::server();
		$php_status = $server['php_secure'] ? ( $server['php_recommended'] && version_compare( $server['php'], $server['php_recommended'], '<' ) ? 'recommended' : 'good' ) : 'critical';
		$summary    = 'good' === $php_status ? '' : __( 'Update recommended', 'telltale-dashboard-widgets' );
		$php_notes  = array();

		// Patch releases and end-of-life dates for this branch, from php.net (opt-in).
		$php_rel = ADVDW_Data::php_release();
		if ( $php_rel ) {
			if ( 'eol' === $php_rel['state'] ) {
				$php_status  = 'critical';
				/* translators: %s: PHP branch, e.g. 8.1 */
				$php_notes[] = sprintf( __( 'PHP %s no longer receives security fixes.', 'telltale-dashboard-widgets' ), $php_rel['branch'] );
				$summary     = __( 'No longer supported', 'telltale-dashboard-widgets' );
			} elseif ( version_compare( $server['php'], $php_rel['latest'], '<' ) ) {
				$php_status  = 'critical' === $php_status ? 'critical' : 'recommended';
				/* translators: %s: version */
				$php_notes[] = sprintf( __( '%s is available for this branch.', 'telltale-dashboard-widgets' ), $php_rel['latest'] );
				/* translators: %s: version */
				$summary = sprintf( __( '%s available', 'telltale-dashboard-widgets' ), $php_rel['latest'] );
			}
			if ( 'security' === $php_rel['state'] && $php_rel['security_end'] ) {
				/* translators: %s: date */
				$php_notes[] = sprintf( __( 'Security fixes only, until %s.', 'telltale-dashboard-widgets' ), date_i18n( get_option( 'date_format' ), $php_rel['security_end'] ) );
			}
		}

		if ( ! $summary ) {
			$summary = $php_rel ? __( 'Latest release', 'telltale-dashboard-widgets' ) : __( 'Supported version', 'telltale-dashboard-widgets' );
		}

		return array(
			'status'  => $php_status,
			'notes'   => $php_notes,
			'release' => $php_rel,
			'summary' => $summary,
		);
	}

	public static function render_server() {
		$server = ADVDW_Data::server();
		$db     = ADVDW_Data::database();
		$host   = ADVDW_DNS::site_host();

		$php        = self::php_state();
		$php_status = $php['status'];
		$php_rel    = $php['release'];
		$php_notes  = $php['notes'];

		$php_value = self::status_icon( $php_status ) . esc_html( $server['php'] ) . ' <span class="advdw-item-meta">(' . esc_html( $server['php_sapi'] . ', ' . $server['php_bits'] . '-bit' ) . ')</span>';
		foreach ( $php_notes as $note ) {
			$php_value .= '<br><span class="advdw-item-meta">' . esc_html( $note ) . '</span>';
		}
		if ( ! $php_rel && ! ADVDW_Settings::enabled( 'php_releases' ) && current_user_can( 'manage_options' ) ) {
			$php_value .= '<br><span class="advdw-item-meta">' . sprintf(
				/* translators: %s: settings link */
				esc_html__( 'Not compared with the latest PHP release. Turn on %s in settings to check.', 'telltale-dashboard-widgets' ),
				'<a href="' . esc_url( ADVDW_Settings::url() ) . '">' . esc_html__( 'Latest PHP releases', 'telltale-dashboard-widgets' ) . '</a>'
			) . '</span>';
		}
		if ( 'good' !== $php_status ) {
			$php_value .= '<br><a href="' . esc_url( $server['php_update_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn about updating PHP', 'telltale-dashboard-widgets' ) . '</a>';
			if ( $server['php_recommended'] ) {
				/* translators: %s: version */
				$php_value .= ' <span class="advdw-item-meta">' . esc_html( sprintf( __( '(%s+ recommended)', 'telltale-dashboard-widgets' ), $server['php_recommended'] ) ) . '</span>';
			}
		}

		$software   = $server['software'] ? strtok( $server['software'], ' ' ) : __( 'Unknown server', 'telltale-dashboard-widgets' );
		$os_short   = function_exists( 'php_uname' ) ? php_uname( 's' ) : PHP_OS;
		$disk_used  = null !== $server['disk_free'] && $server['disk_total'] ? 1 - $server['disk_free'] / $server['disk_total'] : null;
		$server_sum = $software . ' · ' . $os_short . ( null !== $disk_used ? ' · ' . sprintf( /* translators: %s: percent */ __( 'disk %s%% used', 'telltale-dashboard-widgets' ), round( $disk_used * 100 ) ) : '' );
		$php_sum    = $server['php'] . ' · ' . $server['memory_limit'] . ( $server['missing_ext'] ? ' · ' . sprintf( /* translators: %d: count */ _n( '%d missing extension', '%d missing extensions', count( $server['missing_ext'] ), 'telltale-dashboard-widgets' ), count( $server['missing_ext'] ) ) : '' );
		$db_sum     = $db['type'] . ' ' . $db['version'] . ( null !== $db['size'] ? ' · ' . size_format( $db['size'], 1 ) : '' ) . ' · ' . sprintf( /* translators: %s: count */ _n( '%s table', '%s tables', $db['tables'], 'telltale-dashboard-widgets' ), number_format_i18n( $db['tables'] ) );
		?>
		<div class="advdw-widget advdw-server">
			<details class="advdw-accordion" data-advdw-key="srv-hosting">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-location' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Hosting', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta" id="advdw-geo-summary"><?php esc_html_e( 'Looking up…', 'telltale-dashboard-widgets' ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<div id="advdw-geo" class="advdw-geo" aria-live="polite">
						<p class="advdw-pad"><span class="spinner is-active"></span> <?php esc_html_e( 'Looking up hosting location…', 'telltale-dashboard-widgets' ); ?></p>
					</div>
				</div>
			</details>

			<details class="advdw-accordion" data-advdw-key="srv-domain">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-admin-site-alt3' ); ?>
					<span class="advdw-accordion-title"><?php echo esc_html( $host ); ?></span>
					<span class="advdw-accordion-meta" id="advdw-domain-summary"><?php esc_html_e( 'Looking up…', 'telltale-dashboard-widgets' ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<div id="advdw-domain" aria-live="polite">
						<p class="advdw-pad"><span class="spinner is-active"></span> <?php esc_html_e( 'Looking up DNS, registration and SSL details…', 'telltale-dashboard-widgets' ); ?></p>
					</div>
				</div>
			</details>

			<details class="advdw-accordion" data-advdw-key="srv-server">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-admin-generic' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Server', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta"><?php echo esc_html( $server_sum ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<table class="widefat striped advdw-table">
						<tbody>
							<?php
							self::row( __( 'Web server', 'telltale-dashboard-widgets' ), $server['software'] ? $server['software'] : '—' );
							self::row( __( 'Operating system', 'telltale-dashboard-widgets' ), $server['os'] );
							self::row( __( 'Hostname', 'telltale-dashboard-widgets' ), $server['hostname'] ? $server['hostname'] : '—' );
							self::row( __( 'Server IP (local)', 'telltale-dashboard-widgets' ), $server['ip'] ? $server['ip'] : '—' );
							if ( null !== $disk_used ) {
								self::row(
									__( 'Disk', 'telltale-dashboard-widgets' ),
									sprintf(
										/* translators: 1: free, 2: total */
										esc_html__( '%1$s free of %2$s', 'telltale-dashboard-widgets' ),
										size_format( $server['disk_free'], 1 ),
										size_format( $server['disk_total'], 1 )
									) . '<span class="advdw-meter' . ( $disk_used > 0.85 ? ' is-warning' : '' ) . '"><span style="width:' . esc_attr( round( $disk_used * 100 ) ) . '%"></span></span>',
									true
								);
							}
							self::row( __( 'Timezone', 'telltale-dashboard-widgets' ), $server['timezone'] );
							?>
						</tbody>
					</table>
				</div>
			</details>

			<details class="advdw-accordion" data-advdw-key="srv-php">
				<summary>
					<?php echo wp_kses( self::status_icon( $php_status ), self::allowed_html() ); ?>
					<span class="advdw-accordion-title">PHP</span>
					<span class="advdw-accordion-meta"><?php echo esc_html( $php_sum ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<table class="widefat striped advdw-table">
						<tbody>
							<?php
							self::row( __( 'Version', 'telltale-dashboard-widgets' ), $php_value, true );
							self::row( __( 'Memory limit', 'telltale-dashboard-widgets' ), $server['memory_limit'] . ( $server['wp_memory_limit'] ? ' · WP ' . $server['wp_memory_limit'] : '' ) . ( $server['wp_max_memory'] ? ' / admin ' . $server['wp_max_memory'] : '' ) );
							self::row( __( 'Max execution time', 'telltale-dashboard-widgets' ), $server['max_execution'] ? $server['max_execution'] . 's' : __( 'Unlimited', 'telltale-dashboard-widgets' ) );
							self::row( __( 'Max upload size', 'telltale-dashboard-widgets' ), $server['upload_max'] . ' · post ' . $server['post_max'] );
							self::row( __( 'Max input vars', 'telltale-dashboard-widgets' ), $server['max_input_vars'] );
							self::row( 'OPcache', self::status_icon( $server['opcache'] ? 'good' : 'recommended' ) . ( $server['opcache'] ? esc_html__( 'Enabled', 'telltale-dashboard-widgets' ) : esc_html__( 'Disabled', 'telltale-dashboard-widgets' ) ), true );
							self::row(
								__( 'Extensions', 'telltale-dashboard-widgets' ),
								$server['missing_ext']
									? self::status_icon( 'recommended' ) . esc_html__( 'Missing:', 'telltale-dashboard-widgets' ) . ' <code>' . implode( '</code> <code>', array_map( 'esc_html', $server['missing_ext'] ) ) . '</code>'
									: self::status_icon( 'good' ) . esc_html__( 'All recommended extensions loaded', 'telltale-dashboard-widgets' ),
								true
							);
							?>
						</tbody>
					</table>
				</div>
			</details>

			<details class="advdw-accordion" data-advdw-key="srv-db">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-database' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Database', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta"><?php echo esc_html( $db_sum ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<table class="widefat striped advdw-table">
						<tbody>
							<?php
							self::row( __( 'Server', 'telltale-dashboard-widgets' ), $db['type'] . ' ' . $db['version'] );
							self::row( __( 'Name', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $db['name'] ) . '</code>', true );
							self::row( __( 'Host', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $db['host'] ) . '</code>', true );
							self::row( __( 'User', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $db['user'] ) . '</code>', true );
							self::row( __( 'Table prefix', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $db['prefix'] ) . '</code>', true );
							self::row(
								__( 'Size', 'telltale-dashboard-widgets' ),
								( null !== $db['size'] ? size_format( $db['size'], 1 ) : '—' ) . ' · ' . sprintf(
									/* translators: %s: count */
									_n( '%s table', '%s tables', $db['tables'], 'telltale-dashboard-widgets' ),
									number_format_i18n( $db['tables'] )
								)
							);
							self::row( __( 'Charset / collation', 'telltale-dashboard-widgets' ), $db['charset'] . ' / ' . ( $db['collate'] ? $db['collate'] : '—' ) );
							?>
						</tbody>
					</table>
				</div>
			</details>

			<?php ADVDW_Server_Info::render_sections(); ?>

			<p class="advdw-footer-links">
				<a href="<?php echo esc_url( admin_url( 'site-health.php?tab=debug' ) ); ?>"><?php esc_html_e( 'Full Site Health info', 'telltale-dashboard-widgets' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * One-line hosting summary for the accordion title.
	 *
	 * @param array|WP_Error $geo Lookup result.
	 * @return string
	 */
	public static function geo_summary( $geo ) {
		if ( is_wp_error( $geo ) ) {
			return 'disabled' === $geo->get_error_code() ? __( 'Location lookup off', 'telltale-dashboard-widgets' ) : __( 'Location unavailable', 'telltale-dashboard-widgets' );
		}
		return implode( ' · ', array_filter( array( trim( self::flag( $geo['country'] ) . ' ' . implode( ', ', array_filter( array( $geo['city'], $geo['country'] ) ) ) ), $geo['org'], $geo['ip'] ) ) );
	}

	private static function flag( $country ) {
		if ( function_exists( 'mb_chr' ) && 2 === strlen( $country ) && ctype_alpha( $country ) ) {
			// Regional indicator symbols → flag emoji.
			$country = strtoupper( $country );
			return mb_chr( 0x1F1E6 + ord( $country[0] ) - 65, 'UTF-8' ) . mb_chr( 0x1F1E6 + ord( $country[1] ) - 65, 'UTF-8' );
		}
		return '';
	}

	/**
	 * HTML for the hosting location block (returned via AJAX).
	 *
	 * @param array|WP_Error $geo Lookup result.
	 * @return string
	 */
	public static function geo_html( $geo ) {
		ob_start();
		if ( is_wp_error( $geo ) ) {
			?>
			<p class="advdw-item-meta advdw-pad">
				<?php echo wp_kses( self::status_icon( 'info' ), self::allowed_html() ); ?>
				<?php echo esc_html( $geo->get_error_message() ); ?>
				<?php if ( 'disabled' === $geo->get_error_code() ) : ?>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a href="<?php echo esc_url( ADVDW_Settings::url() ); ?>"><?php esc_html_e( 'Enable in settings', 'telltale-dashboard-widgets' ); ?></a>
					<?php endif; ?>
				<?php else : ?>
					<button type="button" class="button-link advdw-geo-refresh"><?php esc_html_e( 'Try again', 'telltale-dashboard-widgets' ); ?></button>
				<?php endif; ?>
			</p>
			<?php
			return ob_get_clean();
		}

		$flag  = self::flag( $geo['country'] );
		$place = implode( ', ', array_filter( array( $geo['city'], $geo['region'], $geo['country'] ) ) );
		$local = $geo['resolved_ip'] && preg_match( '/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|::1)/', $geo['resolved_ip'] );
		?>
		<table class="widefat striped advdw-table">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Location', 'telltale-dashboard-widgets' ); ?></th>
					<td>
						<?php if ( $flag ) : ?>
							<span class="advdw-flag" aria-hidden="true"><?php echo esc_html( $flag ); ?></span>
						<?php endif; ?>
						<?php echo esc_html( $place ? $place : '—' ); ?>
						<?php if ( $geo['loc'] ) : ?>
							<a href="<?php echo esc_url( 'https://www.openstreetmap.org/?mlat=' . rawurlencode( strtok( $geo['loc'], ',' ) ) . '&mlon=' . rawurlencode( (string) strtok( ',' ) ) . '#map=10/' . str_replace( ',', '/', $geo['loc'] ) ); ?>" target="_blank" rel="noopener" class="advdw-item-meta"><?php esc_html_e( 'map', 'telltale-dashboard-widgets' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
				<?php if ( $geo['org'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Network / host', 'telltale-dashboard-widgets' ); ?></th><td><?php echo esc_html( $geo['org'] ); ?> <?php echo $geo['asn'] ? '<span class="advdw-item-meta">' . esc_html( $geo['asn'] ) . '</span>' : ''; ?></td></tr>
				<?php endif; ?>
				<tr><th scope="row"><?php esc_html_e( 'Public IP (outbound)', 'telltale-dashboard-widgets' ); ?></th><td><code><?php echo esc_html( $geo['ip'] ); ?></code></td></tr>
				<?php if ( $geo['resolved_ip'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Domain resolves to', 'telltale-dashboard-widgets' ); ?></th>
						<td>
							<code><?php echo esc_html( $geo['resolved_ip'] ); ?></code>
							<?php if ( $local ) : ?>
								<span class="advdw-item-meta"><?php esc_html_e( '(local / private network)', 'telltale-dashboard-widgets' ); ?></span>
							<?php elseif ( $geo['resolved_ip'] !== $geo['ip'] ) : ?>
								<span class="advdw-item-meta"><?php esc_html_e( '(differs — likely a CDN or proxy)', 'telltale-dashboard-widgets' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endif; ?>
				<?php if ( $geo['hostname'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Reverse DNS', 'telltale-dashboard-widgets' ); ?></th><td><?php echo esc_html( $geo['hostname'] ); ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		<p class="advdw-footnote">
			<?php
			/* translators: %s: human time diff */
			printf( esc_html__( 'Via ipinfo.io, checked %s ago.', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $geo['fetched'] ) ) );
			?>
			<button type="button" class="button-link advdw-geo-refresh"><?php esc_html_e( 'Refresh', 'telltale-dashboard-widgets' ); ?></button>
		</p>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------
	 * Widget: Debugging & Error Log
	 * ------------------------------------------------------------------ */

	public static function render_debug() {
		$debug  = ADVDW_Data::debug();
		$info   = ADVDW_Error_Log::info();
		$levels = ADVDW_Error_Log::levels();
		$is_prod = 'production' === $debug['environment'];

		$flags = array(
			'WP_DEBUG'         => array( $debug['WP_DEBUG'], $is_prod ? 'recommended' : 'info' ),
			'WP_DEBUG_LOG'     => array( $debug['WP_DEBUG_LOG'], 'info' ),
			'WP_DEBUG_DISPLAY' => array( $debug['WP_DEBUG'] && $debug['WP_DEBUG_DISPLAY'], $is_prod ? 'critical' : 'info' ),
			'SCRIPT_DEBUG'     => array( $debug['SCRIPT_DEBUG'], $is_prod ? 'recommended' : 'info' ),
			'SAVEQUERIES'      => array( $debug['SAVEQUERIES'], $is_prod ? 'recommended' : 'info' ),
			'display_errors'   => array( $debug['display_errors'], $is_prod ? 'critical' : 'info' ),
		);
		$sources = ADVDW_Error_Log::sources();
		?>
		<div class="advdw-widget advdw-debug">
			<?php if ( count( $sources ) > 1 ) : ?>
				<div class="advdw-log-switch" role="tablist" aria-label="<?php esc_attr_e( 'Error logs', 'telltale-dashboard-widgets' ); ?>">
					<?php $first = true; ?>
					<?php foreach ( array_keys( $sources ) as $key ) : ?>
						<button type="button" role="tab" class="advdw-log-tab<?php echo $first ? ' is-active' : ''; ?>" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" aria-controls="advdw-log-panel-<?php echo esc_attr( $key ); ?>" data-log="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( ADVDW_Error_Log::source_labels()[ $key ] ); ?></button>
						<?php $first = false; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php
			$first = true;
			foreach ( $sources ? array_keys( $sources ) : array( '' ) as $key ) {
				ADVDW_Error_Log::select( $key );
				echo '<div class="advdw-log-panel" id="advdw-log-panel-' . esc_attr( $key ) . '" role="' . ( count( $sources ) > 1 ? 'tabpanel' : 'region' ) . '"' . ( $first ? '' : ' hidden' ) . '>';
				self::render_log_panel( $debug, $levels, $first );
				echo '</div>';
				$first = false;
			}
			ADVDW_Error_Log::select( '' );
			$info = ADVDW_Error_Log::info();
			?>

			<?php
			$on_flags = array_keys( array_filter( wp_list_pluck( $flags, 0 ) ) );
			$worst    = 'good';
			foreach ( $flags as $flag ) {
				if ( $flag[0] && 'critical' === $flag[1] ) {
					$worst = 'critical';
				} elseif ( $flag[0] && 'recommended' === $flag[1] && 'critical' !== $worst ) {
					$worst = 'recommended';
				}
			}
			?>
			<details class="advdw-accordion" data-advdw-key="debug-flags">
				<summary>
					<?php echo wp_kses( self::status_icon( $debug['WP_DEBUG'] ? ( 'good' === $worst ? 'info' : $worst ) : 'good' ), self::allowed_html() ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Debug settings', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta">
						<?php
						echo $debug['WP_DEBUG']
							/* translators: %s: environment */
							? esc_html( sprintf( __( 'Debug mode ON · %s', 'telltale-dashboard-widgets' ), $debug['environment'] ) )
							: esc_html__( 'Debug mode off', 'telltale-dashboard-widgets' );
						if ( $on_flags ) {
							/* translators: %d: count */
							echo ' · ' . esc_html( sprintf( _n( '%d setting on', '%d settings on', count( $on_flags ), 'telltale-dashboard-widgets' ), count( $on_flags ) ) );
						}
						?>
					</span>
				</summary>
				<div class="advdw-accordion-body advdw-pad">
					<?php if ( $debug['WP_DEBUG'] && $is_prod ) : ?>
						<div class="inline notice notice-warning">
							<p><?php esc_html_e( 'This site is marked as production — consider turning debugging off in wp-config.php.', 'telltale-dashboard-widgets' ); ?></p>
						</div>
					<?php endif; ?>
					<ul class="advdw-flags">
						<?php foreach ( $flags as $name => $flag ) : ?>
							<?php
							list( $value, $warn ) = $flag;
							$on = (bool) $value;
							?>
							<li class="<?php echo $on ? 'is-on advdw-flag-' . esc_attr( $warn ) : 'is-off'; ?>">
								<code><?php echo esc_html( $name ); ?></code>
								<span class="advdw-badge <?php echo $on ? ( 'info' === $warn ? 'advdw-badge-info' : ( 'critical' === $warn ? 'advdw-badge-critical' : 'advdw-badge-warning' ) ) : ''; ?>">
									<?php echo $on ? esc_html__( 'On', 'telltale-dashboard-widgets' ) : esc_html__( 'Off', 'telltale-dashboard-widgets' ); ?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( is_string( $debug['WP_DEBUG_LOG'] ) ) : ?>
						<p class="advdw-footnote"><?php esc_html_e( 'WP_DEBUG_LOG path:', 'telltale-dashboard-widgets' ); ?> <code><?php echo esc_html( $debug['WP_DEBUG_LOG'] ); ?></code></p>
					<?php endif; ?>
				</div>
			</details>

		</div>
		<?php
	}

	/**
	 * Counts and recent entries for one log.
	 *
	 * @param array $debug  ADVDW_Data::debug().
	 * @param array $levels Level labels.
	 * @param bool  $first  Whether this is the first log (only it checks for public access).
	 */
	private static function render_log_panel( $debug, $levels, $first ) {
		$info    = ADVDW_Error_Log::info();
		$summary = $info ? ADVDW_Error_Log::summary() : null;
		?>
			<?php if ( $summary ) : ?>
			<div class="advdw-stats advdw-stats-compact">
				<?php
				self::stat( __( 'Last 24h', 'telltale-dashboard-widgets' ), number_format_i18n( $summary['day'] ), '', $summary['day'] ? 'recommended' : 'good', '', ADVDW_Error_Log::page_url() );
				$shown = array( 'fatal', 'warning', 'notice', 'deprecated' );
				foreach ( $summary['counts'] as $level => $count ) {
					if ( ! in_array( $level, $shown, true ) && ! $count ) {
						continue;
					}
					$status = $count ? ( 'fatal' === $level || 'database' === $level ? 'critical' : ( 'warning' === $level ? 'recommended' : '' ) ) : 'good';
					self::stat( $levels[ $level ], number_format_i18n( $count ), '', $status, '', ADVDW_Error_Log::page_url( array( 'level' => $level ) ) );
				}
				?>
			</div>
		<?php endif; ?>

		<details class="advdw-accordion" data-advdw-key="error-log">
			<summary>
				<?php ADVDW_Icons::render( 'dashicons-media-text' ); ?>
				<span class="advdw-accordion-title"><?php esc_html_e( 'Error log', 'telltale-dashboard-widgets' ); ?></span>
				<?php if ( $summary && $summary['recent'] ) : ?>
					<span class="advdw-pill advdw-pill-alert"><?php echo esc_html( number_format_i18n( count( $summary['recent'] ) ) ); ?></span>
				<?php endif; ?>
				<span class="advdw-accordion-meta">
					<?php
					if ( ! $info ) {
						esc_html_e( 'No log file found', 'telltale-dashboard-widgets' );
					} else {
						echo esc_html( size_format( $info['size'], 1 ) ) . ' · ';
						/* translators: %s: human time diff */
						printf( esc_html__( 'updated %s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $info['modified'] ) ) );
					}
					?>
				</span>
			</summary>
			<div class="advdw-accordion-body">
				<?php if ( ! $info ) : ?>
					<p class="advdw-pad advdw-item-meta">
						<?php esc_html_e( 'No error log found.', 'telltale-dashboard-widgets' ); ?>
						<?php if ( ! $debug['WP_DEBUG_LOG'] ) : ?>
							<?php esc_html_e( 'To enable one, set WP_DEBUG and WP_DEBUG_LOG to true in wp-config.php.', 'telltale-dashboard-widgets' ); ?>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<div class="advdw-pad advdw-log-head">
						<p class="advdw-log-file">
							<code title="<?php echo esc_attr( $info['path'] ); ?>"><?php echo esc_html( self::short_path( $info['path'] ) ); ?></code>
							<span class="advdw-item-meta">
								<?php echo esc_html( size_format( $info['size'], 1 ) ); ?> ·
								<?php
								/* translators: %s: human time diff */
								printf( esc_html__( 'updated %s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $info['modified'] ) ) );
								?>
							</span>
						</p>
						<?php if ( $info['url'] && $first ) : ?>
							<div id="advdw-log-exposure" aria-live="polite"></div>
						<?php endif; ?>
						<p class="advdw-toolbar">
							<a class="button button-small" href="<?php echo esc_url( ADVDW_Error_Log::page_url() ); ?>"><?php esc_html_e( 'View full log', 'telltale-dashboard-widgets' ); ?></a>
							<a class="button button-small" href="<?php echo esc_url( ADVDW_Error_Log::download_url() ); ?>"><?php esc_html_e( 'Download', 'telltale-dashboard-widgets' ); ?></a>
							<?php if ( $summary['total'] ) : ?>
								<a class="button button-small" href="<?php echo esc_url( ADVDW_Error_Log::clear_url() ); ?>" title="<?php esc_attr_e( 'Hide everything logged so far. The log file itself is not changed.', 'telltale-dashboard-widgets' ); ?>"><?php esc_html_e( 'Clear', 'telltale-dashboard-widgets' ); ?></a>
							<?php endif; ?>
						</p>
						<?php ADVDW_Error_Log::render_cleared_note(); ?>
					</div>

					<?php if ( $summary['recent'] ) : ?>
						<h4 class="advdw-subhead">
							<?php
							/* translators: %s: count */
							printf( esc_html( _n( 'Recent errors, from the last %s log entry', 'Recent errors, from the last %s log entries', $summary['total'], 'telltale-dashboard-widgets' ) ), esc_html( number_format_i18n( $summary['total'] ) ) );
							?>
						</h4>
						<ul class="advdw-log-entries">
							<?php foreach ( $summary['recent'] as $entry ) : ?>
								<li class="advdw-log-entry advdw-log-<?php echo esc_attr( $entry['level'] ); ?>">
									<details>
										<summary>
											<span class="advdw-level advdw-level-<?php echo esc_attr( $entry['level'] ); ?>"><?php echo esc_html( $levels[ $entry['level'] ] ); ?></span>
											<?php if ( $entry['count'] > 1 ) : ?>
												<span class="advdw-badge" title="<?php esc_attr_e( 'Times this appears in the recent log', 'telltale-dashboard-widgets' ); ?>">×<?php echo esc_html( number_format_i18n( $entry['count'] ) ); ?></span>
											<?php endif; ?>
											<?php if ( $entry['time'] ) : ?>
												<span class="advdw-item-meta" title="<?php echo esc_attr( $entry['raw'] ); ?>">
													<?php
													/* translators: %s: human time diff */
													printf( esc_html__( '%s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $entry['time'] ) ) );
													?>
												</span>
											<?php endif; ?>
											<span class="advdw-log-message"><?php echo esc_html( self::shorten_message( $entry['message'] ) ); ?></span>
										</summary>
										<pre><?php echo esc_html( $entry['message'] . ( $entry['detail'] ? "\n" . $entry['detail'] : '' ) ); ?></pre>
									</details>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="advdw-pad advdw-item-meta"><?php echo wp_kses( self::status_icon( 'good' ), self::allowed_html() ); ?><?php ADVDW_Error_Log::cleared() ? esc_html_e( 'Nothing new since the log was cleared.', 'telltale-dashboard-widgets' ) : esc_html_e( 'The log is empty.', 'telltale-dashboard-widgets' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	private static function short_path( $path ) {
		$path = wp_normalize_path( $path );
		$root = wp_normalize_path( untrailingslashit( ABSPATH ) );
		return 0 === strpos( $path, $root ) ? '…' . substr( $path, strlen( $root ) ) : $path;
	}

	private static function shorten_message( $message ) {
		$message = preg_replace( '/^PHP (Fatal error|Parse error|Warning|Notice|Deprecated|Recoverable fatal error|User \w+):\s*/i', '', $message );
		$message = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $message ) );
		return mb_strlen( $message ) > 180 ? mb_substr( $message, 0, 180 ) . '…' : $message;
	}

	/* ------------------------------------------------------------------
	 * Widget: Health checks
	 * ------------------------------------------------------------------ */

	/**
	 * One row in the Health Checks list.
	 *
	 * @param array $check label, status, value, optional link, test and description.
	 */
	public static function render_check( $check ) {
		if ( ! empty( $check['description'] ) ) {
			self::render_check_detail( $check );
			return;
		}
		?>
		<li>
			<?php echo wp_kses( self::status_icon( $check['status'] ), self::allowed_html() ); ?>
			<span class="advdw-check-label">
				<?php if ( ! empty( $check['link'] ) ) : ?>
					<a href="<?php echo esc_url( $check['link'] ); ?>"><?php echo esc_html( $check['label'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $check['label'] ); ?>
				<?php endif; ?>
			</span>
			<span class="advdw-check-value"><?php echo esc_html( $check['value'] ); ?></span>
		</li>
		<?php
	}

	/**
	 * An issue that expands to show Site Health's explanation.
	 *
	 * @param array $check See render_check().
	 */
	private static function render_check_detail( $check ) {
		?>
		<li class="advdw-check-has-detail">
			<details class="advdw-check-detail">
				<summary>
					<?php echo wp_kses( self::status_icon( $check['status'] ), self::allowed_html() ); ?>
					<span class="advdw-check-label"><?php echo esc_html( $check['label'] ); ?></span>
					<span class="advdw-check-value"><?php echo esc_html( $check['value'] ); ?></span>
				</summary>
				<div class="advdw-check-body">
					<?php foreach ( $check['description'] as $paragraph ) : ?>
						<p><?php echo esc_html( $paragraph ); ?></p>
					<?php endforeach; ?>
					<?php if ( 'theme_version' === $check['test'] && 'good' !== $check['status'] ) : ?>
						<p><?php esc_html_e( 'Tip: "Delete all inactive themes" in the De-bloat widget always keeps one default WordPress theme, so you can safely remove the rest.', 'telltale-dashboard-widgets' ); ?></p>
					<?php endif; ?>
					<p><a href="<?php echo esc_url( $check['link'] ); ?>"><?php esc_html_e( 'Open in Site Health', 'telltale-dashboard-widgets' ); ?> &rarr;</a></p>
				</div>
			</details>
		</li>
		<?php
	}

	public static function render_health() {
		$health = ADVDW_Data::health();
		$sh     = $health['site_health'];
		$stale  = ! $sh || ! empty( $sh['stale'] ) || $sh['fetched'] < time() - ADVDW_Data::SITE_HEALTH_STALE;
		$can    = current_user_can( 'view_site_health_checks' );
		?>
		<div class="advdw-widget advdw-health">
			<div id="advdw-health-body" data-run="<?php echo $stale && $can ? '1' : '0'; ?>" aria-live="polite">
				<?php self::render_health_body( $sh ); ?>
			</div>
			<?php self::render_extra_checks( $health['checks'] ); ?>
			<?php ADVDW_PageSpeed::render_section(); ?>
		</div>
		<?php
	}

	/**
	 * WordPress Site Health results: the same tests, counts and statuses as
	 * Tools → Site Health. Also returned over AJAX after a re-run.
	 *
	 * @param array|null $sh Cached results from ADVDW_Data::site_health().
	 */
	public static function render_health_body( $sh ) {
		$site_health_url = admin_url( 'site-health.php' );

		if ( ! $sh ) {
			?>
			<p class="advdw-footnote advdw-health-status">
				<?php if ( current_user_can( 'view_site_health_checks' ) ) : ?>
					<span class="spinner is-active"></span>
					<?php esc_html_e( 'Running the WordPress Site Health tests…', 'telltale-dashboard-widgets' ); ?>
				<?php else : ?>
					<a href="<?php echo esc_url( $site_health_url ); ?>"><?php esc_html_e( 'Open Site Health', 'telltale-dashboard-widgets' ); ?></a>
				<?php endif; ?>
			</p>
			<?php
			return;
		}

		$checks = array();
		foreach ( $sh['results'] as $result ) {
			$checks[] = array(
				'label'       => $result['label'],
				'status'      => $result['status'],
				'value'       => $result['badge'],
				'link'        => $site_health_url,
				'test'        => $result['test'],
				'description' => isset( $result['description'] ) ? (array) $result['description'] : array(),
			);
		}
		$issues = array_merge( wp_list_filter( $checks, array( 'status' => 'critical' ) ), wp_list_filter( $checks, array( 'status' => 'recommended' ) ) );
		$passed = wp_list_filter( $checks, array( 'status' => 'good' ) );
		$counts = $sh['counts'];
		?>
		<div class="advdw-stats advdw-stats-compact">
			<?php
			self::stat( __( 'Critical', 'telltale-dashboard-widgets' ), $counts['critical'], '', $counts['critical'] ? 'critical' : 'good' );
			self::stat( __( 'Recommended', 'telltale-dashboard-widgets' ), $counts['recommended'], '', $counts['recommended'] ? 'recommended' : 'good' );
			self::stat( __( 'Passed', 'telltale-dashboard-widgets' ), $counts['good'], '', 'good' );
			?>
		</div>
		<p class="advdw-footnote advdw-health-status">
			<?php
			printf(
				/* translators: 1: link to Site Health, 2: human time diff */
				esc_html__( 'These are WordPress\'s own %1$s tests, last run %2$s ago.', 'telltale-dashboard-widgets' ),
				'<a href="' . esc_url( $site_health_url ) . '">' . esc_html__( 'Site Health', 'telltale-dashboard-widgets' ) . '</a>',
				esc_html( human_time_diff( $sh['fetched'] ) )
			);
			?>
			<?php if ( current_user_can( 'view_site_health_checks' ) ) : ?>
				<button type="button" class="button-link advdw-health-refresh"><?php esc_html_e( 'Re-check', 'telltale-dashboard-widgets' ); ?></button>
			<?php endif; ?>
		</p>

		<?php if ( $issues ) : ?>
			<ul class="advdw-checks">
				<?php array_map( array( __CLASS__, 'render_check' ), $issues ); ?>
			</ul>
		<?php else : ?>
			<p class="advdw-item-meta"><?php echo wp_kses( self::status_icon( 'good' ), self::allowed_html() ); ?><?php esc_html_e( 'No issues found.', 'telltale-dashboard-widgets' ); ?></p>
		<?php endif; ?>

		<?php if ( $passed ) : ?>
			<details class="advdw-accordion advdw-checks-passed" data-advdw-key="health-passed">
				<summary>
					<?php echo wp_kses( self::status_icon( 'good' ), self::allowed_html() ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Passed tests', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-count"><?php echo esc_html( number_format_i18n( count( $passed ) ) ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<ul class="advdw-checks">
						<?php array_map( array( __CLASS__, 'render_check' ), $passed ); ?>
					</ul>
				</div>
			</details>
		<?php endif; ?>
		<?php
	}

	/**
	 * This plugin's own checks, for things Site Health doesn't test. Kept
	 * apart (and out of the counts) so the counts match Site Health.
	 *
	 * @param array $checks Checks from ADVDW_Data::health().
	 */
	private static function render_extra_checks( $checks ) {
		if ( ! $checks ) {
			return;
		}
		$rank = array(
			'critical'    => 0,
			'recommended' => 1,
			'info'        => 2,
			'good'        => 3,
		);
		usort(
			$checks,
			function ( $a, $b ) use ( $rank ) {
				return $rank[ $a['status'] ] - $rank[ $b['status'] ];
			}
		);
		$worst  = $checks[0]['status'];
		$issues = count(
			array_filter(
				$checks,
				function ( $check ) {
					return in_array( $check['status'], array( 'critical', 'recommended' ), true );
				}
			)
		);
		?>
		<details class="advdw-accordion advdw-checks-extra" data-advdw-key="health-extra">
			<summary>
				<?php echo wp_kses( self::status_icon( 'info' === $worst ? 'good' : $worst ), self::allowed_html() ); ?>
				<span class="advdw-accordion-title"><?php esc_html_e( 'More checks', 'telltale-dashboard-widgets' ); ?></span>
				<span class="advdw-accordion-meta">
					<?php
					echo esc_html(
						$issues
							/* translators: %s: count */
							? sprintf( _n( '%s to review', '%s to review', $issues, 'telltale-dashboard-widgets' ), number_format_i18n( $issues ) )
							: __( 'All good', 'telltale-dashboard-widgets' )
					);
					?>
				</span>
			</summary>
			<div class="advdw-accordion-body">
				<ul class="advdw-checks">
					<?php array_map( array( __CLASS__, 'render_check' ), $checks ); ?>
				</ul>
				<p class="advdw-footnote advdw-pad"><?php esc_html_e( 'Extra checks from this plugin. They aren\'t part of Site Health, so they aren\'t included in the counts above.', 'telltale-dashboard-widgets' ); ?></p>
			</div>
		</details>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Widget: Notices
	 *
	 * Admin notices and banners are moved in here by admin.js, after
	 * WordPress and other plugins have added them to the page.
	 * ------------------------------------------------------------------ */

	public static function render_notices() {
		?>
		<div class="advdw-widget advdw-notices" id="advdw-notices">
			<div class="advdw-allclear" data-notices-empty>
				<?php ADVDW_Icons::render( 'dashicons-yes-alt' ); ?>
				<div>
					<strong><?php esc_html_e( 'All clear', 'telltale-dashboard-widgets' ); ?></strong>
					<span><?php esc_html_e( 'No notices from WordPress or your plugins.', 'telltale-dashboard-widgets' ); ?></span>
				</div>
			</div>
			<p class="advdw-toolbar" data-notices-toolbar hidden>
				<button type="button" class="button advdw-notices-dismiss-all"><?php esc_html_e( 'Dismiss all', 'telltale-dashboard-widgets' ); ?></button>
			</p>
			<ul class="advdw-notices-list" data-notices-list></ul>
			<details class="advdw-accordion" data-advdw-key="notices-hidden" data-notices-hidden hidden>
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-bell' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Hidden notices', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-count" data-notices-hidden-count>0</span>
				</summary>
				<div class="advdw-accordion-body">
					<ul class="advdw-notices-list" data-notices-hidden-list></ul>
					<p class="advdw-footnote advdw-pad">
						<?php esc_html_e( 'Hidden notices stay hidden on every admin screen until their wording changes.', 'telltale-dashboard-widgets' ); ?>
						<button type="button" class="button-link advdw-notices-restore-all"><?php esc_html_e( 'Show all again', 'telltale-dashboard-widgets' ); ?></button>
					</p>
				</div>
			</details>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Widget: De-bloat
	 * ------------------------------------------------------------------ */

	public static function render_debloat() {
		?>
		<div class="advdw-widget advdw-debloat">
			<div class="advdw-debloat-message" role="status" aria-live="polite"></div>
			<div id="advdw-debloat-body">
				<?php self::render_debloat_body(); ?>
			</div>
		</div>
		<?php
	}

	/** Also returned over AJAX after each clean-up action. */
	public static function render_debloat_body() {
		$d        = ADVDW_Cleanup::data();
		$c        = $d['comments'];
		$clear    = ADVDW_Cleanup::is_clear( $d );
		$can_plug = current_user_can( 'delete_plugins' ) && ! $d['multisite'];
		$can_them = current_user_can( 'delete_themes' ) && ! $d['multisite'];
		$can_mod  = current_user_can( 'moderate_comments' );
		?>
		<?php if ( $clear ) : ?>
			<div class="advdw-allclear">
				<?php ADVDW_Icons::render( 'dashicons-yes-alt' ); ?>
				<div>
					<strong><?php esc_html_e( 'All clear', 'telltale-dashboard-widgets' ); ?></strong>
					<span><?php esc_html_e( 'No unused plugins or themes, no spam or trashed comments, and nothing to clean in the database.', 'telltale-dashboard-widgets' ); ?></span>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $d['likely_unused'] ) : ?>
			<h3 class="advdw-section-title"><?php ADVDW_Icons::render( 'dashicons-admin-plugins' ); ?><?php esc_html_e( 'Probably not needed', 'telltale-dashboard-widgets' ); ?></h3>
			<ul class="advdw-items advdw-boxed">
				<?php foreach ( $d['likely_unused'] as $file => $plugin ) : ?>
					<li class="advdw-item">
						<label class="advdw-debloat-pick">
							<input type="checkbox" value="<?php echo esc_attr( $file ); ?>" data-unused-plugin>
							<span>
								<strong><?php echo esc_html( $plugin['name'] ); ?></strong>
								<span class="advdw-item-meta"><?php echo esc_html( $plugin['reason'] ); ?></span>
							</span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( current_user_can( 'activate_plugins' ) ) : ?>
				<p class="advdw-toolbar"><button type="button" class="button advdw-cleanup" data-op="deactivate" data-confirm="confirmDeactivateSelected"><?php esc_html_e( 'Deactivate selected', 'telltale-dashboard-widgets' ); ?></button></p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $d['inactive_plugins'] ) : ?>
			<?php self::render_debloat_group( 'debloat-plugins', 'dashicons-admin-plugins', __( 'Inactive plugins', 'telltale-dashboard-widgets' ), $d['inactive_plugins'] ); ?>
			<?php if ( $can_plug ) : ?>
				<p class="advdw-toolbar"><button type="button" class="button advdw-cleanup advdw-button-danger" data-op="delete_plugins" data-confirm="confirmDeletePlugins"><?php esc_html_e( 'Delete all inactive plugins', 'telltale-dashboard-widgets' ); ?></button></p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $d['inactive_themes'] ) : ?>
			<?php self::render_debloat_group( 'debloat-themes', 'dashicons-admin-appearance', __( 'Inactive themes', 'telltale-dashboard-widgets' ), $d['inactive_themes'] ); ?>
			<p class="advdw-footnote">
				<?php
				/* translators: %s: theme names */
				printf( esc_html__( 'Keeps %s: your active theme, its parent, and a default WordPress theme as a fallback.', 'telltale-dashboard-widgets' ), esc_html( implode( ', ', $d['kept_themes'] ) ) );
				?>
			</p>
			<?php if ( $can_them ) : ?>
				<p class="advdw-toolbar"><button type="button" class="button advdw-cleanup advdw-button-danger" data-op="delete_themes" data-confirm="confirmDeleteThemes"><?php esc_html_e( 'Delete all inactive themes', 'telltale-dashboard-widgets' ); ?></button></p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $d['multisite'] && ( $d['inactive_plugins'] || $d['inactive_themes'] ) ) : ?>
			<p class="advdw-footnote"><?php esc_html_e( 'On a multisite network, plugins and themes may be in use on other sites, so delete them from the Network Admin.', 'telltale-dashboard-widgets' ); ?></p>
		<?php endif; ?>

		<?php
		$db = ADVDW_Site::db_counts();
		if ( ADVDW_Site::db_has_work( $db ) && current_user_can( 'manage_options' ) ) :
			$rows = array(
				'revisions'   => array(
					/* translators: %d: revisions kept per post */
					sprintf( __( 'Old revisions (keeps the newest %d per post)', 'telltale-dashboard-widgets' ), $db['keep'] ),
					$db['extra_revisions'],
				),
				'auto_drafts' => array( __( 'Unused auto-drafts (older than a week)', 'telltale-dashboard-widgets' ), $db['auto_drafts'] ),
				'trashed'     => array( __( 'Posts and pages in the trash', 'telltale-dashboard-widgets' ), $db['trashed'] ),
				'transients'  => array( __( 'Expired temporary data (transients)', 'telltale-dashboard-widgets' ), $db['transients'] ),
			);
			?>
			<h3 class="advdw-section-title"><?php ADVDW_Icons::render( 'dashicons-database' ); ?><?php esc_html_e( 'Database', 'telltale-dashboard-widgets' ); ?></h3>
			<ul class="advdw-items advdw-boxed advdw-db-clean">
				<?php foreach ( $rows as $op => $row ) : ?>
					<?php
					if ( ! $row[1] ) {
						continue;
					}
					?>
					<li class="advdw-item">
						<span class="advdw-item-name"><?php echo esc_html( $row[0] ); ?></span>
						<span class="advdw-count"><?php echo esc_html( number_format_i18n( $row[1] ) . ( 'revisions' === $op && $row[1] >= 5000 ? '+' : '' ) ); ?></span>
						<button type="button" class="button button-small advdw-db-clean-run" data-op="<?php echo esc_attr( $op ); ?>" data-confirm="<?php echo esc_attr( 'trashed' === $op ? __( 'Permanently delete everything in the trash? This cannot be undone.', 'telltale-dashboard-widgets' ) : __( 'Remove these permanently? Make sure you have a recent backup.', 'telltale-dashboard-widgets' ) ); ?>"><?php esc_html_e( 'Clean', 'telltale-dashboard-widgets' ); ?></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( count( array_filter( wp_list_pluck( $rows, 1 ) ) ) > 1 ) : ?>
				<p class="advdw-toolbar"><button type="button" class="button advdw-db-clean-all advdw-button-danger" data-confirm="<?php echo esc_attr( $db['trashed'] ? __( 'Remove everything listed above permanently, including the posts and pages in the trash? This cannot be undone, so make sure you have a recent backup.', 'telltale-dashboard-widgets' ) : __( 'Remove everything listed above permanently? Make sure you have a recent backup.', 'telltale-dashboard-widgets' ) ); ?>"><?php esc_html_e( 'Remove all', 'telltale-dashboard-widgets' ); ?></button></p>
			<?php endif; ?>
		<?php endif; ?>

		<h3 class="advdw-section-title"><?php ADVDW_Icons::render( 'dashicons-admin-comments' ); ?><?php esc_html_e( 'Comments', 'telltale-dashboard-widgets' ); ?></h3>
		<div class="advdw-stats advdw-stats-compact">
			<?php
			self::stat( __( 'Approved', 'telltale-dashboard-widgets' ), number_format_i18n( $c['approved'] ) );
			self::stat( __( 'Pending', 'telltale-dashboard-widgets' ), number_format_i18n( $c['pending'] ), '', $c['pending'] ? 'recommended' : '' );
			self::stat( __( 'Spam', 'telltale-dashboard-widgets' ), number_format_i18n( $c['spam'] ), '', $c['spam'] ? 'critical' : 'good' );
			self::stat( __( 'Trash', 'telltale-dashboard-widgets' ), number_format_i18n( $c['trash'] ), '', $c['trash'] ? 'recommended' : 'good' );
			?>
		</div>
		<?php if ( $can_mod ) : ?>
			<p class="advdw-toolbar advdw-debloat-actions">
				<?php if ( $c['spam'] ) : ?>
					<button type="button" class="button advdw-cleanup" data-op="delete_spam" data-confirm="confirmDeleteSpam"><?php esc_html_e( 'Delete spam', 'telltale-dashboard-widgets' ); ?></button>
				<?php endif; ?>
				<?php if ( $c['trash'] ) : ?>
					<button type="button" class="button advdw-cleanup" data-op="delete_trash" data-confirm="confirmDeleteTrash"><?php esc_html_e( 'Empty trash', 'telltale-dashboard-widgets' ); ?></button>
				<?php endif; ?>
				<?php if ( $c['approved'] + $c['pending'] + $c['spam'] + $c['trash'] ) : ?>
					<button type="button" class="button advdw-cleanup advdw-button-danger" data-op="delete_all" data-confirm="confirmDeleteAll"><?php esc_html_e( 'Delete all comments', 'telltale-dashboard-widgets' ); ?></button>
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<div class="advdw-fact <?php echo $d['comments_off'] ? '' : 'advdw-comments-switch'; ?>">
				<?php ADVDW_Icons::render( $d['comments_off'] ? 'dashicons-lock' : 'dashicons-admin-comments' ); ?>
				<div>
					<strong><?php echo $d['comments_off'] ? esc_html__( 'Comments are off site-wide', 'telltale-dashboard-widgets' ) : esc_html__( 'Not using comments?', 'telltale-dashboard-widgets' ); ?></strong>
					<span class="advdw-item-meta">
						<?php
						echo $d['comments_off']
							? esc_html__( 'Comment forms are closed and Comments is hidden from the admin. Existing comments are kept.', 'telltale-dashboard-widgets' )
							: esc_html__( 'Close comments everywhere and hide them from the admin. Nothing is deleted.', 'telltale-dashboard-widgets' );
						?>
					</span>
				</div>
				<?php if ( $d['comments_off'] ) : ?>
					<button type="button" class="button advdw-cleanup" data-op="comments_on"><?php esc_html_e( 'Turn back on', 'telltale-dashboard-widgets' ); ?></button>
				<?php else : ?>
					<button type="button" class="button button-primary advdw-cleanup" data-op="comments_off" data-confirm="confirmCommentsOff"><?php esc_html_e( 'Disable comments', 'telltale-dashboard-widgets' ); ?></button>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * A collapsed list of names with a count, for the De-bloat widget.
	 *
	 * @param string   $key   Accordion key (remembers open/closed).
	 * @param string   $icon  Dashicon class.
	 * @param string   $title Title.
	 * @param string[] $names Names to list.
	 */
	private static function render_debloat_group( $key, $icon, $title, $names ) {
		?>
		<details class="advdw-accordion" data-advdw-key="<?php echo esc_attr( $key ); ?>">
			<summary>
				<?php ADVDW_Icons::render( $icon ); ?>
				<span class="advdw-accordion-title"><?php echo esc_html( $title ); ?></span>
				<span class="advdw-count"><?php echo esc_html( number_format_i18n( count( $names ) ) ); ?></span>
			</summary>
			<div class="advdw-accordion-body">
				<ul class="advdw-items">
					<?php foreach ( $names as $name ) : ?>
						<li class="advdw-item"><span class="advdw-item-name"><?php echo esc_html( $name ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</details>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Widget: Content
	 * ------------------------------------------------------------------ */

	public static function render_content() {
		$data   = ADVDW_Data::content();
		$filled = array_filter(
			$data['types'],
			function ( $t ) {
				return $t['total'] > 0;
			}
		);
		$empty  = array_diff_key( $data['types'], $filled );

		// Every content type with something in it goes in the Posts tab: built-in
		// types (Posts, Pages, Patterns…) first, then custom post types.
		$post_types = wp_list_filter( $filled, array( 'builtin' => true ) ) + wp_list_filter( $filled, array( 'builtin' => false ) );
		$comments   = $data['comments'] && ( $data['comments']['total'] || $data['comments']['spam'] ) && ! ADVDW_Settings::enabled( 'disable_comments' ) ? $data['comments'] : null;

		$tabs = array(
			'pages' => array(
				'label' => __( 'Posts', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-admin-page',
				'count' => array_sum( wp_list_pluck( $post_types, 'total' ) ),
				'title' => __( 'Posts, pages and custom post types', 'telltale-dashboard-widgets' ),
			),
		);
		if ( $data['media'] ) {
			$tabs['media'] = array(
				'label' => __( 'Media', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-admin-media',
				'count' => $data['media']['total'],
			);
		}
		if ( $data['users'] ) {
			$tabs['users'] = array(
				'label' => __( 'Users', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-admin-users',
				'count' => $data['users']['total'],
			);
		}
		if ( $empty ) {
			$tabs['empty'] = array(
				'label' => __( 'Empty', 'telltale-dashboard-widgets' ),
				'icon'  => 'dashicons-portfolio',
				'count' => count( $empty ),
				'title' => __( 'Content types with nothing in them yet', 'telltale-dashboard-widgets' ),
			);
		}
		$first = key( $tabs );
		?>
		<div class="advdw-widget advdw-content">
			<div class="advdw-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Content', 'telltale-dashboard-widgets' ); ?>">
				<?php foreach ( $tabs as $key => $tab ) : ?>
					<button type="button" role="tab" class="advdw-tab" id="advdw-tab-<?php echo esc_attr( $key ); ?>" data-tab="<?php echo esc_attr( $key ); ?>" aria-controls="advdw-panel-<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo $key === $first ? 'true' : 'false'; ?>" tabindex="<?php echo $key === $first ? '0' : '-1'; ?>" <?php echo isset( $tab['title'] ) ? 'title="' . esc_attr( $tab['title'] ) . '"' : ''; ?>>
						<?php ADVDW_Icons::render( $tab['icon'] ); ?>
						<span class="advdw-tab-label"><?php echo esc_html( $tab['label'] ); ?></span>
						<span class="advdw-tab-count"><?php echo esc_html( number_format_i18n( $tab['count'] ) ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>

			<?php // Posts, pages and custom post types. ?>
			<div class="advdw-tab-panel" role="tabpanel" id="advdw-panel-pages" aria-labelledby="advdw-tab-pages" <?php echo 'pages' === $first ? '' : 'hidden'; ?>>
				<?php if ( $post_types || $comments ) : ?>
					<ul class="advdw-items">
						<?php
						foreach ( $post_types as $t ) {
							self::render_content_row( $t );
						}
						?>
						<?php if ( $comments ) : ?>
							<li class="advdw-item <?php echo $comments['pending'] ? 'has-warning' : ''; ?>">
								<?php ADVDW_Icons::render( 'dashicons-admin-comments', 'advdw-row-icon' ); ?>
								<div class="advdw-item-main">
									<a class="advdw-item-name" href="<?php echo esc_url( admin_url( 'edit-comments.php' ) ); ?>"><?php esc_html_e( 'Comments', 'telltale-dashboard-widgets' ); ?></a>
									<span class="advdw-content-total"><?php echo esc_html( number_format_i18n( $comments['approved'] ) ); ?></span>
									<?php if ( $comments['pending'] ) : ?>
										<a class="advdw-badge advdw-badge-warning" href="<?php echo esc_url( admin_url( 'edit-comments.php?comment_status=moderated' ) ); ?>"><?php echo esc_html( number_format_i18n( $comments['pending'] ) . ' ' . __( 'awaiting moderation', 'telltale-dashboard-widgets' ) ); ?></a>
									<?php endif; ?>
									<?php if ( $comments['spam'] ) : ?>
										<a class="advdw-badge" href="<?php echo esc_url( admin_url( 'edit-comments.php?comment_status=spam' ) ); ?>"><?php echo esc_html( number_format_i18n( $comments['spam'] ) . ' ' . __( 'spam', 'telltale-dashboard-widgets' ) ); ?></a>
									<?php endif; ?>
									<?php if ( $comments['latest'] ) : ?>
										<span class="advdw-content-latest advdw-item-meta">
											<?php ADVDW_Icons::render( 'dashicons-format-chat' ); ?>
											<?php
											/* translators: %s: human-readable time difference, e.g. "3 days" */
											echo esc_html( self::ago( $comments['latest']['time'], __( 'Latest comment %s ago', 'telltale-dashboard-widgets' ) ) );
											?>:
											<a href="<?php echo esc_url( $comments['latest']['url'] ); ?>"><?php echo esc_html( $comments['latest']['title'] ); ?></a>
										</span>
									<?php endif; ?>
								</div>
							</li>
						<?php endif; ?>
					</ul>
				<?php else : ?>
					<p class="advdw-pad advdw-item-meta"><?php esc_html_e( 'No posts yet.', 'telltale-dashboard-widgets' ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( $data['media'] ) : ?>
				<?php $m = $data['media']; ?>
				<div class="advdw-tab-panel" role="tabpanel" id="advdw-panel-media" aria-labelledby="advdw-tab-media" hidden>
					<div class="advdw-stats advdw-stats-compact">
						<?php
						$groups = array(
							'image'    => array( __( 'Images', 'telltale-dashboard-widgets' ), 'dashicons-format-image', 'image' ),
							'document' => array( __( 'Documents', 'telltale-dashboard-widgets' ), 'dashicons-media-document', 'application' ),
							'video'    => array( __( 'Video', 'telltale-dashboard-widgets' ), 'dashicons-format-video', 'video' ),
							'audio'    => array( __( 'Audio', 'telltale-dashboard-widgets' ), 'dashicons-format-audio', 'audio' ),
						);
						foreach ( $groups as $key => $group ) {
							if ( $m['groups'][ $key ] || 'image' === $key ) {
								self::stat( $group[0], number_format_i18n( $m['groups'][ $key ] ), '', '', '', admin_url( 'upload.php?mode=list&attachment-filter=post_mime_type:' . $group[2] ), $group[1] );
							}
						}
						self::stat( __( 'Unattached', 'telltale-dashboard-widgets' ), number_format_i18n( $m['unattached'] ), '', '', '', admin_url( 'upload.php?mode=list&attachment-filter=detached' ), 'dashicons-editor-unlink' );
						?>
						<div class="advdw-stat advdw-stat-text" id="advdw-media-size-tile">
							<span class="advdw-stat-label"><?php ADVDW_Icons::render( 'dashicons-database' ); ?> <?php esc_html_e( 'Size on disk', 'telltale-dashboard-widgets' ); ?></span>
							<span class="advdw-stat-value" id="advdw-media-size"><span class="spinner is-active"></span></span>
							<span class="advdw-stat-sub" id="advdw-media-files"></span>
						</div>
					</div>
					<div class="advdw-tab-footer">
						<?php if ( $m['latest'] ) : ?>
							<span class="advdw-content-latest advdw-item-meta">
								<?php ADVDW_Icons::render( 'dashicons-upload' ); ?>
								<?php
								/* translators: %s: human-readable time difference, e.g. "3 days" */
								echo esc_html( self::ago( $m['latest']['time'], __( 'Last upload %s ago', 'telltale-dashboard-widgets' ) ) );
								?>:
								<a href="<?php echo esc_url( $m['latest']['url'] ); ?>"><?php echo esc_html( wp_html_excerpt( $m['latest']['title'], 50, '…' ) ); ?></a>
							</span>
						<?php endif; ?>
						<span>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>"><?php esc_html_e( 'Media library', 'telltale-dashboard-widgets' ); ?></a>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'media-new.php' ) ); ?>"><?php esc_html_e( 'Upload', 'telltale-dashboard-widgets' ); ?></a>
						</span>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $data['users'] ) : ?>
				<?php $u = $data['users']; ?>
				<div class="advdw-tab-panel" role="tabpanel" id="advdw-panel-users" aria-labelledby="advdw-tab-users" hidden>
					<div class="advdw-stats advdw-stats-compact">
						<?php
						foreach ( $u['roles'] as $slug => $role ) {
							self::stat( $role['name'], number_format_i18n( $role['count'] ), '', '', '', admin_url( 'users.php?role=' . rawurlencode( $slug ) ), 'dashicons-admin-users' );
						}
						?>
					</div>
					<div class="advdw-tab-footer">
						<?php if ( $u['latest'] ) : ?>
							<span class="advdw-content-latest advdw-item-meta">
								<?php ADVDW_Icons::render( 'dashicons-id' ); ?>
								<?php
								/* translators: %s: human-readable time difference, e.g. "3 days" */
								echo esc_html( self::ago( $u['latest']['time'], __( 'Newest user registered %s ago', 'telltale-dashboard-widgets' ) ) );
								?>:
								<a href="<?php echo esc_url( $u['latest']['url'] ); ?>"><?php echo esc_html( $u['latest']['title'] ); ?></a>
							</span>
						<?php endif; ?>
						<span>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'All users', 'telltale-dashboard-widgets' ); ?></a>
							<?php if ( current_user_can( 'create_users' ) ) : ?>
								<a class="button button-small" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add new', 'telltale-dashboard-widgets' ); ?></a>
							<?php endif; ?>
						</span>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $empty ) : ?>
				<div class="advdw-tab-panel" role="tabpanel" id="advdw-panel-empty" aria-labelledby="advdw-tab-empty" hidden>
					<ul class="advdw-items">
						<?php foreach ( $empty as $t ) : ?>
							<li class="advdw-item">
								<?php ADVDW_Icons::render( $t['icon'], 'advdw-row-icon' ); ?>
								<div class="advdw-item-main">
									<a class="advdw-item-name" href="<?php echo esc_url( $t['list_url'] ); ?>"><?php echo esc_html( $t['label'] ); ?></a>
									<code class="advdw-item-meta"><?php echo esc_html( $t['name'] ); ?></code>
								</div>
								<?php if ( $t['new_url'] ) : ?>
									<div class="advdw-item-actions">
										<a class="button button-small" href="<?php echo esc_url( $t['new_url'] ); ?>"><?php esc_html_e( 'Add new', 'telltale-dashboard-widgets' ); ?></a>
									</div>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One post type row in the Content widget.
	 *
	 * @param array $t Post type summary from ADVDW_Data::content().
	 */
	private static function render_content_row( $t ) {
		?>
		<li class="advdw-item">
			<?php ADVDW_Icons::render( $t['icon'], 'advdw-row-icon' ); ?>
			<div class="advdw-item-main">
				<a class="advdw-item-name" href="<?php echo esc_url( $t['list_url'] ); ?>"><?php echo esc_html( $t['label'] ); ?></a>
				<span class="advdw-content-total"><?php echo esc_html( number_format_i18n( $t['total'] ) ); ?></span>
				<?php
				$statuses = array(
					'publish' => array( __( 'published', 'telltale-dashboard-widgets' ), 'advdw-badge-good', 'publish' ),
					'draft'   => array( __( 'drafts', 'telltale-dashboard-widgets' ), '', 'draft' ),
					'pending' => array( __( 'pending', 'telltale-dashboard-widgets' ), 'advdw-badge-warning', 'pending' ),
					'future'  => array( __( 'scheduled', 'telltale-dashboard-widgets' ), 'advdw-badge-info', 'future' ),
					'private' => array( __( 'private', 'telltale-dashboard-widgets' ), '', 'private' ),
					'trash'   => array( __( 'in trash', 'telltale-dashboard-widgets' ), '', 'trash' ),
				);
				foreach ( $statuses as $key => $status ) {
					if ( $t[ $key ] && ( 'publish' !== $key || $t['publish'] !== $t['total'] ) ) {
						printf(
							'<a class="advdw-badge %1$s" href="%2$s">%3$s %4$s</a>',
							esc_attr( $status[1] ),
							esc_url( add_query_arg( 'post_status', $status[2], $t['list_url'] ) ),
							esc_html( number_format_i18n( $t[ $key ] ) ),
							esc_html( $status[0] )
						);
					}
				}
				?>
				<?php if ( $t['latest'] ) : ?>
					<span class="advdw-content-latest advdw-item-meta">
						<?php ADVDW_Icons::render( 'dashicons-edit' ); ?>
						<span title="<?php echo esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $t['latest']['time'] ) ); ?>">
							<?php
							/* translators: %s: human-readable time difference, e.g. \"3 days\" */
							echo esc_html( self::ago( $t['latest']['time'], __( 'Last edited %s ago', 'telltale-dashboard-widgets' ) ) );
							?>:
						</span>
						<?php if ( $t['latest']['url'] ) : ?>
							<a href="<?php echo esc_url( $t['latest']['url'] ); ?>"><?php echo esc_html( wp_html_excerpt( $t['latest']['title'], 50, '…' ) ); ?></a>
						<?php else : ?>
							<?php echo esc_html( wp_html_excerpt( $t['latest']['title'], 50, '…' ) ); ?>
						<?php endif; ?>
						<?php
						if ( $t['latest']['editor'] ) {
							/* translators: %s: user name */
							echo esc_html( sprintf( __( 'by %s', 'telltale-dashboard-widgets' ), $t['latest']['editor'] ) );
						}
						?>
					</span>
				<?php endif; ?>
			</div>
			<?php if ( $t['new_url'] ) : ?>
				<div class="advdw-item-actions">
					<a class="button button-small" href="<?php echo esc_url( $t['new_url'] ); ?>"><?php esc_html_e( 'Add new', 'telltale-dashboard-widgets' ); ?></a>
				</div>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * "edited 3 days ago" style text.
	 *
	 * @param int    $time   Timestamp.
	 * @param string $format Format with one %s placeholder.
	 * @return string
	 */
	public static function ago( $time, $format ) {
		return sprintf( $format, human_time_diff( $time ) );
	}

	/* ------------------------------------------------------------------
	 * Widget: Email Delivery
	 * ------------------------------------------------------------------ */

	/**
	 * The "Email handled by" line, with a status that turns good again once
	 * an email has gone out since the last failure.
	 *
	 * @param array|null $mail From ADVDW_Mail::detect().
	 * @return string
	 */
	public static function mail_handler_html( $mail = null ) {
		$mail    = $mail ? $mail : ADVDW_Mail::detect();
		$primary = $mail['primary'];
		$config  = $mail['config'];

		$transport = array_filter(
			array(
				! empty( $config['mailer'] ) ? $config['mailer'] : '',
				! empty( $config['host'] ) ? $config['host'] . ( ! empty( $config['port'] ) ? ':' . $config['port'] : '' ) : '',
				! empty( $config['encryption'] ) && 'NONE' !== $config['encryption'] ? $config['encryption'] : '',
			)
		);
		$status = ! $primary ? 'recommended' : ( ADVDW_Mail::open_failures() || ! empty( $config['errors'] ) ? 'critical' : 'good' );
		ob_start();
		?>
			<div class="advdw-mail-handler advdw-stat-<?php echo esc_attr( $status ); ?>">
				<?php echo wp_kses( self::status_icon( $status ), self::allowed_html() ); ?>
				<div>
					<span class="advdw-stat-label"><?php esc_html_e( 'Email handled by', 'telltale-dashboard-widgets' ); ?></span>
					<strong class="advdw-mail-handler-name">
						<?php echo esc_html( $primary ? $primary['name'] : __( 'WordPress default (PHP mail)', 'telltale-dashboard-widgets' ) ); ?>
					</strong>
					<?php if ( $transport ) : ?>
						<span class="advdw-item-meta"><?php echo esc_html( implode( ' · ', $transport ) ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $config['settings_url'] ) ) : ?>
						<a class="advdw-item-meta" href="<?php echo esc_url( $config['settings_url'] ); ?>"><?php esc_html_e( 'Settings', 'telltale-dashboard-widgets' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		<?php
		return ob_get_clean();
	}

	public static function render_email() {
		$mail     = ADVDW_Mail::detect();
		$failures = ADVDW_Mail::failures();
		$open     = ADVDW_Mail::open_failures( YEAR_IN_SECONDS );
		$primary  = $mail['primary'];
		$config   = $mail['config'];
		$user     = wp_get_current_user();
		?>
		<div class="advdw-widget advdw-email">
			<?php echo self::mail_handler_html( $mail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built. ?>

			<?php if ( ! empty( $config['errors'] ) ) : ?>
				<div class="inline notice notice-error">
					<p>
						<strong>
							<?php
							/* translators: %s: plugin name */
							printf( esc_html__( 'Errors reported by %s:', 'telltale-dashboard-widgets' ), esc_html( $primary['name'] ) );
							?>
						</strong>
					</p>
					<ul class="advdw-bullets">
						<?php foreach ( $config['errors'] as $error ) : ?>
							<li><?php echo esc_html( $error ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php foreach ( $mail['notes'] as $note ) : ?>
				<div class="inline notice notice-warning"><p><?php echo esc_html( $note ); ?></p></div>
			<?php endforeach; ?>

			<details class="advdw-accordion" data-advdw-key="mail-details">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-email-alt' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Sending details', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta"><?php echo esc_html( $mail['from'] ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<table class="widefat striped advdw-table">
						<tbody>
							<?php
							if ( $mail['handlers'] ) {
								$lines = array();
								foreach ( $mail['handlers'] as $handler ) {
									$how     = 'configures PHPMailer' === $handler['how'] ? __( 'modifies outgoing emails', 'telltale-dashboard-widgets' ) : $handler['how'];
									$lines[] = '<strong>' . esc_html( $handler['name'] ) . '</strong> <span class="advdw-item-meta">— ' . esc_html( $how ) . '</span>';
								}
								self::row( __( 'Plugins involved', 'telltale-dashboard-widgets' ), implode( '<br>', $lines ), true );
							}
							if ( ! empty( $config['mailer'] ) ) {
								self::row( __( 'Mailer', 'telltale-dashboard-widgets' ), $config['mailer'] . ( ! empty( $config['extra'] ) ? ' (' . $config['extra'] . ')' : '' ) );
							}
							if ( ! empty( $config['host'] ) ) {
								self::row( __( 'Host', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $config['host'] . ( ! empty( $config['port'] ) ? ':' . $config['port'] : '' ) ) . '</code>', true );
							}
							if ( ! empty( $config['encryption'] ) ) {
								self::row( __( 'Encryption', 'telltale-dashboard-widgets' ), $config['encryption'] );
							}
							if ( isset( $config['auth'] ) ) {
								self::row( __( 'SMTP authentication', 'telltale-dashboard-widgets' ), $config['auth'] ? __( 'Yes', 'telltale-dashboard-widgets' ) : __( 'No', 'telltale-dashboard-widgets' ) );
							}
							self::row( __( 'From', 'telltale-dashboard-widgets' ), $mail['from_name'] . ' <' . $mail['from'] . '>' );
							self::row( __( 'Admin email', 'telltale-dashboard-widgets' ), $mail['admin_email'] );
							self::row(
								__( 'Last successful send', 'telltale-dashboard-widgets' ),
								/* translators: %s: human time diff */
								$mail['last_success'] ? sprintf( __( '%s ago', 'telltale-dashboard-widgets' ), human_time_diff( $mail['last_success'] ) ) : __( 'Not recorded yet', 'telltale-dashboard-widgets' )
							);
							?>
						</tbody>
					</table>
				</div>
			</details>

			<details class="advdw-accordion" data-advdw-key="mail-auth">
				<summary>
					<?php ADVDW_Icons::render( 'dashicons-shield' ); ?>
					<span class="advdw-accordion-title"><?php esc_html_e( 'Domain auth', 'telltale-dashboard-widgets' ); ?></span>
					<span class="advdw-accordion-meta" id="advdw-mailauth-summary"><?php esc_html_e( 'Checking…', 'telltale-dashboard-widgets' ); ?></span>
				</summary>
				<div class="advdw-accordion-body">
					<div id="advdw-mailauth" data-domain="<?php echo esc_attr( $mail['from_domain'] ); ?>" aria-live="polite">
						<p class="advdw-pad"><span class="spinner is-active"></span> <?php esc_html_e( 'Checking SPF, DKIM and DMARC…', 'telltale-dashboard-widgets' ); ?></p>
					</div>
				</div>
			</details>

			<?php if ( $failures ) : ?>
				<details class="advdw-accordion" data-advdw-key="failed-emails">
					<summary>
						<?php ADVDW_Icons::render( 'dashicons-warning' ); ?>
						<span class="advdw-accordion-title"><?php esc_html_e( 'Failed emails', 'telltale-dashboard-widgets' ); ?></span>
						<span class="advdw-count"><?php echo esc_html( number_format_i18n( count( $failures ) ) ); ?></span>
						<span class="advdw-accordion-meta">
							<?php
							if ( $open ) {
								/* translators: %s: human time diff */
								printf( esc_html__( 'last %s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $failures[0]['time'] ) ) );
							} else {
								esc_html_e( 'emails have sent since', 'telltale-dashboard-widgets' );
							}
							?>
						</span>
					</summary>
					<div class="advdw-accordion-body">
						<?php if ( ! $open && $mail['last_success'] ) : ?>
							<p class="advdw-pad advdw-item-meta">
								<?php
								/* translators: %s: human time diff */
								printf( esc_html__( 'An email went out successfully %s ago, after these failed, so whatever caused them looks fixed.', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $mail['last_success'] ) ) );
								?>
							</p>
						<?php endif; ?>
						<ul class="advdw-log-entries advdw-mail-failures">
							<?php foreach ( $failures as $failure ) : ?>
								<li class="advdw-log-entry advdw-log-fatal">
									<div class="advdw-pad">
										<span class="advdw-item-meta">
											<?php
											/* translators: %s: human time diff */
											printf( esc_html__( '%s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $failure['time'] ) ) );
											if ( $failure['to'] ) {
												echo ' · ' . esc_html( $failure['to'] );
											}
											?>
										</span>
										<?php if ( $failure['subject'] ) : ?>
											<br><strong><?php echo esc_html( $failure['subject'] ); ?></strong>
										<?php endif; ?>
										<span class="advdw-log-message advdw-text-error"><?php echo esc_html( $failure['message'] ); ?></span>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<p class="advdw-toolbar"><button type="button" class="button advdw-mail-clear"><?php esc_html_e( 'Clear failed emails', 'telltale-dashboard-widgets' ); ?></button></p>
						<?php endif; ?>
					</div>
				</details>
			<?php endif; ?>

			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<form class="advdw-mail-test">
					<label for="advdw-test-to" class="advdw-stat-label"><?php esc_html_e( 'Send a test email', 'telltale-dashboard-widgets' ); ?></label>
					<div class="advdw-mail-test-row">
						<input type="email" id="advdw-test-to" class="regular-text" required value="<?php echo esc_attr( $user->user_email ); ?>">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Send test', 'telltale-dashboard-widgets' ); ?></button>
					</div>
					<div class="advdw-mail-result" aria-live="polite"></div>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Result of a test send (returned via AJAX).
	 *
	 * @param array $r Result from ADVDW_Mail::send_test().
	 * @return string
	 */
	public static function test_result_html( $r ) {
		$t = $r['transport'];
		ob_start();
		?>
		<div class="notice <?php echo $r['sent'] ? 'notice-success' : 'notice-error'; ?> inline">
			<p>
				<strong>
					<?php
					echo $r['sent']
						/* translators: %s: email address */
						? esc_html( sprintf( __( 'Test email accepted for delivery to %s.', 'telltale-dashboard-widgets' ), $r['to'] ) )
						: esc_html__( 'The test email could not be sent.', 'telltale-dashboard-widgets' );
					?>
				</strong>
				<span class="advdw-item-meta">
					<?php
					/* translators: %s: seconds */
					printf( esc_html__( '(%ss)', 'telltale-dashboard-widgets' ), esc_html( number_format_i18n( $r['duration'], 2 ) ) );
					?>
				</span>
			</p>
			<?php if ( $r['sent'] ) : ?>
				<p class="advdw-item-meta"><?php esc_html_e( 'Check the inbox (and spam folder). "Accepted" means the mail server took it — not that it reached the inbox.', 'telltale-dashboard-widgets' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $r['errors'] as $error ) : ?>
				<p class="advdw-text-error"><code><?php echo esc_html( $error ); ?></code></p>
			<?php endforeach; ?>
		</div>
		<table class="widefat striped advdw-table">
			<tbody>
				<?php
				self::row( __( 'Handled by', 'telltale-dashboard-widgets' ), $r['handler'] );
				if ( $r['bypassed'] ) {
					self::row( __( 'Transport', 'telltale-dashboard-widgets' ), __( 'Sent through the email plugin\'s own API, not PHPMailer', 'telltale-dashboard-widgets' ) );
				} else {
					self::row( __( 'Transport', 'telltale-dashboard-widgets' ), 'smtp' === $t['mailer'] ? 'SMTP' : ( 'mail' === $t['mailer'] ? 'PHP mail()' : $t['mailer'] ) );
					if ( 'smtp' === $t['mailer'] ) {
						self::row( __( 'Server', 'telltale-dashboard-widgets' ), $t['host'] . ':' . $t['port'] . ( $t['secure'] ? ' (' . strtoupper( $t['secure'] ) . ')' : '' ) . ( $t['auth'] ? ' · ' . __( 'authenticated', 'telltale-dashboard-widgets' ) : '' ) );
					}
				}
				?>
			</tbody>
		</table>
		<?php if ( $r['transcript'] ) : ?>
			<details class="advdw-transcript" <?php echo $r['sent'] ? '' : 'open'; ?>>
				<summary><?php esc_html_e( 'SMTP conversation (credentials removed)', 'telltale-dashboard-widgets' ); ?></summary>
				<pre><?php echo esc_html( implode( "\n", $r['transcript'] ) ); ?></pre>
			</details>
		<?php endif; ?>
		<?php
		return ob_get_clean();
	}

	/**
	 * SPF / DKIM / DMARC results (returned via AJAX).
	 *
	 * @param array $a Result from ADVDW_DNS::email_auth().
	 * @return array html + summary.
	 */
	public static function email_auth_html( $a ) {
		if ( ! $a['domain'] || $a['local'] ) {
			return array(
				'summary' => __( 'Local domain — not checked', 'telltale-dashboard-widgets' ),
				'html'    => '<p class="advdw-pad advdw-item-meta">' . esc_html(
					/* translators: %s: domain */
					sprintf( __( 'Emails are sent from "%s", which is a local/development domain with no public DNS. SPF, DKIM and DMARC are checked once the site uses a real domain.', 'telltale-dashboard-widgets' ), $a['domain'] )
				) . '</p>',
			);
		}

		$labels = array(
			'good'        => __( 'Pass', 'telltale-dashboard-widgets' ),
			'recommended' => __( 'Weak', 'telltale-dashboard-widgets' ),
			'critical'    => __( 'Missing', 'telltale-dashboard-widgets' ),
		);

		$summary = '';
		foreach ( array(
			'SPF'   => $a['spf']['status'],
			'DKIM'  => $a['dkim']['status'],
			'DMARC' => $a['dmarc']['status'],
		) as $name => $status ) {
			$summary .= '<span class="advdw-auth-pill">' . self::status_icon( $status ) . esc_html( $name ) . '</span>';
		}

		ob_start();
		?>
		<table class="widefat striped advdw-table advdw-auth-table">
			<tbody>
				<tr>
					<th scope="row"><?php echo wp_kses( self::status_icon( $a['spf']['status'] ), self::allowed_html() ); ?>SPF</th>
					<td>
						<?php if ( $a['spf']['records'] ) : ?>
							<?php foreach ( $a['spf']['records'] as $record ) : ?>
								<code><?php echo esc_html( $record ); ?></code><br>
							<?php endforeach; ?>
						<?php else : ?>
							<?php esc_html_e( 'No SPF record found. Receiving servers can\'t tell which servers may send for this domain.', 'telltale-dashboard-widgets' ); ?>
						<?php endif; ?>
						<?php if ( ! empty( $a['spf']['note'] ) ) : ?>
							<span class="advdw-text-error"><?php echo esc_html( $a['spf']['note'] ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo wp_kses( self::status_icon( $a['dkim']['status'] ), self::allowed_html() ); ?>DKIM</th>
					<td>
						<?php if ( $a['dkim']['found'] ) : ?>
							<?php esc_html_e( 'Signing key found for selector(s):', 'telltale-dashboard-widgets' ); ?>
							<code><?php echo wp_kses( implode( '</code> <code>', array_map( 'esc_html', $a['dkim']['found'] ) ), self::allowed_html() ); ?></code>
						<?php else : ?>
							<?php esc_html_e( 'No key found under common selectors. It may use a custom selector — check your mail provider\'s DNS instructions.', 'telltale-dashboard-widgets' ); ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo wp_kses( self::status_icon( $a['dmarc']['status'] ), self::allowed_html() ); ?>DMARC</th>
					<td>
						<?php if ( $a['dmarc']['record'] ) : ?>
							<?php
							/* translators: %s: policy */
							printf( esc_html__( 'Policy: %s', 'telltale-dashboard-widgets' ), '<strong>' . esc_html( $a['dmarc']['policy'] ? $a['dmarc']['policy'] : '?' ) . '</strong>' );
							?>
							<?php if ( 'none' === $a['dmarc']['policy'] ) : ?>
								<span class="advdw-item-meta"><?php esc_html_e( '(monitoring only)', 'telltale-dashboard-widgets' ); ?></span>
							<?php endif; ?>
							<br><code><?php echo esc_html( $a['dmarc']['record'] ); ?></code>
						<?php else : ?>
							<?php esc_html_e( 'No DMARC record. Gmail and Yahoo require one for bulk senders.', 'telltale-dashboard-widgets' ); ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row">MX</th>
					<td><?php echo wp_kses( $a['mx'] ? '<code>' . implode( '</code><br><code>', array_map( 'esc_html', $a['mx'] ) ) . '</code>' : esc_html__( 'None — this domain can\'t receive replies.', 'telltale-dashboard-widgets' ), self::allowed_html() ); ?></td>
				</tr>
			</tbody>
		</table>
		<p class="advdw-footnote advdw-pad">
			<?php
			/* translators: 1: domain, 2: human time diff */
			printf( esc_html__( 'For %1$s, checked %2$s ago.', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $a['domain'] ) . '</code>', esc_html( human_time_diff( $a['fetched'] ) ) );
			?>
			<button type="button" class="button-link advdw-mailauth-refresh"><?php esc_html_e( 'Re-check', 'telltale-dashboard-widgets' ); ?></button>
		</p>
		<?php
		return array(
			'summary' => $summary,
			'html'    => ob_get_clean(),
		);
	}

	/**
	 * Domain details (returned via AJAX).
	 *
	 * @param array $d Result from ADVDW_DNS::domain_details().
	 * @return array html + summary.
	 */
	public static function domain_html( $d ) {
		$summary = array();
		$date    = get_option( 'date_format' );
		$rdap    = is_array( $d['rdap'] ) && empty( $d['rdap']['error'] ) ? $d['rdap'] : null;
		$ssl     = is_array( $d['ssl'] ) && empty( $d['ssl']['error'] ) ? $d['ssl'] : null;

		$days = function ( $timestamp ) {
			return (int) floor( ( $timestamp - time() ) / DAY_IN_SECONDS );
		};

		if ( $d['local'] ) {
			$summary[] = __( 'Local domain', 'telltale-dashboard-widgets' );
		}
		if ( $rdap && $rdap['expires'] ) {
			/* translators: %s: days */
			$summary[] = sprintf( __( 'expires in %s days', 'telltale-dashboard-widgets' ), number_format_i18n( $days( $rdap['expires'] ) ) );
		} elseif ( $rdap && $rdap['registrar'] ) {
			$summary[] = $rdap['registrar'];
		}
		if ( $ssl ) {
			/* translators: %s: days */
			$summary[] = $ssl['trusted'] ? sprintf( __( 'SSL expires in %s days', 'telltale-dashboard-widgets' ), number_format_i18n( $days( $ssl['to'] ) ) ) : __( 'SSL not trusted', 'telltale-dashboard-widgets' );
		}
		if ( $d['resolved'] ) {
			$summary[] = $d['resolved'];
		}

		ob_start();
		if ( $d['local'] ) :
			?>
			<p class="advdw-pad advdw-item-meta"><?php esc_html_e( 'This is a local/development domain, so it has no public DNS records or registration details. They\'ll appear here once the site runs on a real domain.', 'telltale-dashboard-widgets' ); ?></p>
			<?php
		endif;
		?>
		<h4 class="advdw-subhead"><?php esc_html_e( 'Overview', 'telltale-dashboard-widgets' ); ?></h4>
		<table class="widefat striped advdw-table">
			<tbody>
				<?php
				self::row( __( 'Site host', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $d['host'] ) . '</code>', true );
				if ( $d['domain'] !== $d['host'] ) {
					self::row( __( 'Registered domain', 'telltale-dashboard-widgets' ), '<code>' . esc_html( $d['domain'] ) . '</code>', true );
				}
				self::row( __( 'Resolves to', 'telltale-dashboard-widgets' ), $d['resolved'] ? '<code>' . esc_html( $d['resolved'] ) . '</code>' : '—', true );
				?>
			</tbody>
		</table>

		<?php if ( $rdap || ( is_array( $d['rdap'] ) && ! empty( $d['rdap']['error'] ) ) ) : ?>
			<h4 class="advdw-subhead"><?php esc_html_e( 'Registration', 'telltale-dashboard-widgets' ); ?></h4>
			<table class="widefat striped advdw-table">
				<tbody>
					<?php
					if ( ! $rdap ) {
						$message = esc_html( $d['rdap']['error'] );
						if ( ! empty( $d['rdap']['disabled'] ) && current_user_can( 'manage_options' ) ) {
							$message .= ' <a href="' . esc_url( ADVDW_Settings::url() ) . '">' . esc_html__( 'Enable in settings', 'telltale-dashboard-widgets' ) . '</a>';
						}
						self::row( __( 'Status', 'telltale-dashboard-widgets' ), $message, true );
					} else {
						if ( $rdap['registrar'] ) {
							self::row( __( 'Registrar', 'telltale-dashboard-widgets' ), $rdap['registrar'] );
						}
						if ( $rdap['registered'] ) {
							self::row( __( 'Registered', 'telltale-dashboard-widgets' ), wp_date( $date, $rdap['registered'] ) );
						}
						if ( $rdap['expires'] ) {
							$left = $days( $rdap['expires'] );
							self::row(
								__( 'Expires', 'telltale-dashboard-widgets' ),
								self::status_icon( $left < 14 ? 'critical' : ( $left < 45 ? 'recommended' : 'good' ) ) . esc_html( wp_date( $date, $rdap['expires'] ) )
								/* translators: %s: days */
								. ' <span class="advdw-item-meta">' . esc_html( sprintf( __( '(%s days)', 'telltale-dashboard-widgets' ), number_format_i18n( $left ) ) ) . '</span>',
								true
							);
						}
						if ( $rdap['updated'] ) {
							self::row( __( 'Last changed', 'telltale-dashboard-widgets' ), wp_date( $date, $rdap['updated'] ) );
						}
						if ( $rdap['nameservers'] ) {
							self::row( __( 'Nameservers', 'telltale-dashboard-widgets' ), '<code>' . implode( '</code><br><code>', array_map( 'esc_html', $rdap['nameservers'] ) ) . '</code>', true );
						}
						if ( $rdap['status'] ) {
							self::row( __( 'Status', 'telltale-dashboard-widgets' ), implode( ', ', $rdap['status'] ) );
						}
						self::row( 'DNSSEC', $rdap['dnssec'] ? __( 'Signed', 'telltale-dashboard-widgets' ) : __( 'Not signed', 'telltale-dashboard-widgets' ) );
						if ( ! empty( $rdap['source'] ) ) {
							$source = esc_html( $rdap['source'] );
							if ( ! empty( $rdap['terms'] ) ) {
								$source .= ' <span class="advdw-item-meta">(<a href="' . esc_url( $rdap['terms'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'terms of use', 'telltale-dashboard-widgets' ) . '</a>)</span>';
							}
							self::row( __( 'Source', 'telltale-dashboard-widgets' ), $source, true );
						}
					}
					?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $d['ssl'] ) : ?>
			<h4 class="advdw-subhead"><?php esc_html_e( 'SSL certificate', 'telltale-dashboard-widgets' ); ?></h4>
			<table class="widefat striped advdw-table">
				<tbody>
					<?php
					if ( ! $ssl ) {
						self::row( __( 'Status', 'telltale-dashboard-widgets' ), $d['ssl']['error'] );
					} else {
						$left = $days( $ssl['to'] );
						self::row( __( 'Trusted', 'telltale-dashboard-widgets' ), self::status_icon( $ssl['trusted'] ? 'good' : 'critical' ) . ( $ssl['trusted'] ? esc_html__( 'Yes — valid for this host', 'telltale-dashboard-widgets' ) : esc_html__( 'No — browsers will show a warning', 'telltale-dashboard-widgets' ) ), true );
						self::row( __( 'Issuer', 'telltale-dashboard-widgets' ), $ssl['issuer'] );
						self::row(
							__( 'Valid until', 'telltale-dashboard-widgets' ),
							self::status_icon( $left < 7 ? 'critical' : ( $left < 21 ? 'recommended' : 'good' ) ) . esc_html( wp_date( $date, $ssl['to'] ) )
							/* translators: %s: days */
							. ' <span class="advdw-item-meta">' . esc_html( sprintf( __( '(%s days)', 'telltale-dashboard-widgets' ), number_format_i18n( $left ) ) ) . '</span>',
							true
						);
						if ( $ssl['sans'] ) {
							self::row( __( 'Covers', 'telltale-dashboard-widgets' ), implode( ', ', array_slice( $ssl['sans'], 0, 12 ) ) . ( count( $ssl['sans'] ) > 12 ? ' …' : '' ) );
						}
					}
					?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $d['dns'] ) : ?>
			<h4 class="advdw-subhead"><?php esc_html_e( 'DNS records', 'telltale-dashboard-widgets' ); ?></h4>
			<table class="widefat striped advdw-table advdw-dns-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Type', 'telltale-dashboard-widgets' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Name', 'telltale-dashboard-widgets' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Value', 'telltale-dashboard-widgets' ); ?></th>
						<th scope="col"><?php esc_html_e( 'TTL', 'telltale-dashboard-widgets' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $d['dns'] as $record ) : ?>
						<tr>
							<td><span class="advdw-badge advdw-badge-info"><?php echo esc_html( $record['type'] ); ?></span></td>
							<td><?php echo esc_html( $record['name'] === $d['domain'] ? '@' : preg_replace( '/\.' . preg_quote( $d['domain'], '/' ) . '$/', '', $record['name'] ) ); ?></td>
							<td><code><?php echo esc_html( $record['value'] ); ?></code></td>
							<td class="advdw-item-meta"><?php echo esc_html( $record['ttl'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php elseif ( ! $d['local'] ) : ?>
			<p class="advdw-pad advdw-item-meta"><?php esc_html_e( 'No DNS records could be retrieved.', 'telltale-dashboard-widgets' ); ?></p>
		<?php endif; ?>

		<p class="advdw-footnote advdw-pad">
			<?php
			/* translators: %s: human time diff */
			printf( esc_html__( 'Checked %s ago.', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $d['fetched'] ) ) );
			?>
			<button type="button" class="button-link advdw-domain-refresh"><?php esc_html_e( 'Refresh', 'telltale-dashboard-widgets' ); ?></button>
		</p>
		<?php
		return array(
			'summary' => implode( ' · ', $summary ),
			'html'    => ob_get_clean(),
		);
	}

	/* ------------------------------------------------------------------
	 * "Update all" dialog (populated by JS)
	 * ------------------------------------------------------------------ */

	public static function maybe_render_dialog() {
		$screen = get_current_screen();
		if ( $screen && 'dashboard' === $screen->id ) {
			self::render_dialog();
		}
	}

	public static function render_dialog() {
		if ( ! current_user_can( advdw_capability() ) ) {
			return;
		}
		?>
		<dialog id="advdw-update-dialog" class="advdw-dialog" aria-labelledby="advdw-dialog-title">
			<div class="advdw-dialog-header">
				<div>
					<h2 id="advdw-dialog-title"><?php esc_html_e( 'Review updates', 'telltale-dashboard-widgets' ); ?></h2>
					<p class="advdw-dialog-subtitle"><?php esc_html_e( 'Choose what to update. Each one installs in turn.', 'telltale-dashboard-widgets' ); ?></p>
				</div>
				<button type="button" class="advdw-dialog-close" data-close>
					<?php ADVDW_Icons::render( 'dashicons-no-alt' ); ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Close', 'telltale-dashboard-widgets' ); ?></span>
				</button>
			</div>
			<div class="advdw-dialog-body">
				<div class="advdw-dialog-note">
					<?php ADVDW_Icons::render( 'dashicons-backup' ); ?>
					<p><?php esc_html_e( 'Back up your site before updating, and keep this window open until the updates finish.', 'telltale-dashboard-widgets' ); ?></p>
				</div>
				<table class="advdw-dialog-table">
					<thead>
						<tr>
							<td class="advdw-col-check"><input type="checkbox" class="advdw-check-all" checked aria-label="<?php esc_attr_e( 'Select all', 'telltale-dashboard-widgets' ); ?>"></td>
							<th scope="col"><?php esc_html_e( 'Item', 'telltale-dashboard-widgets' ); ?></th>
							<th scope="col" class="advdw-col-type"><?php esc_html_e( 'Type', 'telltale-dashboard-widgets' ); ?></th>
							<th scope="col" class="advdw-col-version"><?php esc_html_e( 'Version', 'telltale-dashboard-widgets' ); ?></th>
							<th scope="col" class="advdw-col-status"><span class="screen-reader-text"><?php esc_html_e( 'Status', 'telltale-dashboard-widgets' ); ?></span></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
				<p class="advdw-dialog-summary" aria-live="polite"></p>
			</div>
			<div class="advdw-dialog-footer">
				<button type="button" class="button" data-close><?php esc_html_e( 'Cancel', 'telltale-dashboard-widgets' ); ?></button>
				<button type="button" class="button button-primary advdw-dialog-run"></button>
			</div>
		</dialog>
		<div id="advdw-popover" class="advdw-popover" role="tooltip" hidden></div>
		<?php
	}
}
