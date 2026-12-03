/**
 * Instagram and Facebook embeds (Photos\Social_Embeds).
 *
 * The page arrives with an empty box and a link to the post. After the
 * page has loaded, each box gets its frame when it comes near the screen,
 * so the networks' frames never slow the first view.
 */
( function () {
	'use strict';

	function load( box ) {
		var src = box.getAttribute( 'data-gr-embed' );
		if ( ! src || box.querySelector( 'iframe' ) ) {
			return;
		}
		var url = new URL( src );
		// Facebook draws its frames at a set width (at most 500 px), so match the box.
		if ( url.searchParams.has( 'width' ) ) {
			url.searchParams.set( 'width', String( Math.max( 180, Math.min( 500, Math.floor( box.clientWidth ) ) ) ) );
		}
		if ( url.searchParams.has( 'height' ) ) {
			url.searchParams.set( 'height', String( Math.max( 300, Math.floor( box.clientHeight - 40 ) ) ) );
		}
		var frame = document.createElement( 'iframe' );
		frame.className = 'gr-embed__frame';
		frame.src = url.toString();
		frame.title = box.getAttribute( 'data-gr-embed-title' ) || '';
		frame.loading = 'lazy';
		frame.setAttribute( 'allow', 'encrypted-media; picture-in-picture; clipboard-write' );
		frame.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
		box.insertBefore( frame, box.firstChild );
		box.classList.add( 'is-loaded' );
	}

	function start() {
		var boxes = Array.prototype.slice.call( document.querySelectorAll( '[data-gr-embed]' ) );
		if ( ! boxes.length ) {
			return;
		}
		if ( ! ( 'IntersectionObserver' in window ) ) {
			boxes.forEach( load );
			return;
		}
		var observer = new IntersectionObserver(
			function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.isIntersecting ) {
						observer.unobserve( entry.target );
						load( entry.target );
					}
				} );
			},
			{ rootMargin: '200px 0px' }
		);
		boxes.forEach( function ( box ) {
			observer.observe( box );
		} );
	}

	if ( 'complete' === document.readyState ) {
		start();
	} else {
		window.addEventListener( 'load', start );
	}
}() );
