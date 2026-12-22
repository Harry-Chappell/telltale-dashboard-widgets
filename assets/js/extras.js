/**
 * Telltale Widgets 1.2: dashboard columns, notes, security and PageSpeed
 * checks, live server load, database clean-up and the error log switch.
 */
( function ( $ ) {
	'use strict';

	var S = window.advdwData || {};
	var X = window.advdwExtras || { i18n: {} };
	var i18n = X.i18n || {};
	var $doc = $( document );

	function post( action, data ) {
		var deferred = $.Deferred();
		$.ajax( {
			url: S.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: $.extend( { action: action, _ajax_nonce: S.nonce }, data || {} ),
		} )
			.done( function ( response ) {
				if ( response && response.success ) {
					deferred.resolve( response.data || {} );
				} else {
					deferred.reject( ( response && response.data && response.data.errorMessage ) || ( S.i18n && S.i18n.genericError ) || 'Error' );
				}
			} )
			.fail( function ( xhr ) {
				var json = xhr.responseJSON;
				deferred.reject( ( json && json.data && json.data.errorMessage ) || ( S.i18n && S.i18n.genericError ) || 'Error' );
			} );
		return deferred.promise();
	}

	function speak( message ) {
		if ( window.wp && wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( message );
		}
	}

	/* ------------------------------------------------------------------
	 * Dashboard columns
	 *
	 * WordPress floats its four columns, and on narrower screens drops the
	 * third and fourth under the first two whatever their height. Here the
	 * columns go into lanes instead: as many as fit (up to the setting),
	 * each column joining whichever lane is shortest, so the lanes end up
	 * about the same height. Only the layout moves; each widget stays in
	 * its own column, so WordPress saves the same order as before.
	 * ------------------------------------------------------------------ */

	var holder = document.getElementById( 'dashboard-widgets' );
	var laneCount = 0;
	var dragging = false;

	function maxColumns() {
		var setting = String( X.columns || 'auto' );
		return 'auto' === setting ? 4 : Math.max( 1, Math.min( 4, parseInt( setting, 10 ) || 4 ) );
	}

	function containers() {
		return Array.prototype.slice.call( holder.querySelectorAll( '.postbox-container' ) ).filter( function ( el ) {
			return ! el.closest( '.advdw-overview-wide' );
		} ).sort( function ( a, b ) {
			// By column number, however they've been moved around.
			return parseInt( a.id.replace( /\D/g, '' ), 10 ) - parseInt( b.id.replace( /\D/g, '' ), 10 );
		} );
	}

	function isEmpty( container ) {
		return ! container.querySelector( '.postbox:not(.hide-if-js):not(.advdw-no-notices):not([style*="display: none"])' );
	}

	/**
	 * Which lane each column goes in: the first few fill one lane each,
	 * then each remaining column joins the lane with the least in it.
	 * Empty columns stay at the foot of the shortest lane as drop targets.
	 */
	function plan( list, count ) {
		var totals = [];
		var lanesFor = [];
		var i;
		for ( i = 0; i < count; i++ ) {
			totals.push( 0 );
			lanesFor.push( [] );
		}
		var shortest = function () {
			var best = 0;
			for ( var j = 1; j < count; j++ ) {
				if ( totals[ j ] < totals[ best ] ) {
					best = j;
				}
			}
			return best;
		};
		var full = list.filter( function ( c ) {
			return ! isEmpty( c );
		} );
		var heights = full.map( function ( c ) {
			return c.offsetHeight;
		} );
		// Few columns, so try every arrangement and keep the one whose tallest
		// lane is shortest; on a tie, keep columns nearest their own lane.
		var best = null;
		var bestScore = null;
		var choice = full.map( function () {
			return 0;
		} );
		var combos = Math.pow( count, full.length );
		for ( var n = 0; n < combos && full.length <= 8; n++ ) {
			var rest = n;
			var sums = totals.map( function () {
				return 0;
			} );
			var moved = 0;
			var used = [];
			for ( i = 0; i < full.length; i++ ) {
				choice[ i ] = rest % count;
				rest = Math.floor( rest / count );
				sums[ choice[ i ] ] += heights[ i ];
				used[ choice[ i ] ] = true;
				moved += Math.abs( choice[ i ] - Math.min( i, count - 1 ) );
			}
			// Every lane gets something when there's enough to go round.
			var filled = used.filter( Boolean ).length;
			if ( filled < Math.min( count, full.length ) ) {
				continue;
			}
			var score = [ Math.max.apply( null, sums ), moved ];
			if ( ! bestScore || score[ 0 ] < bestScore[ 0 ] - 1 || ( Math.abs( score[ 0 ] - bestScore[ 0 ] ) <= 1 && score[ 1 ] < bestScore[ 1 ] ) ) {
				bestScore = score;
				best = choice.slice();
			}
		}
		full.forEach( function ( container, index ) {
			var lane = best ? best[ index ] : ( index < count ? index : shortest() );
			lanesFor[ lane ].push( container );
			totals[ lane ] += heights[ index ];
		} );
		list.filter( isEmpty ).forEach( function ( container ) {
			lanesFor[ shortest() ].push( container );
		} );
		return lanesFor;
	}

	var lastPlan = '';

	function layout( force ) {
		if ( ! holder || dragging || ! document.body.classList.contains( 'advdw-dashboard' ) ) {
			return;
		}
		var width = holder.clientWidth;
		if ( ! width ) {
			return;
		}
		var count = Math.max( 1, Math.min( maxColumns(), Math.floor( ( width + 16 ) / 380 ) ) );
		if ( ! force && count === laneCount ) {
			return;
		}

		var wrap = holder.querySelector( '.advdw-lanes' );
		var list = containers();
		var lanesFor = plan( list, count );
		var key = count + ':' + lanesFor.map( function ( lane ) {
			return lane.map( function ( c ) {
				return c.id;
			} ).join( ',' );
		} ).join( '|' );
		if ( key === lastPlan && wrap ) {
			return; // Already laid out like this: nothing moves.
		}
		lastPlan = key;
		laneCount = count;

		if ( ! wrap ) {
			wrap = document.createElement( 'div' );
			wrap.className = 'advdw-lanes';
			var first = list[ 0 ];
			if ( first ) {
				first.parentNode.insertBefore( wrap, first );
			} else {
				holder.appendChild( wrap );
			}
		}
		wrap.innerHTML = '';
		lanesFor.forEach( function ( members ) {
			var lane = document.createElement( 'div' );
			lane.className = 'advdw-lane';
			members.forEach( function ( container ) {
				lane.appendChild( container );
			} );
			wrap.appendChild( lane );
		} );
		holder.classList.add( 'advdw-has-lanes' );
	}

	if ( holder && document.body.classList.contains( 'advdw-dashboard' ) ) {
		layout( true );
		// Other plugins' widgets often fill in after the page loads, so check
		// again once things settle, but stop once someone starts using the page.
		var settled = false;
		var settle = function () {
			if ( ! settled ) {
				layout( true );
			}
		};
		$( window ).on( 'load', function () {
			settle();
			setTimeout( settle, 1500 );
			setTimeout( function () {
				settle();
				settled = true;
			}, 4000 );
		} );
		$doc.one( 'click keydown', function () {
			settled = true;
		} );
		var timer;
		$( window ).on( 'resize', function () {
			clearTimeout( timer );
			timer = setTimeout( function () {
				layout( false );
			}, 150 );
		} );
		$doc.on( 'sortstart', '.meta-box-sortables', function () {
			dragging = true;
		} );
		$doc.on( 'sortstop', '.meta-box-sortables', function () {
			dragging = false;
			setTimeout( function () {
				layout( true );
			}, 50 );
		} );
		// Widgets shown or hidden in Screen Options.
		$doc.on( 'click', '.hide-postbox-tog', function () {
			setTimeout( function () {
				layout( true );
			}, 50 );
		} );
	}

	/* ------------------------------------------------------------------
	 * Error logs: switch between the PHP log and debug.log
	 * ------------------------------------------------------------------ */

	$doc.on( 'click', '.advdw-log-tab', function () {
		var $tab = $( this );
		var $widget = $tab.closest( '.advdw-debug' );
		$widget.find( '.advdw-log-tab' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
		$tab.addClass( 'is-active' ).attr( 'aria-selected', 'true' );
		$widget.find( '.advdw-log-panel' ).attr( 'hidden', true );
		$( '#' + $tab.attr( 'aria-controls' ) ).removeAttr( 'hidden' );
	} );

	/* ------------------------------------------------------------------
	 * Notes
	 * ------------------------------------------------------------------ */

	var $notes = $( '.advdw-notes' );

	function notesMessage( text ) {
		$notes.find( '.advdw-notes-message' ).text( text || '' );
	}

	function openEditor( $note ) {
		$notes.find( '.advdw-note-editor' ).remove();
		$notes.find( '.advdw-note.is-editing' ).removeClass( 'is-editing' );
		var template = document.getElementById( 'advdw-note-editor' );
		if ( ! template ) {
			return;
		}
		var $editor = $( template.content.cloneNode( true ) ).find( '.advdw-note-editor' );
		var color = 'yellow';
		if ( $note ) {
			$editor.attr( 'data-id', $note.data( 'id' ) );
			$editor.find( 'textarea' ).val( $note.find( '.advdw-note-source' ).val() );
			color = $note.data( 'color' ) || 'yellow';
			$editor.find( 'input[name=private]' ).prop( 'checked', '1' === String( $note.data( 'private' ) ) );
			$note.addClass( 'is-editing' ).after( $editor );
		} else {
			$notes.find( '.advdw-notes-grid' ).prepend( $editor );
		}
		$editor.find( 'input[name=color][value=' + color + ']' ).prop( 'checked', true );
		$editor.find( 'textarea' ).trigger( 'focus' );
	}

	$doc.on( 'click', '.advdw-note-add', function () {
		openEditor( null );
	} );
	$doc.on( 'click', '.advdw-note-edit', function () {
		openEditor( $( this ).closest( '.advdw-note' ) );
	} );
	$doc.on( 'click', '.advdw-note-cancel', function () {
		$( this ).closest( '.advdw-note-editor' ).remove();
		$notes.find( '.advdw-note.is-editing' ).removeClass( 'is-editing' );
	} );
	$doc.on( 'keydown', '.advdw-note-editor textarea', function ( e ) {
		if ( ( e.metaKey || e.ctrlKey ) && 13 === e.which ) {
			$( this ).closest( 'form' ).trigger( 'submit' );
		} else if ( 27 === e.which ) {
			$( this ).closest( '.advdw-note-editor' ).find( '.advdw-note-cancel' ).trigger( 'click' );
		}
	} );
	$doc.on( 'submit', '.advdw-note-editor', function ( e ) {
		e.preventDefault();
		var $form = $( this );
		var $button = $form.find( 'button[type=submit]' ).prop( 'disabled', true );
		notesMessage( i18n.saving );
		post( 'advdw_note_save', {
			id: $form.attr( 'data-id' ) || '',
			text: $form.find( 'textarea' ).val(),
			color: $form.find( 'input[name=color]:checked' ).val() || 'yellow',
			private: $form.find( 'input[name=private]' ).is( ':checked' ) ? 1 : 0,
		} )
			.done( function ( data ) {
				$( '#advdw-notes-body' ).html( data.html );
				notesMessage( '' );
			} )
			.fail( function ( message ) {
				notesMessage( message );
				$button.prop( 'disabled', false );
			} );
	} );
	$doc.on( 'click', '.advdw-note-delete', function () {
		if ( ! window.confirm( i18n.confirmDeleteNote ) ) { // eslint-disable-line no-alert
			return;
		}
		post( 'advdw_note_delete', { id: $( this ).closest( '.advdw-note' ).data( 'id' ) } )
			.done( function ( data ) {
				$( '#advdw-notes-body' ).html( data.html );
			} )
			.fail( notesMessage );
	} );
	$doc.on( 'change', '.advdw-note-check', function () {
		var $check = $( this );
		$check.closest( 'li' ).toggleClass( 'is-done', $check.is( ':checked' ) );
		post( 'advdw_note_toggle', { id: $check.closest( '.advdw-note' ).data( 'id' ), line: $check.data( 'line' ) } )
			.done( function ( data ) {
				$( '#advdw-notes-body' ).html( data.html );
			} )
			.fail( notesMessage );
	} );

	/* ------------------------------------------------------------------
	 * Security
	 * ------------------------------------------------------------------ */

	function loadSecurity( action, data ) {
		var $body = $( '#advdw-security-body' );
		return post( action, data ).done( function ( response ) {
			// Keep open sections open.
			var open = $body.find( 'details[open]' ).map( function () {
				return $( this ).data( 'advdw-key' );
			} ).get();
			$body.html( response.html );
			open.forEach( function ( key ) {
				$body.find( 'details[data-advdw-key="' + key + '"]' ).attr( 'open', true );
			} );
		} );
	}

	if ( $( '[data-advdw-security-pending]' ).length ) {
		loadSecurity( 'advdw_security', {} );
	}
	$doc.on( 'click', '.advdw-security-refresh', function () {
		$( this ).prop( 'disabled', true ).addClass( 'updating-message' );
		loadSecurity( 'advdw_security', { refresh: 1 } );
	} );
	$doc.on( 'click', '.advdw-security-core', function () {
		var $button = $( this ).prop( 'disabled', true ).text( i18n.checkingFiles );
		loadSecurity( 'advdw_security_core', {} ).fail( function ( message ) {
			$button.prop( 'disabled', false );
			window.alert( message ); // eslint-disable-line no-alert
		} );
	} );

	/* ------------------------------------------------------------------
	 * PageSpeed
	 * ------------------------------------------------------------------ */

	$doc.on( 'click', '.advdw-pagespeed-run', function () {
		var $button = $( this );
		$( '.advdw-pagespeed-run' ).prop( 'disabled', true );
		$button.addClass( 'updating-message' ).text( i18n.testing );
		post( 'advdw_pagespeed', { strategy: $button.data( 'strategy' ) } )
			.done( function ( data ) {
				$( '#advdw-pagespeed-body' ).html( data.html );
				if ( data.summary ) {
					$( '#advdw-pagespeed-summary' ).text( data.summary );
				}
			} )
			.fail( function ( message ) {
				$( '.advdw-pagespeed-run' ).prop( 'disabled', false );
				$button.removeClass( 'updating-message' );
				window.alert( message ); // eslint-disable-line no-alert
			} );
	} );

	/* ------------------------------------------------------------------
	 * Live load: refreshed every 15 seconds while open and on screen
	 * ------------------------------------------------------------------ */

	var liveTimer = null;
	function refreshLive() {
		var details = document.querySelector( '.advdw-live' );
		if ( ! details || ! details.open || document.hidden ) {
			return;
		}
		post( 'advdw_live' ).done( function ( data ) {
			$( '#advdw-live-body' ).html( data.html );
		} );
	}
	// "toggle" doesn't bubble, so it's bound to the element itself.
	$( '.advdw-live' ).on( 'toggle', function () {
		clearInterval( liveTimer );
		if ( this.open ) {
			refreshLive();
			liveTimer = setInterval( refreshLive, 15000 );
		}
	} );
	if ( $( '.advdw-live[open]' ).length ) {
		refreshLive();
		liveTimer = setInterval( refreshLive, 15000 );
	}

	/* ------------------------------------------------------------------
	 * Database clean-up (in batches until done)
	 * ------------------------------------------------------------------ */

	// Runs each clean-up in turn, in batches, then redraws the widget.
	function cleanDatabase( $button, ops ) {
		var confirmText = $button.data( 'confirm' );
		if ( confirmText && ! window.confirm( confirmText ) ) { // eslint-disable-line no-alert
			return;
		}
		var total = 0;
		var $message = $( '.advdw-debloat-message' );
		$( '.advdw-db-clean-run, .advdw-db-clean-all' ).prop( 'disabled', true );
		$button.addClass( 'updating-message' ).text( i18n.cleaning );
		var fail = function ( message ) {
			$( '.advdw-db-clean-run, .advdw-db-clean-all' ).prop( 'disabled', false );
			$button.removeClass( 'updating-message' );
			$message.text( message );
		};
		var step = function () {
			post( 'advdw_db_clean', { op: ops[ 0 ] } )
				.done( function ( data ) {
					total += data.done || 0;
					var text = ( i18n.cleaned || '%s' ).replace( '%s', total.toLocaleString() );
					if ( ! data.more ) {
						ops.shift();
					}
					if ( ops.length ) {
						$message.text( text );
						step();
						return;
					}
					if ( data.html ) {
						$( '#advdw-debloat-body' ).html( data.html );
					}
					$( '.advdw-debloat-message' ).text( text );
					speak( text );
				} )
				.fail( fail );
		};
		step();
	}

	$doc.on( 'click', '.advdw-db-clean-run', function () {
		cleanDatabase( $( this ), [ $( this ).data( 'op' ) ] );
	} );
	$doc.on( 'click', '.advdw-db-clean-all', function () {
		var ops = $( '.advdw-db-clean-run' ).map( function () {
			return $( this ).data( 'op' );
		} ).get();
		if ( ops.length ) {
			cleanDatabase( $( this ), ops );
		}
	} );
	/* ------------------------------------------------------------------
	 * Screen Options: a visual widget picker
	 *
	 * WordPress's own checkboxes are moved into cards rather than copied,
	 * so clicking one still runs WordPress's code that shows or hides the
	 * widget and saves the choice for this user.
	 * ------------------------------------------------------------------ */

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function buildPicker() {
		var cfg = X.picker;
		var list = document.querySelector( '#screen-options-wrap .metabox-prefs-container' );
		if ( ! cfg || ! list || list.getAttribute( 'data-advdw-picker' ) ) {
			return;
		}
		var t = cfg.i18n || {};
		var labels = Array.prototype.slice.call( list.querySelectorAll( ':scope > label' ) ).filter( function ( label ) {
			return label.querySelector( 'input.hide-postbox-tog' ) || label.querySelector( '#wp_welcome_panel-hide' );
		} );
		if ( ! labels.length ) {
			return;
		}
		list.setAttribute( 'data-advdw-picker', '1' );

		var picker = el( 'div', 'advdw-picker' );
		var head = el( 'div', 'advdw-picker-head' );
		var intro = el( 'div', 'advdw-picker-intro' );
		intro.appendChild( el( 'h2', 'advdw-picker-title', t.heading ) );
		intro.appendChild( el( 'p', '', t.intro ) );
		head.appendChild( intro );
		var actions = el( 'div', 'advdw-picker-actions' );
		var count = el( 'span', 'advdw-picker-count' );
		count.setAttribute( 'aria-live', 'polite' );
		actions.appendChild( count );
		head.appendChild( actions );
		picker.appendChild( head );

		var groups = {};
		[ [ 'telltale', t.telltale ], [ 'plugins', t.plugins ], [ 'wordpress', t.wordpress ] ].forEach( function ( g ) {
			var section = el( 'div', 'advdw-picker-group' );
			var bar = el( 'div', 'advdw-picker-group-head' );
			bar.appendChild( el( 'h3', 'advdw-picker-group-title', g[ 1 ] ) );
			var show = el( 'button', 'button-link advdw-picker-all', t.showAll );
			var hide = el( 'button', 'button-link advdw-picker-all', t.hideAll );
			show.type = 'button';
			hide.type = 'button';
			show.setAttribute( 'aria-label', t.showAll + ': ' + g[ 1 ] );
			hide.setAttribute( 'aria-label', t.hideAll + ': ' + g[ 1 ] );
			bar.appendChild( show );
			bar.appendChild( hide );
			section.appendChild( bar );
			var grid = el( 'div', 'advdw-picker-grid' );
			section.appendChild( grid );
			groups[ g[ 0 ] ] = { section: section, grid: grid, n: 0, inputs: [], show: show, hide: hide };
		} );

		var inputs = [];
		labels.forEach( function ( label ) {
			var input = label.querySelector( 'input' );
			var id = 'wp_welcome_panel-hide' === input.id ? 'welcome-panel' : ( input.value || input.id.replace( /-hide$/, '' ) );
			var info = cfg.widgets[ id ];
			var isCore = ( info && info.core ) || -1 !== cfg.core.indexOf( id ) || 'welcome-panel' === id;
			var group = isCore ? 'wordpress' : ( info ? 'telltale' : 'plugins' );
			var name = info && info.name ? info.name : label.textContent.trim().replace( /^Telltale\s+/, '' );

			// Rebuild the label around the same checkbox.
			while ( label.firstChild ) {
				label.removeChild( label.firstChild );
			}
			label.className = 'advdw-picker-card';
			var icon = el( 'span', 'advdw-picker-icon' );
			icon.setAttribute( 'aria-hidden', 'true' );
			icon.innerHTML = info ? info.icon : ( isCore ? cfg.iconCore : cfg.iconOther );
			var text = el( 'span', 'advdw-picker-text' );
			text.appendChild( el( 'span', 'advdw-picker-name', name ) );
			if ( info && info.text ) {
				text.appendChild( el( 'span', 'advdw-picker-desc', info.text ) );
			}
			input.classList.add( 'advdw-switch' );
			label.appendChild( icon );
			label.appendChild( text );
			label.appendChild( input );
			groups[ group ].grid.appendChild( label );
			groups[ group ].n++;
			groups[ group ].inputs.push( input );
			inputs.push( input );
		} );

		Object.keys( groups ).forEach( function ( key ) {
			if ( groups[ key ].n ) {
				picker.appendChild( groups[ key ].section );
			}
		} );

		// Whatever's left (such as "Allow screen elements to be rearranged").
		var rest = Array.prototype.slice.call( list.children ).filter( function ( node ) {
			return 'LABEL' === node.tagName || node.querySelector( 'input' );
		} );
		if ( rest.length ) {
			var more = el( 'div', 'advdw-picker-more' );
			more.appendChild( el( 'h3', 'advdw-picker-group-title', t.more ) );
			rest.forEach( function ( node ) {
				more.appendChild( node );
			} );
			picker.appendChild( more );
		}

		if ( cfg.settingsUrl ) {
			var footer = el( 'p', 'advdw-picker-footer' );
			var link = el( 'a', '', t.settings );
			link.href = cfg.settingsUrl;
			footer.appendChild( link );
			picker.appendChild( footer );
		}

		list.parentNode.insertBefore( picker, list );
		list.hidden = true;
		// Core's general explanation: the picker's own intro replaces it.
		Array.prototype.slice.call( list.parentNode.querySelectorAll( ':scope > p' ) ).forEach( function ( p ) {
			p.hidden = true;
		} );
		var legend = list.parentNode.querySelector( 'legend' );
		if ( legend ) {
			legend.classList.add( 'screen-reader-text' );
		}

		function refresh() {
			var on = 0;
			inputs.forEach( function ( input ) {
				var card = input.closest( '.advdw-picker-card' );
				card.classList.toggle( 'is-on', input.checked );
				on += input.checked ? 1 : 0;
			} );
			count.textContent = ( t.count || '%1$s of %2$s' ).replace( '%1$s', on ).replace( '%2$s', inputs.length );
			Object.keys( groups ).forEach( function ( key ) {
				var g = groups[ key ];
				var showing = g.inputs.filter( function ( input ) {
					return input.checked;
				} ).length;
				g.show.disabled = showing === g.inputs.length;
				g.hide.disabled = 0 === showing;
			} );
		}
		inputs.forEach( function ( input ) {
			input.addEventListener( 'change', refresh );
		} );
		function setAll( list, want ) {
			list.forEach( function ( input ) {
				if ( input.checked !== want ) {
					input.click(); // WordPress's own handler shows/hides and saves.
				}
			} );
			refresh();
			layout( true );
		}
		Object.keys( groups ).forEach( function ( key ) {
			var g = groups[ key ];
			g.show.addEventListener( 'click', function () {
				setAll( g.inputs, true );
			} );
			g.hide.addEventListener( 'click', function () {
				setAll( g.inputs, false );
			} );
		} );
		refresh();
	}

	if ( document.body.classList.contains( 'index-php' ) ) {
		buildPicker();
	}

	/* ------------------------------------------------------------------
	 * "Copy AI prompt": the server lists everything the widgets flagged,
	 * written as a prompt, and it goes to the clipboard. A panel says what
	 * was copied and shows the text, in case copying isn't allowed.
	 * ------------------------------------------------------------------ */

	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text ).then( function () {
				return true;
			}, function () {
				return false;
			} );
		}
		// Older browsers, and http:// sites, where the Clipboard API is missing.
		var area = el( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.select();
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( e ) {
			ok = false;
		}
		area.remove();
		return Promise.resolve( ok );
	}

	function promptPanel( text, count, copied ) {
		var old = document.querySelector( '.advdw-ai-panel' );
		if ( old ) {
			old.remove();
		}
		var panel = el( 'div', 'advdw-ai-panel notice inline ' + ( copied ? 'notice-success' : 'notice-warning' ) );
		var lead = el( 'p' );
		lead.appendChild( el( 'strong', '', copied ? ( i18n.promptDone || '%s' ).replace( '%s', count ) : i18n.promptManual ) );
		lead.appendChild( document.createTextNode( ' ' + i18n.promptPrivacy ) );
		panel.appendChild( lead );

		var details = el( 'details', 'advdw-ai-text' );
		details.appendChild( el( 'summary', '', i18n.promptShow ) );
		var area = el( 'textarea', 'large-text code' );
		area.readOnly = true;
		area.rows = 14;
		area.value = text;
		area.addEventListener( 'focus', function () {
			area.select();
		} );
		details.appendChild( area );
		details.open = ! copied;
		panel.appendChild( details );

		var close = el( 'button', 'notice-dismiss' );
		close.type = 'button';
		close.appendChild( el( 'span', 'screen-reader-text', i18n.promptClose ) );
		close.addEventListener( 'click', function () {
			panel.remove();
		} );
		panel.appendChild( close );

		var anchor = document.querySelector( '.advdw-ai-row' );
		anchor.insertAdjacentElement( 'afterend', panel );
		speak( lead.textContent );
	}

	$doc.on( 'click', '.advdw-ai-prompt', function () {
		var button = this;
		button.disabled = true;
		button.textContent = i18n.promptBuilding;
		post( 'advdw_ai_prompt' )
			.done( function ( data ) {
				copyText( data.text ).then( function ( ok ) {
					button.textContent = ok ? i18n.promptCopied : i18n.promptButton;
					promptPanel( data.text, data.count, ok );
					setTimeout( function () {
						button.textContent = i18n.promptButton;
					}, 3000 );
				} );
			} )
			.fail( function ( message ) {
				button.textContent = i18n.promptButton;
				window.alert( message ); // eslint-disable-line no-alert
			} )
			.always( function () {
				button.disabled = false;
			} );
	} );

	/* ------------------------------------------------------------------
	 * "i" buttons: an explanation that opens on click (it can hold links,
	 * so it's a small pop-over rather than a hover tooltip). Escape or a
	 * click elsewhere closes it.
	 * ------------------------------------------------------------------ */

	function closeTips( except ) {
		document.querySelectorAll( '.advdw-tip-button[aria-expanded="true"]' ).forEach( function ( button ) {
			if ( button !== except ) {
				button.setAttribute( 'aria-expanded', 'false' );
				var tip = document.getElementById( button.getAttribute( 'aria-controls' ) );
				if ( tip ) {
					tip.hidden = true;
				}
			}
		} );
	}
	$doc.on( 'click', '.advdw-tip-button', function ( e ) {
		e.preventDefault();
		var open = 'true' === this.getAttribute( 'aria-expanded' );
		closeTips( this );
		this.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
		var tip = document.getElementById( this.getAttribute( 'aria-controls' ) );
		if ( tip ) {
			tip.hidden = open;
			if ( ! open ) {
				// Open towards whichever side has room, so it never runs off the screen.
				tip.classList.remove( 'is-left' );
				var box = tip.getBoundingClientRect();
				if ( box.right > document.documentElement.clientWidth - 12 ) {
					tip.classList.add( 'is-left' );
				}
			}
		}
	} );
	$doc.on( 'click', function ( e ) {
		if ( ! $( e.target ).closest( '.advdw-tip-button, .advdw-tip' ).length ) {
			closeTips();
		}
	} );
	$doc.on( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			var open = document.querySelector( '.advdw-tip-button[aria-expanded="true"]' );
			if ( open ) {
				closeTips();
				open.focus();
			}
		}
	} );

	/* ------------------------------------------------------------------
	 * Setup, in the welcome banner
	 * ------------------------------------------------------------------ */

	( function () {
		var banner = document.querySelector( '.advdw-setup-banner' );
		if ( ! banner ) {
			return;
		}
		var form = banner.querySelector( '.advdw-setup-form' );
		var panels = Array.prototype.slice.call( banner.querySelectorAll( '.advdw-setup-panel' ) );
		var navItems = Array.prototype.slice.call( banner.querySelectorAll( '.advdw-setup-nav-item' ) );
		var next = banner.querySelector( '.advdw-setup-next' );
		var back = banner.querySelector( '.advdw-setup-back' );
		var skip = banner.querySelector( '.advdw-setup-skip' );
		var settings = banner.querySelector( '.advdw-setup-settings' );
		var status = banner.querySelector( '.advdw-setup-status' );
		var steps = panels.length - 1; // The last panel is "All set".
		var current = 0;

		// Options that only matter when a switch is on appear with it.
		function conditions() {
			banner.querySelectorAll( '[data-if]' ).forEach( function ( node ) {
				var input = form.querySelector( 'input.advdw-switch[data-key="' + node.getAttribute( 'data-if' ) + '"]' );
				node.hidden = !! input && ! input.checked;
			} );
		}
		form.addEventListener( 'change', conditions );
		conditions();

		function values( panel ) {
			var data = {};
			panel.querySelectorAll( 'input[name^="values["]' ).forEach( function ( input ) {
				if ( ( 'checkbox' === input.type || 'radio' === input.type ) && ! input.checked ) {
					return;
				}
				// "values[key][]" holds a list: send it as an array (jQuery adds the []).
				if ( '[]' === input.name.slice( -2 ) ) {
					var key = input.name.slice( 0, -2 );
					data[ key ] = ( data[ key ] || [] ).concat( input.value );
					return;
				}
				data[ input.name ] = input.value;
			} );
			return data;
		}

		function save( panel, finish ) {
			var data = $.extend( { action: 'advdw_setup_save', _ajax_nonce: banner.getAttribute( 'data-nonce' ) }, panel ? values( panel ) : {} );
			if ( finish ) {
				data.finish = 1;
			}
			return $.post( S.ajaxUrl || window.ajaxurl, data );
		}

		function show( index ) {
			current = index;
			panels.forEach( function ( panel, i ) {
				panel.hidden = i !== index;
			} );
			navItems.forEach( function ( item, i ) {
				item.classList.toggle( 'is-current', i === index );
				item.classList.toggle( 'is-done', i < index );
				if ( i === index ) {
					item.setAttribute( 'aria-current', 'step' );
				} else {
					item.removeAttribute( 'aria-current' );
				}
			} );
			var done = index >= steps;
			back.hidden = 0 === index || done;
			skip.hidden = done;
			settings.hidden = ! done;
			next.textContent = next.getAttribute( done ? 'data-done' : ( index === steps - 1 ? 'data-finish' : 'data-next' ) );
			banner.classList.toggle( 'is-finished', done );
			closeTips();
		}

		function go( index ) {
			var panel = panels[ current ];
			var finishing = index >= steps;
			next.disabled = true;
			status.textContent = next.getAttribute( 'data-saving' );
			save( current < steps ? panel : null, finishing )
				.done( function ( response ) {
					if ( response && response.success ) {
						status.textContent = '';
						show( index );
						var heading = panels[ index ].querySelector( '.advdw-setup-intro, h3' );
						if ( heading ) {
							heading.setAttribute( 'tabindex', '-1' );
							heading.focus( { preventScroll: true } );
						}
					} else {
						status.textContent = next.getAttribute( 'data-error' );
					}
				} )
				.fail( function () {
					status.textContent = next.getAttribute( 'data-error' );
				} )
				.always( function () {
					next.disabled = false;
				} );
		}

		function close() {
			banner.classList.add( 'is-closing' );
			setTimeout( function () {
				banner.remove();
				layout( true );
			}, 200 );
			// Drop ?advdw_setup=1 so a reload doesn't bring it back.
			if ( window.history && window.history.replaceState && /[?&]advdw_setup=/.test( window.location.search ) ) {
				window.history.replaceState( null, '', window.location.pathname );
			}
		}

		next.addEventListener( 'click', function () {
			if ( current >= steps ) {
				close();
			} else {
				go( current + 1 );
			}
		} );
		back.addEventListener( 'click', function () {
			go( current - 1 );
		} );
		navItems.forEach( function ( item, i ) {
			item.addEventListener( 'click', function () {
				if ( i !== current ) {
					go( i );
				}
			} );
		} );
		banner.querySelectorAll( '[data-advdw-setup="close"]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				// Keep what's been chosen on this step, and put the banner away.
				save( current < steps ? panels[ current ] : null, true );
				close();
			} );
		} );
		show( 0 );
	}() );
} )( jQuery );
