/*!
 * doCaptcha for WordPress: mounts the widget into every [data-docaptcha-mount]
 * (also in forms added later, for example popups or AJAX re-renders), writes the
 * token into the hidden input next to it, and asks for a fresh check after an AJAX
 * submission, because every token can be verified only once.
 */
( function () {
	'use strict';

	var SELECTOR = '[data-docaptcha-mount]';

	function api() {
		return window.docaptcha && typeof window.docaptcha.render === 'function' ? window.docaptcha : null;
	}

	function wrapperOf( el ) {
		return el.closest ? el.closest( '.docaptcha-wp' ) : null;
	}

	function setToken( el, value ) {
		var wrap = wrapperOf( el );
		var input = wrap ? wrap.querySelector( 'input[data-docaptcha-token]' ) : null;
		if ( input ) {
			input.value = value;
		}
		if ( wrap && wrap.classList.contains( 'docaptcha-wp--wc_checkout_block' ) ) {
			setCheckoutBlockToken( value );
		}
	}

	// WooCommerce block checkout: hand the token to the checkout store as extension data.
	function setCheckoutBlockToken( value ) {
		var data = window.wp && window.wp.data;
		if ( ! data || typeof data.dispatch !== 'function' ) {
			return;
		}
		var store = data.dispatch( 'wc/store/checkout' );
		if ( ! store ) {
			return;
		}
		var setter = store.setExtensionData || store.__internalSetExtensionData;
		if ( typeof setter === 'function' ) {
			setter( 'docaptcha', { token: value } );
		}
	}

	function mountOne( el ) {
		var dc = api();
		if ( ! dc || el.getAttribute( 'data-docaptcha-state' ) ) {
			return;
		}
		var siteKey = el.getAttribute( 'data-sitekey' );
		if ( ! siteKey ) {
			return;
		}
		el.setAttribute( 'data-docaptcha-state', 'mounted' );
		var options = {
			siteKey: siteKey,
			onVerify: function ( token ) {
				setToken( el, token );
			},
			onError: function () {
				setToken( el, '' );
			},
			onExpire: function () {
				setToken( el, '' );
			}
		};
		var map = { theme: 'data-theme', size: 'data-size', align: 'data-align', locale: 'data-lang' };
		Object.keys( map ).forEach( function ( key ) {
			var value = el.getAttribute( map[ key ] );
			if ( value ) {
				options[ key ] = value;
			}
		} );
		dc.render( el, options );
	}

	function mountAll( root ) {
		var scope = root && root.querySelectorAll ? root : document;
		var nodes = scope.querySelectorAll( SELECTOR );
		for ( var i = 0; i < nodes.length; i++ ) {
			mountOne( nodes[ i ] );
		}
	}

	// Fresh challenge for the widgets inside a container (a form) or everywhere.
	function resetIn( container ) {
		var dc = api();
		if ( ! dc ) {
			return;
		}
		var scope = container && container.querySelectorAll ? container : document;
		var nodes = scope.querySelectorAll( SELECTOR + '[data-docaptcha-state]' );
		for ( var i = 0; i < nodes.length; i++ ) {
			setToken( nodes[ i ], '' );
			dc.reset( nodes[ i ] );
		}
	}

	function start() {
		mountAll( document );

		if ( typeof MutationObserver !== 'undefined' ) {
			new MutationObserver( function ( mutations ) {
				for ( var i = 0; i < mutations.length; i++ ) {
					if ( mutations[ i ].addedNodes && mutations[ i ].addedNodes.length ) {
						mountAll( document );
						return;
					}
				}
			} ).observe( document.body, { childList: true, subtree: true } );
		}

		// Contact Form 7 (AJAX submit, any outcome).
		document.addEventListener( 'wpcf7submit', function ( e ) {
			resetIn( e.target );
		} );

		var $ = window.jQuery;
		if ( $ ) {
			// WPForms AJAX forms.
			$( document ).on( 'wpformsAjaxSubmitFailed wpformsAjaxSubmitSuccess wpformsAjaxSubmitError', function ( e ) {
				resetIn( e.target && e.target.querySelectorAll ? e.target : document );
			} );
			// Elementor Pro forms trigger these on the form element.
			$( document ).on( 'submit_success error', '.elementor-form', function () {
				resetIn( this );
			} );
			// WooCommerce classic checkout: a failed attempt has spent the token.
			$( document.body ).on( 'checkout_error', function () {
				resetIn( document.querySelector( 'form.checkout' ) );
			} );
			// Gravity Forms AJAX re-render.
			$( document ).on( 'gform_post_render', function () {
				mountAll( document );
			} );
		}

		// WooCommerce block checkout: a failed attempt has spent the token.
		var data = window.wp && window.wp.data;
		if ( data && typeof data.subscribe === 'function' && document.querySelector( '.docaptcha-wp--wc_checkout_block' ) ) {
			var hadError = false;
			data.subscribe( function () {
				var checkout = data.select( 'wc/store/checkout' );
				var hasError = !! ( checkout && typeof checkout.hasError === 'function' && checkout.hasError() );
				if ( hasError && ! hadError ) {
					resetIn( document.querySelector( '.docaptcha-wp--wc_checkout_block' ) );
				}
				hadError = hasError;
			} );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
