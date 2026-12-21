<?php
/**
 * Site tools: a site tag ("Staging"…), maintenance mode, publishing missed
 * scheduled posts, small front-end trims, a revisions limit and database
 * clean-up for the De-bloat widget.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Site {

	const MISSED_CHECK = 'advdw_missed_check';

	public static function init() {
		// Site tag.
		if ( ADVDW_Settings::enabled( 'site_tag' ) ) {
			add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_tag' ), 1 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tag' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_tag' ) );
			add_action( 'wp_footer', array( __CLASS__, 'front_tag' ) );
		}

		// Maintenance mode.
		if ( ADVDW_Settings::enabled( 'maintenance_mode' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maintenance' ), 0 );
			add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_maintenance' ), 2 );
			add_action( 'admin_notices', array( __CLASS__, 'maintenance_notice' ) );
		}

		// Missed scheduled posts.
		if ( ADVDW_Settings::enabled( 'publish_missed' ) ) {
			add_action( 'init', array( __CLASS__, 'publish_missed' ), 20 );
		}

		// Front-end trims.
		if ( ADVDW_Settings::enabled( 'disable_emojis' ) ) {
			add_action( 'init', array( __CLASS__, 'remove_emojis' ) );
		}
		if ( ADVDW_Settings::enabled( 'disable_embeds' ) ) {
			add_action( 'init', array( __CLASS__, 'remove_embeds' ), 9999 );
		}

		// Revisions.
		if ( 'wordpress' !== ADVDW_Settings::get( 'revisions_limit' ) ) {
			add_filter( 'wp_revisions_to_keep', array( __CLASS__, 'revisions_to_keep' ), 100 );
		}
	}

	/* ------------------------------------------------------------------
	 * Site tag
	 * ------------------------------------------------------------------ */

	/**
	 * @return array{text:string,color:string,key:string}|null Null when the tag is off.
	 */
	public static function tag() {
		if ( ! ADVDW_Settings::enabled( 'site_tag' ) ) {
			return null;
		}
		$key = ADVDW_Settings::get( 'site_tag_label' );
		if ( 'auto' === $key ) {
			$env = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
			$key = 'production' === $env ? 'live' : $env;
		}
		$texts  = array(
			'live'        => __( 'Live', 'telltale-dashboard-widgets' ),
			'staging'     => __( 'Staging', 'telltale-dashboard-widgets' ),
			'development' => __( 'Development', 'telltale-dashboard-widgets' ),
			'local'       => __( 'Local', 'telltale-dashboard-widgets' ),
			'testing'     => __( 'Testing', 'telltale-dashboard-widgets' ),
		);
		$colors = array(
			'live'        => '#d63638',
			'staging'     => '#dd6b20',
			'development' => '#2271b1',
			'local'       => '#2271b1',
			'testing'     => '#8c5fd6',
			'custom'      => '#3c434a',
		);
		$text  = 'custom' === $key ? trim( (string) ADVDW_Settings::get( 'site_tag_text' ) ) : ( isset( $texts[ $key ] ) ? $texts[ $key ] : ucfirst( $key ) );
		$color = ADVDW_Settings::get( 'site_tag_color' );
		if ( ! $color ) {
			$color = isset( $colors[ $key ] ) ? $colors[ $key ] : '#3c434a';
		}
		if ( '' === $text ) {
			return null;
		}
		return array(
			'text'  => $text,
			'color' => $color,
			'key'   => $key,
		);
	}

	/** Black or white text, whichever reads better on the tag colour. */
	private static function text_color( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 160 ? '#1d2327' : '#ffffff';
	}

	/** @param WP_Admin_Bar $bar Toolbar. */
	public static function admin_bar_tag( $bar ) {
		$tag = self::tag();
		if ( ! $tag || ! is_user_logged_in() ) {
			return;
		}
		$bar->add_node(
			array(
				// No parent: the toolbar puts it in the main group, which may not exist
				// yet this early (naming it as parent would drop the node on the front end).
				'id'     => 'advdw-site-tag',
				'title'  => '<span class="advdw-tag-pill">' . esc_html( $tag['text'] ) . '</span>',
				'href'   => current_user_can( 'manage_options' ) ? ADVDW_Settings::url( 'site' ) : false,
				'meta'   => array( 'title' => __( 'Site tag (Telltale Widgets)', 'telltale-dashboard-widgets' ) ),
			)
		);
	}

	private static function shows_front_tag() {
		$where = ADVDW_Settings::get( 'site_tag_front' );
		if ( 'none' === $where || is_admin() ) {
			return false;
		}
		return 'everyone' === ADVDW_Settings::get( 'site_tag_front_who' ) || is_user_logged_in();
	}

	public static function enqueue_tag() {
		$tag = self::tag();
		if ( ! $tag ) {
			return;
		}
		$color = $tag['color'];
		$ink   = self::text_color( $color );
		$css   = '#wpadminbar #wp-admin-bar-advdw-site-tag .advdw-tag-pill{display:inline-block;padding:0 9px;border-radius:3px;background:' . $color . ';color:' . $ink . ';font-weight:600;line-height:22px;margin-top:5px;letter-spacing:.02em}'
			. '#wpadminbar #wp-admin-bar-advdw-site-tag > .ab-item{padding:0 6px}';
		if ( ADVDW_Settings::enabled( 'site_tag_adminbar' ) ) {
			$css .= '#wpadminbar{background:' . $color . ';box-shadow:inset 0 -3px 0 rgba(0,0,0,.18)}#wpadminbar .ab-item,#wpadminbar a.ab-item,#wpadminbar>#wp-toolbar span.ab-label,#wpadminbar #adminbarsearch:before,#wpadminbar .ab-icon:before,#wpadminbar .ab-item:before{color:' . $ink . '}'
				. '#wpadminbar #wp-admin-bar-advdw-site-tag .advdw-tag-pill{background:rgba(0,0,0,.25);color:#fff}';
		}
		if ( self::shows_front_tag() ) {
			$css .= self::front_css( ADVDW_Settings::get( 'site_tag_front' ), $color, $ink );
		}
		if ( is_admin_bar_showing() || self::shows_front_tag() ) {
			wp_register_style( 'advdw-site-tag', false, array(), ADVDW_VERSION );
			wp_enqueue_style( 'advdw-site-tag' );
			wp_add_inline_style( 'advdw-site-tag', $css );
		}
	}

	private static function front_css( $where, $color, $ink ) {
		$base = '.advdw-site-tag{position:fixed;z-index:999999;font:600 13px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;letter-spacing:.03em;background:' . $color . ';color:' . $ink . ';pointer-events:none;text-transform:uppercase}';
		switch ( $where ) {
			case 'frame':
				return $base . '.advdw-site-tag-frame{inset:0;background:none;box-shadow:inset 0 0 0 5px ' . $color . '}.advdw-site-tag-frame span{position:absolute;left:50%;bottom:0;transform:translateX(-50%);padding:2px 14px;border-radius:6px 6px 0 0;background:' . $color . '}';
			case 'banner':
				return $base . '.advdw-site-tag-banner{left:0;right:0;bottom:0;padding:6px 12px;text-align:center;box-shadow:0 -2px 8px rgba(0,0,0,.15)}body{padding-bottom:32px}';
			case 'ribbon':
				return $base . '.advdw-site-tag-ribbon{top:0;right:0;width:180px;height:180px;overflow:hidden;background:none}.admin-bar .advdw-site-tag-ribbon{top:32px}.advdw-site-tag-ribbon span{position:absolute;top:38px;right:-50px;width:240px;padding:6px 0;text-align:center;transform:rotate(45deg);background:' . $color . ';box-shadow:0 2px 6px rgba(0,0,0,.2)}';
			case 'circle':
				return $base . '.advdw-site-tag-circle{right:18px;bottom:18px;display:flex;align-items:center;justify-content:center;width:68px;height:68px;padding:6px;border-radius:50%;text-align:center;font-size:11px;box-shadow:0 4px 14px rgba(0,0,0,.25);overflow-wrap:anywhere}';
		}
		return '';
	}

	public static function front_tag() {
		$tag = self::tag();
		if ( ! $tag || ! self::shows_front_tag() ) {
			return;
		}
		$where = ADVDW_Settings::get( 'site_tag_front' );
		printf( '<div class="advdw-site-tag advdw-site-tag-%1$s" aria-hidden="true"><span>%2$s</span></div>', esc_attr( $where ), esc_html( $tag['text'] ) );
	}

	/* ------------------------------------------------------------------
	 * Maintenance mode
	 * ------------------------------------------------------------------ */

	public static function can_bypass() {
		if ( 'loggedin' === ADVDW_Settings::get( 'maintenance_bypass' ) ) {
			return is_user_logged_in();
		}
		return current_user_can( 'manage_options' );
	}

	public static function maintenance() {
		if ( self::can_bypass() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) || is_robots() || is_favicon() ) {
			return;
		}
		$heading = trim( (string) ADVDW_Settings::get( 'maintenance_heading' ) );
		$message = trim( (string) ADVDW_Settings::get( 'maintenance_message' ) );
		$heading = '' !== $heading ? $heading : __( 'We\'ll be back soon', 'telltale-dashboard-widgets' );
		$message = '' !== $message ? $message : __( 'We\'re doing some maintenance. Please check back shortly.', 'telltale-dashboard-widgets' );
		$name    = get_bloginfo( 'name' );

		status_header( 503 );
		nocache_headers();
		header( 'Retry-After: 3600' );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $heading . ( $name ? ' · ' . $name : '' ) ); ?></title>
<style>
	html,body{height:100%;margin:0}
	body{display:flex;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;background:linear-gradient(160deg,#f6f7f7,#e9eef3);color:#1d2327;font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif}
	main{max-width:520px;text-align:center}
	.mark{width:56px;height:56px;margin:0 auto 20px;border-radius:50%;background:#fff;box-shadow:0 6px 20px rgba(0,0,0,.08);display:flex;align-items:center;justify-content:center}
	.mark svg{width:28px;height:28px}
	h1{margin:0 0 10px;font-size:28px;line-height:1.25;font-weight:600}
	p{margin:0;color:#50575e;white-space:pre-line}
	.site{margin-top:28px;font-size:13px;color:#8c8f94}
	@media (prefers-color-scheme:dark){body{background:#1d2327;color:#f0f0f1}p{color:#c3c4c7}.mark{background:#2c3338}}
</style>
</head>
<body>
<main>
	<div class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#2271b1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg></div>
	<h1><?php echo esc_html( $heading ); ?></h1>
	<p><?php echo esc_html( $message ); ?></p>
	<?php if ( $name ) : ?>
		<p class="site"><?php echo esc_html( $name ); ?></p>
	<?php endif; ?>
</main>
</body>
</html>
		<?php
		exit;
	}

	/** @param WP_Admin_Bar $bar Toolbar. */
	public static function admin_bar_maintenance( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'     => 'advdw-maintenance',
				'parent' => 'top-secondary',
				'title'  => '<span class="ab-icon dashicons dashicons-hammer" aria-hidden="true" style="top:2px"></span><span class="ab-label">' . esc_html__( 'Maintenance mode', 'telltale-dashboard-widgets' ) . '</span>',
				'href'   => ADVDW_Settings::url( 'site' ),
				'meta'   => array( 'title' => __( 'Visitors see the maintenance page. Click to change.', 'telltale-dashboard-widgets' ) ),
			)
		);
	}

	public static function maintenance_notice() {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ! in_array( $screen->id, array( 'dashboard', 'settings_page_' . ADVDW_Settings::PAGE ), true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Maintenance mode is on.', 'telltale-dashboard-widgets' ),
			esc_html__( 'Visitors see the maintenance page instead of the site.', 'telltale-dashboard-widgets' ),
			esc_url( ADVDW_Settings::url( 'site' ) ),
			esc_html__( 'Turn it off', 'telltale-dashboard-widgets' )
		);
	}

	/* ------------------------------------------------------------------
	 * Missed scheduled posts
	 * ------------------------------------------------------------------ */

	/**
	 * Publishes posts whose scheduled time has passed. Runs at most every
	 * five minutes, and publishes up to 20 at a time.
	 */
	public static function publish_missed() {
		// An autoloaded timestamp, so the check costs nothing between runs.
		if ( (int) get_option( self::MISSED_CHECK, 0 ) > time() ) {
			return;
		}
		update_option( self::MISSED_CHECK, time() + 5 * MINUTE_IN_SECONDS, true );
		foreach ( self::missed_posts() as $post_id ) {
			wp_publish_post( $post_id );
		}
	}

	/** @return int[] Scheduled posts more than a minute late. */
	public static function missed_posts( $limit = 20 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A narrow indexed lookup, run at most every 5 minutes.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'future' AND post_date_gmt < %s ORDER BY post_date_gmt LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ), $limit ) ) );
	}

	/* ------------------------------------------------------------------
	 * Front-end trims
	 * ------------------------------------------------------------------ */

	public static function remove_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter(
			'wp_resource_hints',
			function ( $urls, $relation ) {
				if ( 'dns-prefetch' !== $relation ) {
					return $urls;
				}
				return array_filter(
					$urls,
					function ( $url ) {
						return false === strpos( is_array( $url ) ? (string) ( isset( $url['href'] ) ? $url['href'] : '' ) : (string) $url, '/images/core/emoji/' );
					}
				);
			},
			10,
			2
		);
		add_filter(
			'tiny_mce_plugins',
			function ( $plugins ) {
				return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : $plugins;
			}
		);
	}

	/**
	 * Stops other sites embedding this site's posts. Embedding YouTube and
	 * other sites in this site's own posts keeps working.
	 */
	public static function remove_embeds() {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		add_filter( 'embed_oembed_discover', '__return_false' );
		add_action(
			'wp_footer',
			function () {
				wp_dequeue_script( 'wp-embed' );
			}
		);
	}

	/* ------------------------------------------------------------------
	 * Revisions and database clean-up
	 * ------------------------------------------------------------------ */

	public static function revisions_to_keep() {
		return (int) ADVDW_Settings::get( 'revisions_limit' );
	}

	/**
	 * Counts for the De-bloat widget's Database section.
	 *
	 * @return array{revisions:int,extra_revisions:int,auto_drafts:int,trashed:int,transients:int}
	 */
	public static function db_counts() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts only; no WP API counts these across post types.
		$revisions   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		$auto_drafts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		$trashed     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" );
		$transients  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
		// phpcs:enable
		return array(
			'revisions'       => $revisions,
			'extra_revisions' => count( self::extra_revision_ids( 5000 ) ),
			'auto_drafts'     => $auto_drafts,
			'trashed'         => $trashed,
			'transients'      => $transients,
			'keep'            => self::keep_limit(),
		);
	}

	/** @return int Revisions to keep per post when cleaning (the setting, or 5 if WordPress keeps them all). */
	public static function keep_limit() {
		$limit = ADVDW_Settings::get( 'revisions_limit' );
		return 'wordpress' === $limit ? 5 : (int) $limit;
	}

	/**
	 * Revisions beyond the most recent N for each post.
	 *
	 * @param int $max Most IDs to return.
	 * @return int[]
	 */
	private static function extra_revision_ids( $max = 200 ) {
		global $wpdb;
		$keep = self::keep_limit();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only.
		$rows  = $wpdb->get_results( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_name NOT LIKE '%autosave%' ORDER BY post_parent, post_date DESC, ID DESC LIMIT 50000" );
		$seen  = array();
		$extra = array();
		foreach ( (array) $rows as $row ) {
			$parent          = (int) $row->post_parent;
			$seen[ $parent ] = isset( $seen[ $parent ] ) ? $seen[ $parent ] + 1 : 1;
			if ( $seen[ $parent ] > $keep ) {
				$extra[] = (int) $row->ID;
				if ( count( $extra ) >= $max ) {
					break;
				}
			}
		}
		return $extra;
	}

	/**
	 * Runs one clean-up, in batches so big sites don't time out.
	 *
	 * @param string $what revisions, auto_drafts, trashed or transients.
	 * @return array{done:int,more:bool}|WP_Error
	 */
	public static function clean( $what ) {
		global $wpdb;
		$done = 0;
		$more = false;
		switch ( $what ) {
			case 'revisions':
				$ids = self::extra_revision_ids( 201 );
				$more = count( $ids ) > 200;
				foreach ( array_slice( $ids, 0, 200 ) as $id ) {
					if ( wp_delete_post_revision( $id ) ) {
						++$done;
					}
				}
				break;
			case 'auto_drafts':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only.
				$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date_gmt < %s LIMIT 201", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
				$more = count( $ids ) > 200;
				foreach ( array_slice( $ids, 0, 200 ) as $id ) {
					if ( wp_delete_post( (int) $id, true ) ) {
						++$done;
					}
				}
				break;
			case 'trashed':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only.
				$ids  = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' LIMIT 101" );
				$more = count( $ids ) > 100;
				foreach ( array_slice( $ids, 0, 100 ) as $id ) {
					if ( wp_delete_post( (int) $id, true ) ) {
						++$done;
					}
				}
				break;
			case 'transients':
				$before = self::db_counts()['transients'];
				delete_expired_transients( true );
				$done = max( 0, $before - self::db_counts()['transients'] );
				break;
			default:
				return new WP_Error( 'invalid', __( 'Invalid request.', 'telltale-dashboard-widgets' ) );
		}
		return array(
			'done' => $done,
			'more' => $more,
		);
	}

	/** Whether the De-bloat widget's Database section has anything worth cleaning. */
	public static function db_has_work( $counts = null ) {
		$counts = $counts ? $counts : self::db_counts();
		return $counts['extra_revisions'] >= 50 || $counts['auto_drafts'] > 0 || $counts['trashed'] > 0 || $counts['transients'] >= 25;
	}
}
