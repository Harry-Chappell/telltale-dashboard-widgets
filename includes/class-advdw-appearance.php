<?php
/**
 * Dark mode for wp-admin (per person, light by default) and the dashboard
 * column setting.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Appearance {

	const META = 'advdw_admin_theme';

	public static function init() {
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		if ( ! ADVDW_Settings::enabled( 'dark_mode' ) ) {
			return;
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_dark' ), 99 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'admin_post_advdw_theme', array( __CLASS__, 'handle_switch' ) );
		add_action( 'personal_options', array( __CLASS__, 'profile_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile' ) );
	}

	/** @return string light, dark or system. Light unless the person chose otherwise. */
	public static function mode( $user_id = 0 ) {
		$mode = get_user_meta( $user_id ? $user_id : get_current_user_id(), self::META, true );
		return in_array( $mode, array( 'dark', 'system' ), true ) ? $mode : 'light';
	}

	public static function body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && 'dashboard' === $screen->id ) {
			$columns  = ADVDW_Settings::get( 'dashboard_columns' );
			$classes .= ' advdw-cols-' . ( 'auto' === $columns ? 'auto' : (int) $columns );
		}
		if ( ADVDW_Settings::enabled( 'dark_mode' ) ) {
			$classes .= ' advdw-theme-' . self::mode();
		}
		return $classes;
	}

	public static function enqueue_dark() {
		$mode   = self::mode();
		$screen = get_current_screen();
		// The block editor has its own look, which this stylesheet doesn't cover.
		if ( 'light' === $mode || ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) ) {
			return;
		}
		$file = 'assets/css/dark.css';
		wp_enqueue_style( 'advdw-dark', add_query_arg( 'advdw', ADVDW_VERSION . '.' . (int) @filemtime( ADVDW_DIR . $file ), ADVDW_URL . $file ), array(), null, 'system' === $mode ? '(prefers-color-scheme: dark)' : 'all' ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, WordPress.PHP.NoSilencedErrors -- Version is in the URL (see ADVDW_Dashboard::asset_url()).
	}

	private static function switch_url( $mode ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'advdw_theme', 'mode' => $mode ), admin_url( 'admin-post.php' ) ), 'advdw_theme' );
	}

	/** @param WP_Admin_Bar $bar Toolbar. */
	public static function admin_bar( $bar ) {
		if ( ! is_admin() || ! is_user_logged_in() ) {
			return;
		}
		$mode  = self::mode();
		$icons = array(
			'light'  => 'dashicons-lightbulb',
			'dark'   => 'dashicons-visibility',
			'system' => 'dashicons-desktop',
		);
		$names = array(
			'light'  => __( 'Light', 'telltale-dashboard-widgets' ),
			'dark'   => __( 'Dark', 'telltale-dashboard-widgets' ),
			'system' => __( 'Match my computer', 'telltale-dashboard-widgets' ),
		);
		$bar->add_node(
			array(
				'id'     => 'advdw-theme',
				'parent' => 'top-secondary',
				'title'  => '<span class="ab-icon dashicons ' . esc_attr( 'dark' === $mode ? 'dashicons-star-filled' : 'dashicons-lightbulb' ) . '" aria-hidden="true" style="top:2px"></span><span class="screen-reader-text">' . esc_html__( 'Light or dark mode', 'telltale-dashboard-widgets' ) . '</span>',
				'href'   => self::switch_url( 'dark' === $mode ? 'light' : 'dark' ),
				'meta'   => array( 'title' => 'dark' === $mode ? __( 'Switch to light mode', 'telltale-dashboard-widgets' ) : __( 'Switch to dark mode', 'telltale-dashboard-widgets' ) ),
			)
		);
		foreach ( $names as $key => $name ) {
			$bar->add_node(
				array(
					'id'     => 'advdw-theme-' . $key,
					'parent' => 'advdw-theme',
					'title'  => ( $mode === $key ? '✓ ' : '' ) . esc_html( $name ),
					'href'   => self::switch_url( $key ),
				)
			);
		}
		unset( $icons );
	}

	public static function handle_switch() {
		check_admin_referer( 'advdw_theme' );
		$mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : 'light';
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), self::META, in_array( $mode, array( 'dark', 'system' ), true ) ? $mode : 'light' );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/** @param WP_User $user Profile being edited. */
	public static function profile_field( $user ) {
		$mode = self::mode( $user->ID );
		?>
		<tr class="advdw-theme-wrap">
			<th scope="row"><?php esc_html_e( 'Light or dark', 'telltale-dashboard-widgets' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Light or dark', 'telltale-dashboard-widgets' ); ?></legend>
					<?php wp_nonce_field( 'advdw_theme_profile', 'advdw_theme_nonce' ); ?>
					<label><input type="radio" name="advdw_admin_theme" value="light" <?php checked( $mode, 'light' ); ?>> <?php esc_html_e( 'Light', 'telltale-dashboard-widgets' ); ?></label><br>
					<label><input type="radio" name="advdw_admin_theme" value="dark" <?php checked( $mode, 'dark' ); ?>> <?php esc_html_e( 'Dark', 'telltale-dashboard-widgets' ); ?></label><br>
					<label><input type="radio" name="advdw_admin_theme" value="system" <?php checked( $mode, 'system' ); ?>> <?php esc_html_e( 'Match my computer', 'telltale-dashboard-widgets' ); ?></label>
				</fieldset>
			</td>
		</tr>
		<?php
	}

	public static function save_profile( $user_id ) {
		if ( ! isset( $_POST['advdw_theme_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['advdw_theme_nonce'] ) ), 'advdw_theme_profile' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$mode = isset( $_POST['advdw_admin_theme'] ) ? sanitize_key( wp_unslash( $_POST['advdw_admin_theme'] ) ) : 'light';
		update_user_meta( $user_id, self::META, in_array( $mode, array( 'dark', 'system' ), true ) ? $mode : 'light' );
	}
}
