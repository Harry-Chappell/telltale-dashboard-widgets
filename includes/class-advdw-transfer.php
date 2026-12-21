<?php
/**
 * Settings → Telltale Widgets → Import & export, and the ways to set up
 * many sites at once.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Transfer {

	/** Settings that belong to this site or person, never copied. */
	const SKIP = array( 'enabled_for', 'enabled_user', 'enabled_ip' );

	public static function init() {
		add_action( 'admin_post_advdw_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_advdw_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_post_advdw_test_alert', array( __CLASS__, 'test_alert' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'telltale import', array( __CLASS__, 'cli_import' ) );
			WP_CLI::add_command( 'telltale export', array( __CLASS__, 'cli_export' ) );
		}
	}

	/**
	 * Applies a Telltale Widgets settings file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : A settings file downloaded from Settings → Telltale Widgets → Import & export.
	 *
	 * ## EXAMPLES
	 *
	 *     wp telltale import telltale-settings.json
	 *
	 * @param array $args Positional arguments.
	 */
	public static function cli_import( $args ) {
		$file = isset( $args[0] ) ? $args[0] : '';
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( 'Can\'t read ' . $file );
		}
		$result = self::apply( json_decode( (string) file_get_contents( $file ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- A local file named on the command line.
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Imported %d settings.', $result ) );
	}

	/**
	 * Prints this site's Telltale Widgets settings as JSON.
	 *
	 * ## EXAMPLES
	 *
	 *     wp telltale export > telltale-settings.json
	 */
	public static function cli_export() {
		WP_CLI::line( (string) wp_json_encode( self::payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * @param bool $with_key Include the PageSpeed API key.
	 * @return array
	 */
	public static function payload( $with_key = false ) {
		$settings = array_diff_key( ADVDW_Settings::all(), array_flip( self::SKIP ) );
		if ( ! $with_key ) {
			unset( $settings['pagespeed_key'] );
		}
		return array(
			'plugin'   => 'telltale-dashboard-widgets',
			'version'  => ADVDW_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => $settings,
		);
	}

	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ), 403 );
		}
		check_admin_referer( 'advdw_export' );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="telltale-settings-' . sanitize_file_name( $host ) . '.json"' );
		echo wp_json_encode( self::payload( ! empty( $_POST['with_key'] ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Applies exported settings. Unknown keys are ignored and every value is
	 * checked as if it had been saved on the settings page.
	 *
	 * @param array $data Decoded export.
	 * @return int|WP_Error Number of settings applied.
	 */
	public static function apply( $data ) {
		if ( ! is_array( $data ) || empty( $data['settings'] ) || ! is_array( $data['settings'] ) || ( isset( $data['plugin'] ) && 'telltale-dashboard-widgets' !== $data['plugin'] ) ) {
			return new WP_Error( 'invalid', __( 'That isn\'t a Telltale Widgets settings file.', 'telltale-dashboard-widgets' ) );
		}
		$settings = array_intersect_key( array_diff_key( $data['settings'], array_flip( self::SKIP ) ), ADVDW_Settings::schema() );
		ADVDW_Settings::set( $settings );
		return count( $settings );
	}

	public static function import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ), 403 );
		}
		check_admin_referer( 'advdw_import' );
		$json = isset( $_POST['settings_json'] ) ? trim( wp_unslash( $_POST['settings_json'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and validated key by key in apply().
		if ( '' === $json && ! empty( $_FILES['settings_file']['tmp_name'] ) && is_uploaded_file( $_FILES['settings_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A temporary upload path, checked with is_uploaded_file().
			$size = isset( $_FILES['settings_file']['size'] ) ? (int) $_FILES['settings_file']['size'] : 0;
			if ( $size > 0 && $size < 200 * KB_IN_BYTES ) {
				$json = (string) file_get_contents( $_FILES['settings_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Reading the uploaded file; validated in apply().
			}
		}
		$result = self::apply( json_decode( $json, true ) );
		$args   = is_wp_error( $result ) ? array( 'advdw_msg' => 'import_error' ) : array( 'advdw_msg' => 'imported', 'advdw_n' => $result );
		wp_safe_redirect( add_query_arg( $args, ADVDW_Settings::url( 'transfer' ) ) );
		exit;
	}

	/** Sends the summary email now, so you can see what it looks like. */
	public static function test_alert() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ), 403 );
		}
		check_admin_referer( 'advdw_test_alert' );
		$sent = ADVDW_Alerts::send(
			/* translators: %s: site name */
			sprintf( __( 'Sample summary for %s', 'telltale-dashboard-widgets' ), get_bloginfo( 'name' ) ),
			'<p>' . esc_html__( 'This is what the summary email looks like. It covers the last 7 days.', 'telltale-dashboard-widgets' ) . '</p>' . ADVDW_Alerts::summary_html( strtotime( '-7 days' ) )
		);
		wp_safe_redirect( add_query_arg( 'advdw_msg', $sent ? 'test_sent' : 'test_failed', ADVDW_Settings::url( 'alerts' ) ) );
		exit;
	}

	public static function render_messages() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Message codes only.
		$msg = isset( $_GET['advdw_msg'] ) ? sanitize_key( wp_unslash( $_GET['advdw_msg'] ) ) : '';
		$n   = isset( $_GET['advdw_n'] ) ? absint( $_GET['advdw_n'] ) : 0;
		// phpcs:enable
		$messages = array(
			/* translators: %d: number of settings */
			'imported'        => array( 'success', sprintf( _n( 'Imported %d setting.', 'Imported %d settings.', $n, 'telltale-dashboard-widgets' ), $n ) ),
			'import_error'    => array( 'error', __( 'That isn\'t a Telltale Widgets settings file, so nothing was changed.', 'telltale-dashboard-widgets' ) ),
			'activity_purged' => array( 'success', __( 'The activity log is empty.', 'telltale-dashboard-widgets' ) ),
			/* translators: %s: email addresses */
			'test_sent'       => array( 'success', sprintf( __( 'Sample email sent to %s.', 'telltale-dashboard-widgets' ), implode( ', ', ADVDW_Settings::recipients() ) ) ),
			'test_failed'     => array( 'error', __( 'WordPress couldn\'t send the email. The Email Delivery widget can help find out why.', 'telltale-dashboard-widgets' ) ),
		);
		if ( isset( $messages[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
		}
	}

	public static function render_tab() {
		?>
		<h2><?php esc_html_e( 'Export', 'telltale-dashboard-widgets' ); ?></h2>
		<p><?php esc_html_e( 'Download this site\'s Telltale settings to use on another site. "Enable for" isn\'t included, since it names a person or IP address on this site.', 'telltale-dashboard-widgets' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="advdw_export">
			<?php wp_nonce_field( 'advdw_export' ); ?>
			<?php if ( ADVDW_Settings::get( 'pagespeed_key' ) ) : ?>
				<p><label><input type="checkbox" name="with_key" value="1"> <?php esc_html_e( 'Include the PageSpeed API key', 'telltale-dashboard-widgets' ); ?></label></p>
			<?php endif; ?>
			<?php submit_button( __( 'Download settings', 'telltale-dashboard-widgets' ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php esc_html_e( 'Import', 'telltale-dashboard-widgets' ); ?></h2>
		<p><?php esc_html_e( 'Choose a settings file from another site, or paste its contents. Settings it doesn\'t mention stay as they are.', 'telltale-dashboard-widgets' ); ?></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="advdw_import">
			<?php wp_nonce_field( 'advdw_import' ); ?>
			<p><input type="file" name="settings_file" accept=".json,application/json"></p>
			<p><label for="advdw-settings-json"><?php esc_html_e( 'Or paste:', 'telltale-dashboard-widgets' ); ?></label><br>
				<textarea id="advdw-settings-json" name="settings_json" class="large-text code" rows="4"></textarea></p>
			<?php submit_button( __( 'Import settings', 'telltale-dashboard-widgets' ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php esc_html_e( 'Setting up many sites', 'telltale-dashboard-widgets' ); ?></h2>
		<p><?php esc_html_e( 'With WP-CLI, two commands per site install Telltale and apply a settings file you\'ve downloaded here:', 'telltale-dashboard-widgets' ); ?></p>
		<pre class="advdw-cli"><code>wp plugin install telltale-dashboard-widgets --activate
wp telltale import telltale-settings.json</code></pre>
		<p class="description"><?php esc_html_e( 'wp telltale export prints the settings of the site it runs on, so you can copy one site\'s setup to another in a script.', 'telltale-dashboard-widgets' ); ?></p>
		<p class="description"><?php esc_html_e( 'If you already use a site manager such as MainWP or ManageWP, use its bulk plugin install, then import the settings file on each site.', 'telltale-dashboard-widgets' ); ?></p>
		<?php
	}
}
