( function () {
	'use strict';

	var DURATION = 300;
	var EASING = 'ease-out';

	var reducedMotion = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : null;

	function canAnimate() {
		return 'function' === typeof Element.prototype.animate && ! ( reducedMotion && reducedMotion.matches );
	}

	/**
	 * Stop a running slide and return the height it had reached.
	 */
	function stop( details ) {
		var height = details.getBoundingClientRect().height;
		if ( details.nlwpAnimation ) {
			details.nlwpAnimation.onfinish = null;
			details.nlwpAnimation.cancel();
			details.nlwpAnimation = null;
		}
		return height;
	}

	function finish( details ) {
		details.nlwpAnimation = null;
		details.classList.remove( 'nlwp-closing' );
		details.style.overflow = '';
	}

	function slide( details, from, to, done ) {
		var animation = details.animate(
			{ height: [ from + 'px', to + 'px' ] },
			{ duration: DURATION, easing: EASING }
		);
		details.nlwpAnimation = animation;
		animation.onfinish = function () {
			done();
			finish( details );
		};
	}

	function isClosing( details ) {
		return details.classList.contains( 'nlwp-closing' );
	}

	/**
	 * Slide an event open. The open attribute is set first, so the content
	 * is in the page (and the toggle event fires) right away.
	 */
	function open( details ) {
		if ( ! canAnimate() ) {
			details.open = true;
			return;
		}
		if ( details.open && ! isClosing( details ) ) {
			return;
		}

		var from = details.nlwpAnimation ? stop( details ) : details.getBoundingClientRect().height;
		details.classList.remove( 'nlwp-closing' );
		details.style.overflow = 'hidden';
		details.open = true;
		slide( details, from, details.getBoundingClientRect().height, function () {} );

		// Reopening during a close does not fire toggle, so tell exclusive mode.
		details.dispatchEvent( new CustomEvent( 'nlwp:open' ) );
	}

	/**
	 * Slide an event closed. The open attribute is removed when the slide
	 * ends; nlwp-closing shows the closed state in the meantime.
	 */
	function close( details ) {
		if ( ! canAnimate() ) {
			details.open = false;
			return;
		}
		if ( ! details.open || isClosing( details ) ) {
			return;
		}

		var summary = details.querySelector( 'summary' );
		var from = details.nlwpAnimation ? stop( details ) : details.getBoundingClientRect().height;
		var borders = details.offsetHeight - details.clientHeight;
		var to = ( summary ? summary.getBoundingClientRect().height : 0 ) + borders;

		details.classList.add( 'nlwp-closing' );
		details.style.overflow = 'hidden';
		slide( details, from, to, function () {
			details.open = false;
		} );
	}

	function initAnimation( details ) {
		var summary = details.querySelector( ':scope > summary' );
		if ( ! summary ) {
			return;
		}

		summary.addEventListener( 'click', function ( event ) {
			if ( ! canAnimate() ) {
				return;
			}
			event.preventDefault();
			if ( details.open && ! isClosing( details ) ) {
				close( details );
			} else {
				open( details );
			}
		} );
	}

	function initExclusive( container ) {
		var events = Array.prototype.slice.call( container.querySelectorAll( 'details.nlwp-event' ) );

		events.forEach( function ( details ) {
			function closeOthers() {
				if ( ! details.open || isClosing( details ) ) {
					return;
				}

				events.forEach( function ( other ) {
					if ( other !== details && other.open ) {
						close( other );
					}
				} );
			}

			details.addEventListener( 'toggle', closeOthers );
			details.addEventListener( 'nlwp:open', closeOthers );
		} );

		var opened = events.filter( function ( details ) {
			return details.open;
		} );
		opened.slice( 1 ).forEach( function ( details ) {
			details.open = false;
		} );
	}

	function init() {
		document.querySelectorAll( '.nlwp details.nlwp-event' ).forEach( initAnimation );
		document.querySelectorAll( '.nlwp-exclusive' ).forEach( initExclusive );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
