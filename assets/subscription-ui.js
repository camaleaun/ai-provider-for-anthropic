/**
 * Adds "Use a Claude subscription | Use an API key" to the Anthropic card while
 * it is expanded (after clicking "Set up"). In subscription mode it shows the
 * setup steps and saves the token for the current user only (core's Save would
 * store it for the whole site, so that click is taken over); in API key mode the
 * card works as core made it.
 *
 * The Connectors screen is a React app with no extension point for this, so we
 * watch the DOM. The card is found by the class core derives from the plugin slug.
 */
( function () {
	'use strict';

	var s = window.anthropicSubscription || {};
	var ITEM = '.connector-item--ai-provider-for-anthropic';
	var FIELD = 'input.components-text-control__input';
	var BOX = 'anthropic-sub-mode';
	var STEPS = 'anthropic-sub-steps';
	var NOTE = 'anthropic-sub-note';
	var STATUS = 'anthropic-sub-status';

	// Subscription first, like the Studio app; API key if one is already saved.
	var mode = s.hasKey && ! s.hasToken ? 'api' : 'subscription';

	// The current user's saved token, masked ('' when none).
	var saved = s.hasToken ? s.masked : '';
	var statusNode = null;

	function el( tag, text, attrs ) {
		var node = document.createElement( tag );
		if ( text ) {
			node.textContent = text;
		}
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		return node;
	}

	function button( id, label ) {
		var b = el( 'button', label, { type: 'button', 'data-mode': id, class: 'components-button' } );
		b.addEventListener( 'click', function () {
			mode = id;
			apply();
		} );
		return b;
	}

	// Copies text with a temporary textarea and execCommand: no Clipboard API, so
	// it needs neither a secure context (https) nor a permission prompt.
	function copy( text ) {
		return new Promise( function ( resolve, reject ) {
			var area = el( 'textarea', '', { readonly: 'readonly', style: 'position: fixed; opacity: 0;' } );
			area.value = text;
			document.body.appendChild( area );
			area.select();
			var done = false;
			try {
				done = document.execCommand( 'copy' );
			} catch ( e ) {
				done = false;
			}
			area.remove();
			return done ? resolve() : reject( new Error( 'copy failed' ) );
		} );
	}

	// Icons from @wordpress/icons (copy, check): 24x24 strokes.
	var ICONS = {
		copy: [
			'M7.75 19.25H18C18.6904 19.25 19.25 18.6904 19.25 18V7.75',
			'M6 16.25H15C15.6904 16.25 16.25 15.6904 16.25 15V6C16.25 5.30964 15.6904 4.75 15 4.75L6 4.75C5.30964 4.75 4.75 5.30964 4.75 6L4.75 15C4.75 15.6904 5.30964 16.25 6 16.25Z',
		],
		check: [ 'M7 12L10 15L17 8' ],
	};

	function icon( name ) {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'width', '20' );
		svg.setAttribute( 'height', '20' );
		svg.setAttribute( 'fill', 'none' );
		// The button's own CSS sets fill: currentColor, which beats the attribute.
		svg.style.fill = 'none';
		svg.style.stroke = 'currentColor';
		svg.setAttribute( 'stroke', 'currentColor' );
		svg.setAttribute( 'stroke-width', '1.5' );
		svg.setAttribute( 'aria-hidden', 'true' );
		ICONS[ name ].forEach( function ( d ) {
			var path = document.createElementNS( ns, 'path' );
			path.setAttribute( 'd', d );
			svg.appendChild( path );
		} );

		return svg;
	}

	function commandBlock() {
		var wrap = el( 'div', '', {
			style: 'display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 6px 0 2px; padding: 6px 6px 6px 14px; background: #1e1e1e; border-radius: 4px;',
		} );
		var code = el( 'code', '', {
			style: 'background: none; padding: 0; font-size: 13px; user-select: all;',
		} );

		// Terminal-like highlight: the program in one color, its arguments in another.
		var words = String( s.command ).split( ' ' );
		words.forEach( function ( word, index ) {
			if ( index > 0 ) {
				code.appendChild( document.createTextNode( ' ' ) );
			}
			code.appendChild( el( 'span', word, { style: 'color: ' + ( index === 0 ? '#7ee787' : '#79c0ff' ) + ';' } ) );
		} );
		var button = el( 'button', '', {
			type: 'button',
			class: 'anthropic-sub-copy',
			'aria-label': s.copy,
			'data-tooltip': s.copy,
		} );
		var timer;

		function show( name, label ) {
			button.replaceChildren( icon( name ) );
			button.setAttribute( 'aria-label', label );
			button.setAttribute( 'data-tooltip', label );
		}

		show( 'copy', s.copy );
		button.addEventListener( 'click', function () {
			copy( s.command ).then( function () {
				show( 'check', s.copied );
				clearTimeout( timer );
				timer = setTimeout( function () {
					show( 'copy', s.copy );
				}, 2000 );
			} );
		} );

		wrap.appendChild( code );
		wrap.appendChild( button );

		return wrap;
	}

	function steps() {
		var list = el( 'ol', '', {
			class: STEPS,
			style: 'margin: 8px 0 0; padding-left: 20px; font-size: 13px; line-height: 1.6;',
		} );

		var one = el( 'li' );
		one.appendChild( document.createTextNode( s.install + ' ' ) );
		one.appendChild( el( 'a', 'Claude Code', { href: s.installUrl, target: '_blank', rel: 'noopener noreferrer' } ) );
		one.appendChild( document.createTextNode( s.installAfter ) );

		var two = el( 'li' );
		two.appendChild( document.createTextNode( s.run ) );
		two.appendChild( commandBlock() );

		list.appendChild( one );
		list.appendChild( two );
		list.appendChild( el( 'li', s.paste ) );

		return list;
	}

	// One line of text per choice; apply() shows the one for the current mode.
	function notes() {
		var wrap = el( 'div', '', { class: NOTE, style: 'margin: 8px 0 0; font-size: 13px; line-height: 1.5;' } );

		wrap.appendChild( el( 'p', s.noteSubscription, { 'data-mode': 'subscription', style: 'margin: 0;' } ) );

		var api = el( 'p', '', { 'data-mode': 'api', style: 'margin: 0;' } );
		api.appendChild( document.createTextNode( s.noteApiBefore + ' ' ) );
		api.appendChild( el( 'a', s.consoleLabel, { href: s.consoleUrl, target: '_blank', rel: 'noopener noreferrer' } ) );
		api.appendChild( document.createTextNode( s.noteApiAfter ) );
		wrap.appendChild( api );

		return wrap;
	}

	// Styles that inline attributes cannot express (hover, focus, tooltip). The icon is
	// white with no border or ring; hover and keyboard focus only lighten the background.
	function ensureStyle() {
		if ( document.getElementById( 'anthropic-sub-style' ) ) {
			return;
		}

		var css =
			'.anthropic-sub-copy { position: relative; display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; width: 32px; height: 32px; min-width: 32px; margin: 0; padding: 0; color: #fff; background: transparent; border: 0; border-radius: 6px; box-shadow: none; outline: 0; -webkit-appearance: none; appearance: none; font: inherit; cursor: pointer; transition: background-color .15s; }' +
			'.anthropic-sub-copy:hover, .anthropic-sub-copy:focus, .anthropic-sub-copy:focus-visible, .anthropic-sub-copy:active { color: #fff; border: 0; box-shadow: none; outline: 0; }' +
			'.anthropic-sub-copy:hover, .anthropic-sub-copy:focus-visible { background: color-mix(in srgb, #fff 16%, transparent); }' +
			'.anthropic-sub-copy::after, .anthropic-sub-copy::before { position: absolute; left: 50%; opacity: 0; pointer-events: none; transition: opacity .12s; }' +
			'.anthropic-sub-copy::after { content: attr(data-tooltip); bottom: calc(100% + 12px); transform: translateX(-50%); padding: 4px 8px; border-radius: 2px; background: #1e1e1e; color: #fff; font-size: 12px; line-height: 1.4; white-space: nowrap; z-index: 10; }' +
			'.anthropic-sub-copy::before { content: ""; bottom: calc(100% + 6px); transform: translateX(-50%); border: 6px solid transparent; border-top-color: #1e1e1e; border-bottom: 0; z-index: 10; }' +
			'.anthropic-sub-copy:hover::after, .anthropic-sub-copy:focus-visible::after, .anthropic-sub-copy:hover::before, .anthropic-sub-copy:focus-visible::before { opacity: 1; transition-delay: .25s; }' +
			'@media (prefers-reduced-motion: reduce) { .anthropic-sub-copy, .anthropic-sub-copy::after, .anthropic-sub-copy::before { transition: none !important; } }';

		var style = el( 'style', css, { id: 'anthropic-sub-style' } );
		document.head.appendChild( style );
	}

	function request( method, body ) {
		return fetch( s.restUrl, {
			method: method,
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': s.nonce },
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					throw new Error( data && data.message ? data.message : s.failed );
				}
				return data;
			} );
		} );
	}

	// One line under the steps: what happened, or which token is saved, with a way to remove it.
	function renderStatus( message, isError ) {
		if ( ! statusNode ) {
			return;
		}

		statusNode.textContent = '';
		var line = message || ( saved ? s.statusSaved + ' ' + saved : '' );
		if ( line ) {
			statusNode.appendChild( el( 'span', line, { style: isError ? 'color: #cc1818;' : '' } ) );
		}

		if ( saved && ! isError ) {
			var remove = el( 'button', s.removeLabel, { type: 'button', class: 'components-button is-link is-destructive', style: 'margin-left: 8px;' } );
			remove.addEventListener( 'click', function () {
				request( 'DELETE' ).then( function () {
					saved = '';
					renderStatus( s.removed );
				}, function ( error ) {
					renderStatus( error.message, true );
				} );
			} );
			statusNode.appendChild( remove );
		}
	}

	// The field is a React-controlled input: set it the way React expects.
	function clearField( input ) {
		var setter = Object.getOwnPropertyDescriptor( window.HTMLInputElement.prototype, 'value' ).set;
		setter.call( input, '' );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}

	function saveToken( item ) {
		var input = item.querySelector( FIELD );
		var value = input ? input.value.trim() : '';
		if ( ! value ) {
			renderStatus( s.emptyToken, true );
			return;
		}

		renderStatus( s.saving );
		request( 'POST', { token: value } ).then( function ( data ) {
			saved = data.masked;
			clearField( input );
			renderStatus( ( data.verified ? s.savedOk : s.savedUnverified ) + ' ' + saved );
		}, function ( error ) {
			renderStatus( error.message, true );
		} );
	}

	// Core's Save would store the token for the whole site. In subscription mode, take
	// the click (and Enter in the field) and save it for the current user instead.
	function subscriptionItem( target ) {
		var item = document.querySelector( ITEM );
		return item && mode === 'subscription' && item.contains( target ) ? item : null;
	}

	document.addEventListener( 'click', function ( event ) {
		var item = subscriptionItem( event.target );
		var clicked = item && event.target.closest ? event.target.closest( 'button' ) : null;
		if ( ! clicked || clicked.closest( '.' + BOX ) || ! clicked.classList.contains( 'is-primary' ) ) {
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();
		saveToken( item );
	}, true );

	document.addEventListener( 'keydown', function ( event ) {
		var item = subscriptionItem( event.target );
		if ( item && event.key === 'Enter' && event.target.matches && event.target.matches( FIELD ) ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			saveToken( item );
		}
	}, true );

	function build() {
		ensureStyle();
		var box = el( 'div', '', { class: BOX } );
		var row = el( 'div', '', { style: 'display: flex; gap: 8px;' } );
		row.appendChild( button( 'subscription', s.useSubscription ) );
		row.appendChild( button( 'api', s.useApiKey ) );
		box.appendChild( row );
		box.appendChild( notes() );
		box.appendChild( steps() );
		statusNode = el( 'div', '', { class: STATUS, style: 'margin: 8px 0 0; font-size: 13px; line-height: 1.5;' } );
		box.appendChild( statusNode );
		renderStatus();

		return box;
	}

	function setAttr( node, name, value ) {
		if ( node.getAttribute( name ) !== value ) {
			node.setAttribute( name, value );
		}
	}

	// Applies the current mode to what is on screen; safe to call repeatedly.
	function apply() {
		var item = document.querySelector( ITEM );
		var box = item && item.querySelector( '.' + BOX );
		if ( ! box ) {
			return;
		}

		box.querySelectorAll( 'button[data-mode]' ).forEach( function ( b ) {
			var on = b.getAttribute( 'data-mode' ) === mode;
			setAttr( b, 'class', 'components-button ' + ( on ? 'is-primary' : 'is-secondary' ) );
			setAttr( b, 'aria-pressed', on ? 'true' : 'false' );
		} );

		var list = box.querySelector( '.' + STEPS );
		var steps = mode === 'subscription' ? '' : 'none';
		if ( list.style.display !== steps ) {
			list.style.display = steps;
		}

		var statusBox = box.querySelector( '.' + STATUS );
		var statusShow = mode === 'subscription' ? '' : 'none';
		if ( statusBox && statusBox.style.display !== statusShow ) {
			statusBox.style.display = statusShow;
		}

		box.querySelectorAll( '.' + NOTE + ' p' ).forEach( function ( p ) {
			var show = p.getAttribute( 'data-mode' ) === mode ? '' : 'none';
			if ( p.style.display !== show ) {
				p.style.display = show;
			}
		} );

		// Core's own "Get your API key at ..." line is replaced by our notes.
		item.querySelectorAll( 'a[href*="console.anthropic.com"], a[href*="platform.claude.com"]' ).forEach( function ( link ) {
			if ( link.closest( '.' + BOX ) ) {
				return;
			}
			var line = link.closest( 'p, span, div' );
			if ( line && line.style.display !== 'none' ) {
				line.style.display = 'none';
			}
		} );

		// Name the field for what it takes in each mode; remember core's own text to restore it.
		var input = item.querySelector( FIELD );
		if ( input ) {
			var label = input.id ? item.querySelector( 'label[for="' + input.id + '"]' ) : null;
			var subscription = mode === 'subscription';

			if ( ! input.hasAttribute( 'data-anthropic-sub-placeholder' ) ) {
				input.setAttribute( 'data-anthropic-sub-placeholder', input.placeholder );
			}
			var placeholder = subscription ? s.oauthHint : input.getAttribute( 'data-anthropic-sub-placeholder' );
			if ( input.placeholder !== placeholder ) {
				input.placeholder = placeholder;
			}

			if ( label ) {
				if ( ! label.hasAttribute( 'data-anthropic-sub-label' ) ) {
					label.setAttribute( 'data-anthropic-sub-label', label.textContent );
				}
				var text = subscription ? s.oauthLabel : label.getAttribute( 'data-anthropic-sub-label' );
				if ( label.textContent !== text ) {
					label.textContent = text;
				}
			}
		}
	}

	function sync() {
		var item = document.querySelector( ITEM );
		if ( ! item ) {
			return;
		}

		var input = item.querySelector( FIELD );
		var box = item.querySelector( '.' + BOX );

		if ( input && ! box ) {
			var anchor = input.closest( '.components-base-control' ) || input;
			anchor.parentNode.insertBefore( build(), anchor );
		} else if ( ! input && box ) {
			box.remove();
			return;
		}

		apply();
	}

	new MutationObserver( sync ).observe( document.body, { childList: true, subtree: true } );
	sync();
}() );
