/**
 * Mai Engine Load More.
 *
 * One delegated click listener and nothing else at load. A click fetches the link's URL (the
 * grid's next page, a normal server render), finds the same grid in it and appends its new
 * entries. Any failure, a fetch that hangs, or a page that adds nothing follows the link instead.
 *
 * @since 2.43.0
 */
( function() {
	'use strict';

	var setLoading = function( link, loading ) {
		var spinner;

		if ( ! loading ) {
			link.removeAttribute( 'aria-disabled' );
			link.classList.remove( 'is-loading' );
			spinner = link.querySelector( '.mai-load-more__loading' );

			if ( spinner ) {
				spinner.remove();
			}

			return;
		}

		// Wrap the label once, so CSS can hide it and the link keeps its width.
		if ( ! link.querySelector( '.mai-load-more__text' ) ) {
			var text = document.createElement( 'span' );
			text.className = 'mai-load-more__text';
			text.append.apply( text, Array.from( link.childNodes ) );
			link.append( text );
		}

		spinner           = document.createElement( 'span' );
		spinner.className = 'mai-load-more__loading';
		spinner.innerHTML = link.getAttribute( 'data-loading' ) || '';

		link.append( spinner );
		link.setAttribute( 'aria-disabled', 'true' );
		link.classList.add( 'is-loading' );
	};

	var sameOrigin = function( url ) {
		try {
			return new URL( url, location.href ).origin === location.origin;
		} catch ( error ) {
			return false;
		}
	};

	var getLive = function( grid ) {
		var live = grid.querySelector( ':scope > .mai-load-more-live' );

		if ( ! live ) {
			live = document.createElement( 'div' );
			live.className = 'mai-load-more-live screen-reader-text';
			live.setAttribute( 'aria-live', 'polite' );
			grid.append( live );
		}

		return live;
	};

	var load = function( link, grid ) {
		var href   = link.href;
		var wrap   = grid.querySelector( ':scope > .entries-wrap' );
		var loaded = link.getAttribute( 'data-loaded' ) || '';
		var one    = link.getAttribute( 'data-loaded-one' ) || loaded;
		var live   = getLive( grid );
		var follow = function() {
			// Back can restore this page from the cache, so leave the link usable.
			setLoading( link, false );
			window.location.href = href;
		};

		// Only ever fetch and append this site's pages.
		if ( ! wrap || ! sameOrigin( href ) ) {
			follow();
			return;
		}

		setLoading( link, true );

		// A fetch that hangs gives up after 15 seconds and follows the link instead.
		var controller = window.AbortController && new AbortController();
		var timer      = controller && setTimeout( function() {
			controller.abort();
		}, 15000 );

		fetch( href, { credentials: 'same-origin', signal: controller ? controller.signal : undefined } )
			.then( function( response ) {
				if ( ! response.ok ) {
					throw new Error( response.status );
				}

				return response.text();
			} )
			.then( function( html ) {
				var doc     = new DOMParser().parseFromString( html, 'text/html' );
				var fetched = doc.querySelector( '[data-mai-grid="' + CSS.escape( grid.getAttribute( 'data-mai-grid' ) ) + '"]' );
				var source  = fetched && fetched.querySelector( ':scope > .entries-wrap' );

				if ( ! source ) {
					follow();
					return;
				}

				var seen  = new Set( Array.from( wrap.children, function( entry ) {
					return entry.getAttribute( 'data-id' );
				} ) );
				var added = Array.from( source.children ).filter( function( entry ) {
					var id = entry.getAttribute( 'data-id' );
					return ! id || ! seen.has( id );
				} );

				// No progress, such as a page cache that ignores the query string and serves the
				// same page again. Follow the link rather than loop.
				if ( ! added.length || ! ( +fetched.getAttribute( 'data-page' ) > +grid.getAttribute( 'data-page' ) ) ) {
					follow();
					return;
				}

				// Appended entries sit below the fold, whatever the server decided for a direct visit.
				added.forEach( function( entry ) {
					entry.querySelectorAll( 'img' ).forEach( function( img ) {
						img.setAttribute( 'loading', 'lazy' );
						img.removeAttribute( 'fetchpriority' );
					} );

					wrap.append( entry );
				} );

				[ 'data-page', 'data-next' ].forEach( function( name ) {
					if ( fetched.hasAttribute( name ) ) {
						grid.setAttribute( name, fetched.getAttribute( name ) );
					} else {
						grid.removeAttribute( name );
					}
				} );

				var next = fetched.querySelector( 'a.mai-load-more' );

				// A next link off this site counts as no next page.
				if ( next && sameOrigin( next.getAttribute( 'href' ) ) ) {
					link.href = next.getAttribute( 'href' );
					setLoading( link, false );
				} else {
					var text = link.getAttribute( 'data-no-entries' );

					if ( text ) {
						var message       = document.createElement( 'p' );
						message.className = link.getAttribute( 'data-no-entries-class' ) || '';
						message.textContent = text;
						wrap.after( message );
					}

					link.parentNode.remove();
				}

				if ( added[ 0 ] ) {
					added[ 0 ].setAttribute( 'tabindex', '-1' );
					added[ 0 ].focus();
				}

				live.textContent = ( 1 === added.length ? one : loaded ).replace( '%d', added.length );
			} )
			.catch( follow )
			.finally( function() {
				clearTimeout( timer );
			} );
	};

	document.addEventListener( 'click', function( event ) {
		var link = event.target.closest && event.target.closest( 'a.mai-load-more' );
		var grid = link && link.closest( '[data-mai-grid]' );

		// Modified and non-primary clicks open the page as usual, in a new tab for example.
		if ( ! grid || event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		event.preventDefault();

		// A link cannot be disabled, so ignore clicks while a page loads.
		if ( 'true' === link.getAttribute( 'aria-disabled' ) ) {
			return;
		}

		try {
			load( link, grid );
		} catch ( error ) {
			window.location.href = link.href;
		}
	} );
} )();
