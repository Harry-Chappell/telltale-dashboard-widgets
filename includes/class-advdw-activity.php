<?php
/**
 * Activity log: logins, failed logins, and changes to plugins, themes,
 * users, important settings and published content.
 *
 * Off by default. Entries are kept in their own table, trimmed daily to the
 * age and size an administrator chooses, and the table is removed when the
 * plugin is deleted.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Activity {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'advdw_activity_db';
	const PAGE              = 'advdw-activity';

	/** Settings whose changes are recorded. */
	const WATCHED_OPTIONS = array( 'blogname', 'blogdescription', 'siteurl', 'home', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role', 'blog_public', 'permalink_structure', 'WPLANG', 'timezone_string', 'show_on_front', 'page_on_front', 'default_comment_status', 'advdw_settings' );

	/** Inserts since the last size check. */
	private static $inserts = 0;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'advdw_activity';
	}

	public static function enabled() {
		return ADVDW_Settings::enabled( 'activity_log' );
	}

	public static function init() {
		add_action( 'advdw_daily_tasks', array( __CLASS__, 'prune' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
		add_action( 'admin_post_advdw_activity_purge', array( __CLASS__, 'handle_purge' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );

		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );

		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
		add_action( 'wp_login_failed', array( __CLASS__, 'on_login_failed' ) );
		add_action( 'wp_logout', array( __CLASS__, 'on_logout' ) );
		add_action( 'user_register', array( __CLASS__, 'on_user_register' ) );
		add_action( 'delete_user', array( __CLASS__, 'on_user_delete' ) );
		add_action( 'set_user_role', array( __CLASS__, 'on_user_role' ), 10, 3 );
		add_action( 'after_password_reset', array( __CLASS__, 'on_password_reset' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_delete' ), 10, 2 );
		add_action( 'activated_plugin', array( __CLASS__, 'on_plugin_activated' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin_deactivated' ) );
		add_action( 'deleted_plugin', array( __CLASS__, 'on_plugin_deleted' ), 10, 2 );
		add_action( 'switch_theme', array( __CLASS__, 'on_theme_switched' ), 10, 3 );
		add_action( 'deleted_theme', array( __CLASS__, 'on_theme_deleted' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_install' ), 20, 2 );
		add_action( 'advdw_update_recorded', array( __CLASS__, 'on_update' ) );
		add_action( 'updated_option', array( __CLASS__, 'on_option' ), 10, 3 );
	}

	/* ------------------------------------------------------------------
	 * Table
	 * ------------------------------------------------------------------ */

	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				time int(10) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_login varchar(60) NOT NULL DEFAULT '',
				ip varchar(45) NOT NULL DEFAULT '',
				event varchar(40) NOT NULL,
				object varchar(200) NOT NULL DEFAULT '',
				detail varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY time (time),
				KEY event (event),
				KEY user_id (user_id)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	private static function installed() {
		return get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION;
	}

	/**
	 * @param string $event  Event key (see labels()).
	 * @param string $object What it happened to.
	 * @param string $detail Extra detail.
	 * @param array  $args   user_id, user_login, ip (default: the current user and their IP).
	 */
	public static function add( $event, $object = '', $detail = '', $args = array() ) {
		if ( ! self::enabled() ) {
			return;
		}
		if ( ! self::installed() ) {
			self::maybe_install();
		}
		global $wpdb;
		$user = wp_get_current_user();
		$args = wp_parse_args(
			$args,
			array(
				'user_id'    => $user->ID,
				'user_login' => $user->exists() ? $user->user_login : '',
				'ip'         => '',
			)
		);
		if ( ! wp_doing_cron() && '' === $args['user_login'] && defined( 'WP_CLI' ) && WP_CLI ) {
			$args['user_login'] = 'WP-CLI';
		} elseif ( wp_doing_cron() && '' === $args['user_login'] ) {
			$args['user_login'] = 'WordPress';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own log table.
		$wpdb->insert(
			self::table(),
			array(
				'time'       => time(),
				'user_id'    => (int) $args['user_id'],
				'user_login' => mb_substr( (string) $args['user_login'], 0, 60 ),
				'ip'         => ADVDW_Settings::enabled( 'activity_record_ip' ) ? (string) $args['ip'] : '',
				'event'      => $event,
				'object'     => mb_substr( wp_strip_all_tags( (string) $object ), 0, 200 ),
				'detail'     => mb_substr( wp_strip_all_tags( (string) $detail ), 0, 255 ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		// Keep within the size limit between daily clean-ups.
		if ( ++self::$inserts >= 50 || 0 === wp_rand( 0, 199 ) ) {
			self::$inserts = 0;
			self::prune_rows();
		}
	}

	/** Remove entries past the age limit, then past the size limit. */
	public static function prune() {
		if ( ! self::installed() ) {
			return;
		}
		global $wpdb;
		$days = (int) ADVDW_Settings::get( 'activity_keep_days' );
		if ( $days > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own log table.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE time < %d', time() - $days * DAY_IN_SECONDS ) );
		}
		self::prune_rows();
	}

	private static function prune_rows() {
		$max = (int) ADVDW_Settings::get( 'activity_max_rows' );
		if ( $max < 1 || ! self::installed() ) {
			return;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own log table.
		$cutoff = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", $max - 1 ) );
		if ( $cutoff ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id < %d", (int) $cutoff ) );
		}
		// phpcs:enable
	}

	/** @return array{rows:int,bytes:int} */
	public static function storage() {
		if ( ! self::installed() ) {
			return array( 'rows' => 0, 'bytes' => 0 );
		}
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own log table.
		$rows  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
		$bytes = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT data_length + index_length FROM information_schema.TABLES WHERE table_schema = %s AND table_name = %s', DB_NAME, self::table() ) );
		// phpcs:enable
		return array( 'rows' => $rows, 'bytes' => $bytes );
	}

	public static function handle_purge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ), 403 );
		}
		check_admin_referer( 'advdw_activity_purge' );
		if ( self::installed() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own log table.
			$wpdb->query( 'TRUNCATE TABLE ' . self::table() );
		}
		wp_safe_redirect( add_query_arg( 'advdw_msg', 'activity_purged', ADVDW_Settings::url( 'activity' ) ) );
		exit;
	}

	public static function render_storage_note() {
		$storage = self::storage();
		if ( ! $storage['rows'] && ! self::enabled() ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Storage', 'telltale-dashboard-widgets' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: 1: number of entries, 2: size */
				esc_html__( 'The log holds %1$s entries, using %2$s.', 'telltale-dashboard-widgets' ),
				esc_html( number_format_i18n( $storage['rows'] ) ),
				esc_html( size_format( $storage['bytes'] ? $storage['bytes'] : 0, 1 ) )
			);
			?>
			<?php if ( self::enabled() ) : ?>
				<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'View the log', 'telltale-dashboard-widgets' ); ?></a>
			<?php endif; ?>
		</p>
		<?php if ( $storage['rows'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm( <?php echo esc_attr( wp_json_encode( __( 'Delete every entry in the activity log? This cannot be undone.', 'telltale-dashboard-widgets' ) ) ); ?> );">
				<input type="hidden" name="action" value="advdw_activity_purge">
				<?php wp_nonce_field( 'advdw_activity_purge' ); ?>
				<?php submit_button( __( 'Delete all entries', 'telltale-dashboard-widgets' ), 'delete', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Events
	 * ------------------------------------------------------------------ */

	public static function on_login( $login, $user ) {
		self::add(
			'login',
			'',
			'',
			array(
				'user_id'    => $user->ID,
				'user_login' => $login,
				'ip'         => ADVDW_Settings::client_ip(),
			)
		);
	}

	public static function on_login_failed( $username ) {
		$user = get_user_by( 'login', $username );
		if ( ! $user && is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}
		self::add(
			'login_failed',
			$username,
			$user ? '' : __( 'No such user', 'telltale-dashboard-widgets' ),
			array(
				'user_id'    => $user ? $user->ID : 0,
				'user_login' => '',
				'ip'         => ADVDW_Settings::client_ip(),
			)
		);
	}

	public static function on_logout( $user_id ) {
		$user = get_userdata( $user_id );
		self::add(
			'logout',
			'',
			'',
			array(
				'user_id'    => $user_id,
				'user_login' => $user ? $user->user_login : '',
			)
		);
	}

	public static function on_user_register( $user_id ) {
		$user = get_userdata( $user_id );
		self::add( 'user_created', $user ? $user->user_login : '#' . $user_id, $user ? implode( ', ', $user->roles ) : '' );
	}

	public static function on_user_delete( $user_id ) {
		$user = get_userdata( $user_id );
		self::add( 'user_deleted', $user ? $user->user_login : '#' . $user_id );
	}

	public static function on_user_role( $user_id, $role, $old_roles ) {
		if ( doing_action( 'user_register' ) || ! $old_roles ) {
			return; // New users are logged once, as created.
		}
		$user = get_userdata( $user_id );
		self::add( 'user_role', $user ? $user->user_login : '#' . $user_id, implode( ', ', (array) $old_roles ) . ' → ' . $role );
	}

	public static function on_password_reset( $user ) {
		self::add( 'password_reset', $user->user_login, '', array( 'user_id' => $user->ID, 'user_login' => $user->user_login, 'ip' => ADVDW_Settings::client_ip() ) );
	}

	private static function post_is_logged( $post ) {
		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return false;
		}
		$type = get_post_type_object( $post->post_type );
		return $type && $type->public && ! in_array( $post->post_type, array( 'nav_menu_item', 'attachment', 'customize_changeset' ), true );
	}

	private static function post_label( $post ) {
		$type  = get_post_type_object( $post->post_type );
		$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'telltale-dashboard-widgets' );
		return ( $type ? $type->labels->singular_name . ': ' : '' ) . $title;
	}

	public static function on_post_status( $new, $old, $post ) {
		if ( $new === $old || ! self::post_is_logged( $post ) ) {
			return;
		}
		if ( 'publish' === $new ) {
			self::add( 'post_published', self::post_label( $post ) );
		} elseif ( 'trash' === $new ) {
			self::add( 'post_trashed', self::post_label( $post ) );
		} elseif ( 'publish' === $old ) {
			/* translators: %s: new post status */
			self::add( 'post_unpublished', self::post_label( $post ), sprintf( __( 'Now %s', 'telltale-dashboard-widgets' ), $new ) );
		}
	}

	/**
	 * Edits to content that's already published, once per person per post every 15 minutes.
	 */
	public static function on_post_updated( $post_id, $after, $before ) {
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || ! self::post_is_logged( $after ) ) {
			return;
		}
		$key = 'advdw_act_edit_' . $post_id . '_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
		self::add( 'post_updated', self::post_label( $after ) );
	}

	public static function on_post_delete( $post_id, $post = null ) {
		$post = $post ? $post : get_post( $post_id );
		if ( self::post_is_logged( $post ) ) {
			self::add( 'post_deleted', self::post_label( $post ) );
		}
	}

	private static function plugin_name( $file ) {
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( is_file( $path ) && function_exists( 'get_plugin_data' ) ) {
			$data = get_plugin_data( $path, false, false );
			if ( $data['Name'] ) {
				return $data['Name'];
			}
		}
		return $file;
	}

	public static function on_plugin_activated( $file ) {
		self::add( 'plugin_activated', self::plugin_name( $file ) );
	}

	public static function on_plugin_deactivated( $file ) {
		self::add( 'plugin_deactivated', self::plugin_name( $file ) );
	}

	public static function on_plugin_deleted( $file, $deleted ) {
		if ( $deleted ) {
			self::add( 'plugin_deleted', $file );
		}
	}

	public static function on_theme_switched( $new_name, $new_theme, $old_theme ) {
		self::add( 'theme_switched', $new_name, $old_theme instanceof WP_Theme ? sprintf( /* translators: %s: theme name */ __( 'Was %s', 'telltale-dashboard-widgets' ), $old_theme->get( 'Name' ) ) : '' );
	}

	public static function on_theme_deleted( $stylesheet, $deleted ) {
		if ( $deleted ) {
			self::add( 'theme_deleted', $stylesheet );
		}
	}

	public static function on_install( $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['action'] ) || 'install' !== $hook_extra['action'] || empty( $hook_extra['type'] ) ) {
			return;
		}
		$name = '';
		if ( isset( $upgrader->new_plugin_data['Name'] ) ) {
			$name = $upgrader->new_plugin_data['Name'];
		} elseif ( isset( $upgrader->new_theme_data['Name'] ) ) {
			$name = $upgrader->new_theme_data['Name'];
		} elseif ( method_exists( $upgrader, 'plugin_info' ) && 'plugin' === $hook_extra['type'] ) {
			$name = (string) $upgrader->plugin_info();
		}
		if ( 'plugin' === $hook_extra['type'] ) {
			self::add( 'plugin_installed', $name );
		} elseif ( 'theme' === $hook_extra['type'] ) {
			self::add( 'theme_installed', $name );
		}
	}

	public static function on_update( $row ) {
		$events = array(
			'plugin'      => 'plugin_updated',
			'theme'       => 'theme_updated',
			'core'        => 'core_updated',
			'translation' => 'translations_updated',
		);
		if ( isset( $events[ $row['type'] ] ) ) {
			self::add( $events[ $row['type'] ], $row['name'], trim( ( $row['from'] ? $row['from'] . ' → ' : '' ) . $row['to'] . ( $row['auto'] ? ' · ' . __( 'automatic', 'telltale-dashboard-widgets' ) : '' ), ' ·' ) );
		}
	}

	public static function on_option( $option, $old, $new ) {
		if ( ! in_array( $option, self::WATCHED_OPTIONS, true ) || $old === $new ) {
			return;
		}
		if ( 'advdw_settings' === $option ) {
			$changed = array_keys( array_diff_assoc( array_map( 'maybe_serialize', (array) $new ), array_map( 'maybe_serialize', (array) $old ) ) );
			if ( $changed ) {
				// Setting names as people see them on the settings screen; only names, never values.
				$fields = class_exists( 'ADVDW_Settings' ) ? ADVDW_Settings::fields() : array();
				$names  = array();
				foreach ( $changed as $key ) {
					$names[] = isset( $fields[ $key ]['label'] ) ? wp_strip_all_tags( $fields[ $key ]['label'] ) : $key;
				}
				$text = implode( ', ', array_unique( $names ) );
				if ( mb_strlen( $text ) > 180 ) {
					$text = mb_substr( $text, 0, 180 ) . '…';
				}
				self::add( 'settings_changed', __( 'Telltale Widgets', 'telltale-dashboard-widgets' ), $text );
			}
			return;
		}
		$old = is_scalar( $old ) ? (string) $old : (string) wp_json_encode( $old );
		$new = is_scalar( $new ) ? (string) $new : (string) wp_json_encode( $new );
		// Long values: skip the start they share, so the part that changed shows.
		$skip = 0;
		$max  = min( mb_strlen( $old ), mb_strlen( $new ) );
		while ( $skip < $max && mb_substr( $old, $skip, 1 ) === mb_substr( $new, $skip, 1 ) ) {
			++$skip;
		}
		$skip = $skip > 20 ? $skip - 10 : 0;
		$show = function ( $value ) use ( $skip ) {
			$lead  = $skip ? '…' : '';
			$value = mb_substr( $value, $skip );
			return $lead . ( mb_strlen( $value ) > 60 ? mb_substr( $value, 0, 60 ) . '…' : $value );
		};
		self::add( 'option_changed', $option, $show( $old ) . ' → ' . $show( $new ) );
	}

	/* ------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/** @return array event => [ label, group, dashicon ] */
	public static function labels() {
		return array(
			'login'                => array( __( 'Logged in', 'telltale-dashboard-widgets' ), 'users', 'dashicons-unlock' ),
			'login_failed'         => array( __( 'Failed login', 'telltale-dashboard-widgets' ), 'users', 'dashicons-warning' ),
			'logout'               => array( __( 'Logged out', 'telltale-dashboard-widgets' ), 'users', 'dashicons-lock' ),
			'password_reset'       => array( __( 'Password reset', 'telltale-dashboard-widgets' ), 'users', 'dashicons-admin-network' ),
			'user_created'         => array( __( 'User created', 'telltale-dashboard-widgets' ), 'users', 'dashicons-admin-users' ),
			'user_deleted'         => array( __( 'User deleted', 'telltale-dashboard-widgets' ), 'users', 'dashicons-admin-users' ),
			'user_role'            => array( __( 'Role changed', 'telltale-dashboard-widgets' ), 'users', 'dashicons-admin-users' ),
			'post_published'       => array( __( 'Published', 'telltale-dashboard-widgets' ), 'content', 'dashicons-admin-post' ),
			'post_updated'         => array( __( 'Edited', 'telltale-dashboard-widgets' ), 'content', 'dashicons-edit' ),
			'post_unpublished'     => array( __( 'Unpublished', 'telltale-dashboard-widgets' ), 'content', 'dashicons-hidden' ),
			'post_trashed'         => array( __( 'Moved to trash', 'telltale-dashboard-widgets' ), 'content', 'dashicons-trash' ),
			'post_deleted'         => array( __( 'Deleted', 'telltale-dashboard-widgets' ), 'content', 'dashicons-trash' ),
			'plugin_installed'     => array( __( 'Plugin installed', 'telltale-dashboard-widgets' ), 'plugins', 'dashicons-admin-plugins' ),
			'plugin_activated'     => array( __( 'Plugin activated', 'telltale-dashboard-widgets' ), 'plugins', 'dashicons-admin-plugins' ),
			'plugin_deactivated'   => array( __( 'Plugin deactivated', 'telltale-dashboard-widgets' ), 'plugins', 'dashicons-admin-plugins' ),
			'plugin_updated'       => array( __( 'Plugin updated', 'telltale-dashboard-widgets' ), 'plugins', 'dashicons-update' ),
			'plugin_deleted'       => array( __( 'Plugin deleted', 'telltale-dashboard-widgets' ), 'plugins', 'dashicons-trash' ),
			'theme_installed'      => array( __( 'Theme installed', 'telltale-dashboard-widgets' ), 'themes', 'dashicons-admin-appearance' ),
			'theme_switched'       => array( __( 'Theme changed', 'telltale-dashboard-widgets' ), 'themes', 'dashicons-admin-appearance' ),
			'theme_updated'        => array( __( 'Theme updated', 'telltale-dashboard-widgets' ), 'themes', 'dashicons-update' ),
			'theme_deleted'        => array( __( 'Theme deleted', 'telltale-dashboard-widgets' ), 'themes', 'dashicons-trash' ),
			'core_updated'         => array( __( 'WordPress updated', 'telltale-dashboard-widgets' ), 'core', 'dashicons-wordpress' ),
			'translations_updated' => array( __( 'Translations updated', 'telltale-dashboard-widgets' ), 'core', 'dashicons-translation' ),
			'option_changed'       => array( __( 'Setting changed', 'telltale-dashboard-widgets' ), 'settings', 'dashicons-admin-settings' ),
			'settings_changed'     => array( __( 'Settings changed', 'telltale-dashboard-widgets' ), 'settings', 'dashicons-admin-settings' ),
		);
	}

	/** @return array group => label */
	public static function groups() {
		return array(
			'users'    => __( 'Users & logins', 'telltale-dashboard-widgets' ),
			'content'  => __( 'Content', 'telltale-dashboard-widgets' ),
			'plugins'  => __( 'Plugins', 'telltale-dashboard-widgets' ),
			'themes'   => __( 'Themes', 'telltale-dashboard-widgets' ),
			'core'     => __( 'WordPress', 'telltale-dashboard-widgets' ),
			'settings' => __( 'Settings', 'telltale-dashboard-widgets' ),
		);
	}

	/**
	 * @param array $args group, search, per_page, page.
	 * @return array{rows:array,total:int}
	 */
	public static function query( $args = array() ) {
		if ( ! self::installed() ) {
			return array( 'rows' => array(), 'total' => 0 );
		}
		global $wpdb;
		$args   = wp_parse_args( $args, array( 'group' => '', 'search' => '', 'per_page' => 50, 'page' => 1 ) );
		$where  = array( '1=1' );
		$params = array();
		if ( $args['group'] ) {
			$events = array_keys( wp_list_filter( self::labels(), array( 1 => $args['group'] ) ) );
			if ( $events ) {
				$where[] = 'event IN (' . implode( ',', array_fill( 0, count( $events ), '%s' ) ) . ')';
				$params  = array_merge( $params, $events );
			}
		}
		if ( '' !== $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(object LIKE %s OR detail LIKE %s OR user_login LIKE %s OR ip LIKE %s)';
			$params  = array_merge( $params, array( $like, $like, $like, $like ) );
		}
		$sql_where = implode( ' AND ', $where );
		$table     = self::table();
		$limit     = max( 1, (int) $args['per_page'] );
		$offset    = max( 0, ( (int) $args['page'] - 1 ) * $limit );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The plugin's own log table; every value is a placeholder.
		$total = (int) $wpdb->get_var( $params ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}", $params ) : "SELECT COUNT(*) FROM {$table}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $limit, $offset ) ) ), ARRAY_A );
		// phpcs:enable
		return array( 'rows' => (array) $rows, 'total' => $total );
	}

	/** @return array{label:string,icon:string,text:string,who:string} */
	public static function describe( $row ) {
		$labels = self::labels();
		$label  = isset( $labels[ $row['event'] ] ) ? $labels[ $row['event'] ] : array( $row['event'], '', 'dashicons-marker' );
		return array(
			'label' => $label[0],
			'icon'  => $label[2],
			'text'  => trim( $row['object'] . ( '' !== $row['detail'] ? ' — ' . $row['detail'] : '' ), ' —' ),
			'who'   => $row['user_login'],
			'bad'   => 'login_failed' === $row['event'],
		);
	}

	/* ------------------------------------------------------------------
	 * Screens
	 * ------------------------------------------------------------------ */

	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'tools.php' ) );
	}

	public static function register_page() {
		if ( ! self::enabled() && ! self::installed() ) {
			return;
		}
		add_management_page( __( 'Activity Log', 'telltale-dashboard-widgets' ), __( 'Activity Log', 'telltale-dashboard-widgets' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	public static function render_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$group  = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$group  = isset( self::groups()[ $group ] ) ? $group : '';
		$result = self::query( array( 'group' => $group, 'search' => $search, 'page' => $paged ) );
		$pages  = max( 1, (int) ceil( $result['total'] / 50 ) );
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		// The IP column only appears while IPs are recorded, or while older rows still have one.
		$show_ip = ADVDW_Settings::enabled( 'activity_record_ip' ) || (bool) array_filter( wp_list_pluck( $result['rows'], 'ip' ) );
		$cols    = $show_ip ? 5 : 4;
		?>
		<div class="wrap advdw-activity-page">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Activity Log', 'telltale-dashboard-widgets' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( ADVDW_Settings::url( 'activity' ) ); ?>"><?php esc_html_e( 'Settings', 'telltale-dashboard-widgets' ); ?></a>
			<hr class="wp-header-end">
			<?php if ( ! self::enabled() ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Recording is turned off. Older entries are shown until they\'re deleted.', 'telltale-dashboard-widgets' ); ?></p></div>
			<?php endif; ?>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( self::page_url() ); ?>" class="<?php echo $group ? '' : 'current'; ?>"><?php esc_html_e( 'All', 'telltale-dashboard-widgets' ); ?></a> |</li>
				<?php $last = array_key_last( self::groups() ); ?>
				<?php foreach ( self::groups() as $key => $label ) : ?>
					<li><a href="<?php echo esc_url( self::page_url( array( 'group' => $key ) ) ); ?>" class="<?php echo $group === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php echo $key === $last ? '' : ' |'; ?></li>
				<?php endforeach; ?>
			</ul>
			<form method="get" class="search-box">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<?php if ( $group ) : ?>
					<input type="hidden" name="group" value="<?php echo esc_attr( $group ); ?>">
				<?php endif; ?>
				<label class="screen-reader-text" for="advdw-activity-search"><?php esc_html_e( 'Search the activity log', 'telltale-dashboard-widgets' ); ?></label>
				<input type="search" id="advdw-activity-search" name="s" value="<?php echo esc_attr( $search ); ?>">
				<?php submit_button( __( 'Search', 'telltale-dashboard-widgets' ), '', '', false ); ?>
			</form>
			<table class="widefat striped advdw-activity-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'When', 'telltale-dashboard-widgets' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What', 'telltale-dashboard-widgets' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'telltale-dashboard-widgets' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Who', 'telltale-dashboard-widgets' ); ?></th>
					<?php if ( $show_ip ) : ?>
						<th scope="col"><?php esc_html_e( 'IP address', 'telltale-dashboard-widgets' ); ?></th>
					<?php endif; ?>
				</tr></thead>
				<tbody>
					<?php if ( ! $result['rows'] ) : ?>
						<tr><td colspan="<?php echo (int) $cols; ?>"><?php esc_html_e( 'Nothing recorded yet.', 'telltale-dashboard-widgets' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $result['rows'] as $row ) : ?>
						<?php $d = self::describe( $row ); ?>
						<tr>
							<td><span title="<?php echo esc_attr( wp_date( $format, $row['time'] ) ); ?>"><?php echo esc_html( wp_date( $format, $row['time'] ) ); ?></span></td>
							<td><?php ADVDW_Icons::render( $d['icon'] ); ?> <?php echo $d['bad'] ? '<strong>' . esc_html( $d['label'] ) . '</strong>' : esc_html( $d['label'] ); ?></td>
							<td><?php echo esc_html( $d['text'] ); ?></td>
							<td><?php echo esc_html( $d['who'] ? $d['who'] : '—' ); ?></td>
							<?php if ( $show_ip ) : ?>
								<td><?php echo esc_html( $row['ip'] ? $row['ip'] : '—' ); ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav bottom"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The dashboard widget: the most recent entries. */
	public static function render_widget() {
		$result = self::query( array( 'per_page' => 8 ) );
		?>
		<div class="advdw-widget advdw-activity">
			<?php if ( ! $result['rows'] ) : ?>
				<p class="advdw-item-meta"><?php esc_html_e( 'Nothing recorded yet. Logins, plugin changes and published content will appear here.', 'telltale-dashboard-widgets' ); ?></p>
			<?php else : ?>
				<ul class="advdw-activity-list">
					<?php foreach ( $result['rows'] as $row ) : ?>
						<?php $d = self::describe( $row ); ?>
						<li class="<?php echo $d['bad'] ? 'is-bad' : ''; ?>">
							<?php ADVDW_Icons::render( $d['icon'] ); ?>
							<span class="advdw-activity-text">
								<strong><?php echo esc_html( $d['label'] ); ?></strong>
								<?php if ( $d['text'] ) : ?>
									<span><?php echo esc_html( $d['text'] ); ?></span>
								<?php endif; ?>
							</span>
							<span class="advdw-item-meta">
								<?php
								/* translators: 1: username, 2: human time diff */
								echo esc_html( $d['who'] ? sprintf( __( '%1$s · %2$s ago', 'telltale-dashboard-widgets' ), $d['who'], human_time_diff( $row['time'] ) ) : sprintf( __( '%s ago', 'telltale-dashboard-widgets' ), human_time_diff( $row['time'] ) ) );
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="advdw-toolbar"><a class="button button-small" href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'View all activity', 'telltale-dashboard-widgets' ); ?></a></p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Privacy
	 * ------------------------------------------------------------------ */

	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! self::enabled() ) {
			return;
		}
		$text = '<p>' . __( 'This site keeps an activity log of logins, failed login attempts and changes made in the admin, so administrators can see what happened and when. Each entry records the username and the time.', 'telltale-dashboard-widgets' ) . '</p>';
		if ( ADVDW_Settings::enabled( 'activity_record_ip' ) ) {
			$text .= '<p>' . __( 'For logins and failed logins, the IP address is recorded too.', 'telltale-dashboard-widgets' ) . '</p>';
		}
		$days = (int) ADVDW_Settings::get( 'activity_keep_days' );
		$text .= '<p>' . ( $days
			/* translators: %d: number of days */
			? sprintf( __( 'Entries are deleted after %d days.', 'telltale-dashboard-widgets' ), $days )
			: __( 'Entries are kept until an administrator deletes them.', 'telltale-dashboard-widgets' ) ) . '</p>';
		wp_add_privacy_policy_content( __( 'Telltale Widgets', 'telltale-dashboard-widgets' ), wp_kses_post( $text ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['telltale-activity'] = array(
			'exporter_friendly_name' => __( 'Telltale activity log', 'telltale-dashboard-widgets' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['telltale-activity'] = array(
			'eraser_friendly_name' => __( 'Telltale activity log', 'telltale-dashboard-widgets' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	private static function rows_for_email( $email, $limit, $offset ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user || ! self::installed() ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own log table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d', $user->ID, $limit, $offset ), ARRAY_A );
	}

	public static function export_personal_data( $email, $page = 1 ) {
		$rows  = self::rows_for_email( $email, 200, ( $page - 1 ) * 200 );
		$items = array();
		foreach ( $rows as $row ) {
			$d       = self::describe( $row );
			$items[] = array(
				'group_id'    => 'telltale-activity',
				'group_label' => __( 'Activity log', 'telltale-dashboard-widgets' ),
				'item_id'     => 'telltale-activity-' . $row['id'],
				'data'        => array(
					array( 'name' => __( 'Time', 'telltale-dashboard-widgets' ), 'value' => wp_date( 'Y-m-d H:i:s', $row['time'] ) ),
					array( 'name' => __( 'Event', 'telltale-dashboard-widgets' ), 'value' => $d['label'] ),
					array( 'name' => __( 'Details', 'telltale-dashboard-widgets' ), 'value' => $d['text'] ),
					array( 'name' => __( 'IP address', 'telltale-dashboard-widgets' ), 'value' => $row['ip'] ),
				),
			);
		}
		return array( 'data' => $items, 'done' => count( $rows ) < 200 );
	}

	public static function erase_personal_data( $email ) {
		$user = get_user_by( 'email', $email );
		$n    = 0;
		if ( $user && self::installed() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own log table.
			$n = (int) $wpdb->update( self::table(), array( 'user_login' => '', 'ip' => '', 'user_id' => 0 ), array( 'user_id' => $user->ID ), array( '%s', '%s', '%d' ), array( '%d' ) );
		}
		return array( 'items_removed' => $n > 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
