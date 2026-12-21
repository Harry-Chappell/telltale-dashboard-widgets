<?php
/**
 * Icons.
 *
 * WordPress 7.2+ ships line icons that replace Dashicons in the admin, and
 * maps each Dashicon it replaces to one of them. The plugin's markup names
 * Dashicons; on those versions this swaps in the same line icon the admin
 * menu uses, and older versions keep the Dashicons font.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Icons {

	/**
	 * Line icons for Dashicons that WordPress doesn't map itself.
	 */
	const EXTRA = array(
		'dashicons-heart'          => 'shield',
		'dashicons-performance'    => 'tool',
		'dashicons-visibility'     => 'search',
		'dashicons-hidden'         => 'search',
		'dashicons-code-standards' => 'code',
		'dashicons-media-text'     => 'file',
		'dashicons-media-document' => 'file',
		'dashicons-format-video'   => 'capture-video',
		'dashicons-editor-unlink'  => 'link',
		'dashicons-id'             => 'people',
		'dashicons-portfolio'      => 'folder',
	);

	/**
	 * Status icons (ticks, crosses, warnings) stay as solid Dashicons: they
	 * read better at small sizes than outlines.
	 */
	const SOLID = array( 'dashicons-yes', 'dashicons-yes-alt', 'dashicons-no', 'dashicons-dismiss', 'dashicons-warning' );

	/**
	 * Icons drawn in CSS (widget titles, chevrons, spinners), exposed as
	 * --advdw-icon-{name} custom properties: name => Dashicon.
	 */
	const CSS_ICONS = array(
		'dashboard'    => 'dashicons-dashboard',
		'plugins'      => 'dashicons-admin-plugins',
		'appearance'   => 'dashicons-admin-appearance',
		'content'      => 'dashicons-admin-page',
		'server'       => 'dashicons-database',
		'debug'        => 'dashicons-editor-code',
		'email'        => 'dashicons-email-alt',
		'health'       => 'dashicons-heart',
		'notices'      => 'dashicons-megaphone',
		'debloat'      => 'dashicons-performance',
		'security'     => 'dashicons-shield',
		'notes'        => 'dashicons-edit',
		'activity'     => 'dashicons-backup',
		'update'       => 'dashicons-update',
		'chevron-down' => 'dashicons-arrow-down',
		'chevron-up'   => 'dashicons-arrow-up',
	);

	public static function init() {
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Whether this WordPress has line icons that replace Dashicons.
	 *
	 * @return bool
	 */
	public static function supported() {
		static $supported = null;
		if ( null === $supported ) {
			$supported = function_exists( 'wp_get_icon' )
				&& class_exists( 'WP_Icons_Registry' )
				&& method_exists( 'WP_Icons_Registry', 'get_admin_icon_name_for_dashicon' );
		}
		return $supported;
	}

	/**
	 * Switches the CSS-drawn icons to line icons, only when every one of
	 * them is available (a missing mask would show as a solid square).
	 *
	 * @param string $classes Admin body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return '' !== self::css_variables() ? $classes . ' advdw-line-icons' : $classes;
	}

	/**
	 * The registered line icon for a Dashicon, if there is one.
	 *
	 * @param string $dashicon Dashicon class, e.g. dashicons-update.
	 * @return string|null Icon name, e.g. core-admin/update.
	 */
	public static function line_name( $dashicon ) {
		if ( ! self::supported() || in_array( $dashicon, self::SOLID, true ) ) {
			return null;
		}
		$registry = WP_Icons_Registry::get_instance();
		$names    = array( $registry->get_admin_icon_name_for_dashicon( $dashicon ) );
		if ( isset( self::EXTRA[ $dashicon ] ) ) {
			$names[] = 'core-admin/' . self::EXTRA[ $dashicon ];
			$names[] = 'core/' . self::EXTRA[ $dashicon ];
		}
		foreach ( $names as $name ) {
			if ( $name && $registry->is_registered( $name ) ) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Icon markup: the line icon as inline SVG where WordPress has one,
	 * otherwise a Dashicons span. Both carry the "dashicons" class so the
	 * same sizing and colour rules apply.
	 *
	 * @param string $dashicon Dashicon class, e.g. dashicons-update.
	 * @param string $classes  Extra classes.
	 * @return string
	 */
	public static function get( $dashicon, $classes = '' ) {
		$dashicon = sanitize_html_class( $dashicon );
		$classes  = trim( 'dashicons ' . $dashicon . ' ' . $classes );
		$name     = self::line_name( $dashicon );
		if ( $name ) {
			$svg = self::svg( $name, $classes . ' advdw-line-icon' );
			if ( '' !== $svg ) {
				return $svg;
			}
		}
		return '<span class="' . esc_attr( $classes ) . '" aria-hidden="true"></span>';
	}

	/**
	 * Echoes an icon.
	 *
	 * @param string $dashicon Dashicon class.
	 * @param string $classes  Extra classes.
	 */
	public static function render( $dashicon, $classes = '' ) {
		echo wp_kses( self::get( $dashicon, $classes ), self::allowed() );
	}

	/**
	 * A registered icon as inline SVG, with core's style="fill: none" moved
	 * to an attribute so it survives wp_kses().
	 *
	 * @param string $name    Icon name.
	 * @param string $classes Classes.
	 * @return string
	 */
	private static function svg( $name, $classes ) {
		$svg = wp_get_icon(
			$name,
			array(
				'size'  => '',
				'class' => $classes,
			)
		);
		if ( '' === $svg || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $svg;
		}
		$tags = new WP_HTML_Tag_Processor( $svg );
		if ( $tags->next_tag( 'svg' ) ) {
			$style = $tags->get_attribute( 'style' );
			if ( is_string( $style ) && preg_match( '/fill\s*:\s*none/i', $style ) ) {
				$tags->remove_attribute( 'style' );
				$tags->set_attribute( 'fill', 'none' );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * The plugin's own mark, for the welcome banner.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function logo( $classes = '' ) {
		return '<svg class="' . esc_attr( $classes ) . '" viewBox="0 0 526 369" fill="currentColor" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">'
			. '<rect x="252" y="6" width="25" height="76" rx="12.5"/>'
			. '<rect opacity="0.35" x="451.176" y="88.5015" width="76" height="25" rx="12.5" transform="rotate(135 451.176 88.5015)"/>'
			. '<rect opacity="0.35" x="440" y="245" width="76" height="25" rx="12.5"/>'
			. '<rect x="13" y="245" width="76" height="25" rx="12.5"/>'
			. '<rect x="131.564" y="142.242" width="76" height="25" rx="12.5" transform="rotate(-135 131.564 142.242)"/>'
			. '<path d="M338.658 129.824C347.218 119.302 363.518 130.569 356.7 142.294L246.39 332H174.189L338.658 129.824Z"/>'
			. '<path d="M264 0C406.489 0 522 115.511 522 258C522 287.781 516.953 316.384 507.669 343H481.009C491.332 316.665 497 287.995 497 258C497 129.318 392.682 25 264 25C135.318 25 31 129.318 31 258C31 287.995 36.6683 316.665 46.9912 343H20.3311C11.0473 316.384 6 287.781 6 258C6 115.511 121.511 0 264 0Z"/>'
			. '<rect y="343" width="526" height="26" rx="13"/>'
			. '</svg>';
	}

	/**
	 * CSS custom properties holding the line icons drawn in CSS, as mask
	 * images. Empty unless WordPress has a line icon for every one of them.
	 *
	 * @return string
	 */
	public static function css_variables() {
		static $css = null;
		if ( null !== $css ) {
			return $css;
		}
		$css = '';
		if ( ! self::supported() ) {
			return $css;
		}
		$registry = WP_Icons_Registry::get_instance();
		$vars     = array();
		foreach ( self::CSS_ICONS as $key => $dashicon ) {
			$name = self::line_name( $dashicon );
			$icon = $name ? $registry->get_registered_icon( $name ) : null;
			if ( empty( $icon['content'] ) ) {
				return $css;
			}
			$svg    = preg_replace( '/\s+/', ' ', trim( $icon['content'] ) );
			$vars[] = '--advdw-icon-' . $key . ':url("data:image/svg+xml,' . rawurlencode( $svg ) . '");';
		}
		$css = 'body.advdw-line-icons{' . implode( '', $vars ) . '}';
		return $css;
	}

	/**
	 * Tags and attributes icon markup may use, for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed() {
		$paint = array(
			'class'           => true,
			'fill'            => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
			'opacity'         => true,
		);
		return array(
			'span'   => array(
				'class'       => true,
				'aria-hidden' => true,
			),
			'svg'    => $paint + array(
				'xmlns'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'role'        => true,
				'aria-label'  => true,
			),
			'g'      => $paint,
			'path'   => $paint + array( 'd' => true ),
			'circle' => $paint + array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'   => $paint + array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
		);
	}
}
