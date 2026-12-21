<?php
/**
 * Dashboard notes: short coloured notes, shared with everyone who can see
 * the widget or kept private. Written in Markdown; "- [ ]" lines become checkboxes.
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_Notes {

	const OPTION = 'advdw_notes';
	const LIMIT  = 100;

	/** @return array colour key => [ label, background, edge ] */
	public static function colors() {
		return array(
			'yellow' => array( __( 'Yellow', 'telltale-dashboard-widgets' ), '#fff8d6', '#e9c46a' ),
			'green'  => array( __( 'Green', 'telltale-dashboard-widgets' ), '#e3f6e8', '#7bc496' ),
			'blue'   => array( __( 'Blue', 'telltale-dashboard-widgets' ), '#e4effa', '#78a9dc' ),
			'pink'   => array( __( 'Pink', 'telltale-dashboard-widgets' ), '#fce8ef', '#e595b1' ),
			'purple' => array( __( 'Purple', 'telltale-dashboard-widgets' ), '#efe8fb', '#a98bdc' ),
			'grey'   => array( __( 'Grey', 'telltale-dashboard-widgets' ), '#f0f0f1', '#a7aaad' ),
		);
	}

	public static function init() {
		foreach ( array( 'save', 'delete', 'toggle' ) as $action ) {
			add_action( 'wp_ajax_advdw_note_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/** Whether the current user can see the Notes widget. */
	public static function can_view() {
		return current_user_can( advdw_capability() ) || in_array( 'advdw_notes', ADVDW_Settings::shared_widgets_for_current(), true );
	}

	/** @return array All notes, newest first. */
	private static function all() {
		$notes = get_option( self::OPTION, array() );
		return is_array( $notes ) ? $notes : array();
	}

	/** @return array The notes the current user can see. */
	public static function visible() {
		$me = get_current_user_id();
		return array_values(
			array_filter(
				self::all(),
				function ( $note ) use ( $me ) {
					return empty( $note['private'] ) || (int) $note['author'] === $me;
				}
			)
		);
	}

	private static function can_edit( $note ) {
		return (int) $note['author'] === get_current_user_id() || ( empty( $note['private'] ) && current_user_can( 'manage_options' ) );
	}

	/* ------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	private static function verify() {
		check_ajax_referer( 'advdw_action' );
		if ( ! self::can_view() ) {
			wp_send_json_error( array( 'errorMessage' => __( 'Sorry, you are not allowed to do that.', 'telltale-dashboard-widgets' ) ), 403 );
		}
	}

	private static function respond() {
		ob_start();
		self::render_body();
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	private static function find( $notes, $id ) {
		foreach ( $notes as $i => $note ) {
			if ( $note['id'] === $id ) {
				return $i;
			}
		}
		return -1;
	}

	public static function ajax_save() {
		self::verify();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in verify().
		$id      = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$text    = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$color   = isset( $_POST['color'] ) ? sanitize_key( wp_unslash( $_POST['color'] ) ) : 'yellow';
		$private = ! empty( $_POST['private'] );
		// phpcs:enable
		$text = mb_substr( trim( $text ), 0, 5000 );
		if ( '' === $text ) {
			wp_send_json_error( array( 'errorMessage' => __( 'Write something first.', 'telltale-dashboard-widgets' ) ) );
		}
		$color = isset( self::colors()[ $color ] ) ? $color : 'yellow';
		$notes = self::all();
		$index = $id ? self::find( $notes, $id ) : -1;
		if ( $index >= 0 ) {
			if ( ! self::can_edit( $notes[ $index ] ) ) {
				wp_send_json_error( array( 'errorMessage' => __( 'Only the person who wrote this note, or an administrator, can change it.', 'telltale-dashboard-widgets' ) ), 403 );
			}
			$notes[ $index ] = array_merge(
				$notes[ $index ],
				array(
					'text'    => $text,
					'color'   => $color,
					'private' => $private && (int) $notes[ $index ]['author'] === get_current_user_id(),
					'updated' => time(),
				)
			);
		} else {
			array_unshift(
				$notes,
				array(
					'id'      => strtolower( wp_generate_password( 10, false ) ),
					'text'    => $text,
					'color'   => $color,
					'private' => $private,
					'author'  => get_current_user_id(),
					'created' => time(),
					'updated' => time(),
				)
			);
			$notes = array_slice( $notes, 0, self::LIMIT );
		}
		update_option( self::OPTION, $notes, false );
		self::respond();
	}

	public static function ajax_delete() {
		self::verify();
		$id    = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in verify().
		$notes = self::all();
		$index = self::find( $notes, $id );
		if ( $index >= 0 ) {
			if ( ! self::can_edit( $notes[ $index ] ) ) {
				wp_send_json_error( array( 'errorMessage' => __( 'Only the person who wrote this note, or an administrator, can delete it.', 'telltale-dashboard-widgets' ) ), 403 );
			}
			array_splice( $notes, $index, 1 );
			update_option( self::OPTION, $notes, false );
		}
		self::respond();
	}

	/** Ticks or unticks one checklist line. Anyone who can see a shared note can tick it. */
	public static function ajax_toggle() {
		self::verify();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in verify().
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$line = isset( $_POST['line'] ) ? absint( $_POST['line'] ) : -1;
		// phpcs:enable
		$notes = self::all();
		$index = self::find( $notes, $id );
		if ( $index >= 0 && ( empty( $notes[ $index ]['private'] ) || (int) $notes[ $index ]['author'] === get_current_user_id() ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', $notes[ $index ]['text'] );
			if ( isset( $lines[ $line ] ) && preg_match( ADVDW_Markdown::task_pattern(), $lines[ $line ], $m ) ) {
				$lines[ $line ]           = $m[1] . ( ' ' === $m[2] ? '[x]' : '[ ]' ) . substr( $lines[ $line ], strlen( $m[0] ) );
				$notes[ $index ]['text']  = implode( "\n", $lines );
				update_option( self::OPTION, $notes, false );
			}
		}
		self::respond();
	}

	/* ------------------------------------------------------------------
	 * Widget
	 * ------------------------------------------------------------------ */

	public static function render_widget() {
		?>
		<div class="advdw-widget advdw-notes">
			<div class="advdw-notes-message" role="status" aria-live="polite"></div>
			<div id="advdw-notes-body"><?php self::render_body(); ?></div>
			<template id="advdw-note-editor">
				<form class="advdw-note-editor">
					<label class="screen-reader-text" for="advdw-note-text"><?php esc_html_e( 'Note', 'telltale-dashboard-widgets' ); ?></label>
					<textarea id="advdw-note-text" name="text" rows="4" maxlength="5000" placeholder="<?php esc_attr_e( "Write a note…\nMarkdown works: **bold**, # headings, - lists, [links](https://…)\n- [ ] makes a checklist", 'telltale-dashboard-widgets' ); ?>"></textarea>
					<div class="advdw-note-editor-bar">
						<fieldset class="advdw-note-colors">
							<legend class="screen-reader-text"><?php esc_html_e( 'Colour', 'telltale-dashboard-widgets' ); ?></legend>
							<?php foreach ( self::colors() as $key => $color ) : ?>
								<label class="advdw-note-swatch" style="--swatch:<?php echo esc_attr( $color[1] ); ?>;--swatch-edge:<?php echo esc_attr( $color[2] ); ?>" title="<?php echo esc_attr( $color[0] ); ?>">
									<input type="radio" name="color" value="<?php echo esc_attr( $key ); ?>">
									<span class="screen-reader-text"><?php echo esc_html( $color[0] ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<label class="advdw-note-private"><input type="checkbox" name="private" value="1"> <?php esc_html_e( 'Only me', 'telltale-dashboard-widgets' ); ?></label>
						<span class="advdw-note-editor-actions">
							<button type="button" class="button-link advdw-note-cancel"><?php esc_html_e( 'Cancel', 'telltale-dashboard-widgets' ); ?></button>
							<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Save', 'telltale-dashboard-widgets' ); ?></button>
						</span>
					</div>
				</form>
			</template>
		</div>
		<?php
	}

	/**
	 * Note text as HTML, from Markdown. Task list lines become checkboxes.
	 *
	 * @param array $note Note.
	 * @return string
	 */
	private static function note_html( $note ) {
		return ADVDW_Markdown::render( $note['text'] );
	}

	public static function render_body() {
		$notes  = self::visible();
		$colors = self::colors();
		$allow  = ADVDW_Markdown::allowed();
		?>
		<div class="advdw-notes-toolbar">
			<button type="button" class="button button-small advdw-note-add"><?php ADVDW_Icons::render( 'dashicons-plus-alt2' ); ?> <?php esc_html_e( 'Add note', 'telltale-dashboard-widgets' ); ?></button>
		</div>
		<?php if ( ! $notes ) : ?>
			<p class="advdw-notes-empty advdw-item-meta"><?php esc_html_e( 'Notes for whoever looks after this site next: logins kept elsewhere, things to check, jobs to do.', 'telltale-dashboard-widgets' ); ?></p>
		<?php endif; ?>
		<div class="advdw-notes-grid">
			<?php foreach ( $notes as $note ) : ?>
				<?php
				$color  = isset( $colors[ $note['color'] ] ) ? $colors[ $note['color'] ] : $colors['yellow'];
				$author = get_userdata( (int) $note['author'] );
				$edit   = self::can_edit( $note );
				?>
				<article class="advdw-note" data-id="<?php echo esc_attr( $note['id'] ); ?>" data-color="<?php echo esc_attr( $note['color'] ); ?>" data-private="<?php echo empty( $note['private'] ) ? '0' : '1'; ?>" style="--note:<?php echo esc_attr( $color[1] ); ?>;--note-edge:<?php echo esc_attr( $color[2] ); ?>">
					<div class="advdw-note-text"><?php echo wp_kses( self::note_html( $note ), $allow ); ?></div>
					<textarea class="advdw-note-source" hidden><?php echo esc_textarea( $note['text'] ); ?></textarea>
					<footer class="advdw-note-meta">
						<span>
							<?php if ( ! empty( $note['private'] ) ) : ?>
								<?php ADVDW_Icons::render( 'dashicons-lock' ); ?>
							<?php endif; ?>
							<?php
							/* translators: 1: author name, 2: human time diff */
							echo esc_html( sprintf( __( '%1$s · %2$s ago', 'telltale-dashboard-widgets' ), $author ? $author->display_name : __( 'Someone', 'telltale-dashboard-widgets' ), human_time_diff( (int) $note['updated'] ) ) );
							?>
						</span>
						<?php if ( $edit ) : ?>
							<span class="advdw-note-actions">
								<button type="button" class="advdw-note-edit" aria-label="<?php esc_attr_e( 'Edit note', 'telltale-dashboard-widgets' ); ?>"><?php ADVDW_Icons::render( 'dashicons-edit' ); ?></button>
								<button type="button" class="advdw-note-delete" aria-label="<?php esc_attr_e( 'Delete note', 'telltale-dashboard-widgets' ); ?>"><?php ADVDW_Icons::render( 'dashicons-trash' ); ?></button>
							</span>
						<?php endif; ?>
					</footer>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
