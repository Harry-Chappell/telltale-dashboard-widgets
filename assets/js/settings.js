/**
 * Telltale Widgets settings page: options that only matter when another is
 * set appear with it, and the tag colour uses WordPress's colour picker.
 */
( function ( $ ) {
	'use strict';

	var deps = ( window.advdwSettings && window.advdwSettings.dependencies ) || {};

	function field( key ) {
		return document.getElementById( 'advdw_' + key );
	}

	function valueOf( key ) {
		var input = field( key );
		if ( ! input ) {
			return null; // On another tab: treat as met.
		}
		return 'checkbox' === input.type ? input.checked : input.value;
	}

	function met( condition ) {
		var value = valueOf( condition[ 0 ] );
		var want = condition[ 1 ];
		if ( null === value ) {
			return true;
		}
		if ( true === want ) {
			return true === value;
		}
		if ( 'string' === typeof want && '!' === want.charAt( 0 ) ) {
			return value !== want.slice( 1 );
		}
		return value === want;
	}

	function refresh() {
		Object.keys( deps ).forEach( function ( key ) {
			var row = document.querySelector( '.advdw-settings-form tr.advdw-field-' + key );
			if ( row ) {
				row.hidden = ! deps[ key ].every( met );
			}
		} );
	}

	$( function () {
		$( '.advdw-settings-form' ).on( 'change', 'input, select', refresh );
		refresh();
		if ( $.fn.wpColorPicker ) {
			$( '.advdw-settings-form .advdw-color' ).wpColorPicker();
		}
	} );
}( jQuery ) );
