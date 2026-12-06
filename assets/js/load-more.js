/**
 * Mai Engine Load More and grid page swaps.
 *
 * One delegated click listener and one popstate listener, nothing else at load.
 *
 * Load More: a click fetches the link's URL (the grid's next page, a normal server render), finds
 * the same grid in it and appends its new entries. Any failure, a fetch that hangs, or a page that
 * adds nothing follows the link instead.
 *
 * Swapping grids (Numeric and Previous / Next in a grid): a click fetches the current URL with only
 * this grid's page changed, replaces the grid's entries and pagination, then adds a history entry.
 * Back and Forward cancel any pending swap and swap every grid whose page in the URL differs from
 * the page it shows, from one fetch. A failure follows the link (click) or reloads (Back and
 * Forward).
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

	var keyOf = function( grid ) {
		return grid.getAttribute( 'data-mai-grid' );
	};

	// The page a URL asks of a grid, read the way mai_get_requested_grid_page() reads it.
	var pageOf = function( grid, url ) {
		return Math.max( 1, parseInt( new URL( url, location.href ).searchParams.get( 'mai-grid-' + keyOf( grid ) + '-page' ), 10 ) || 1 );
	};

	// An abort handle. Its identity also tells a fetch whether it still owns its grid.
	var control = function() {
		return window.AbortController ? new AbortController() : {};
	};

	var stop = function( controller ) {
		if ( controller && controller.abort ) {
			controller.abort();
		}
	};

	// Fetches and parses a page of this site. A fetch that hangs gives up after 15 seconds.
	var get = function( url, controller ) {
		var timer = setTimeout( function() {
			stop( controller );
		}, 15000 );

		return fetch( url, { credentials: 'same-origin', signal: controller.signal } )
			.then( function( response ) {
				if ( ! response.ok ) {
					throw new Error( response.status );
				}

				return response.text();
			} )
			.then( function( html ) {
				return new DOMParser().parseFromString( html, 'text/html' );
			} )
			.finally( function() {
				clearTimeout( timer );
			} );
	};

	var find = function( doc, grid ) {
		return doc.querySelector( '[data-mai-grid="' + CSS.escape( keyOf( grid ) ) + '"]' );
	};

	var copy = function( grid, fetched, names ) {
		names.forEach( function( name ) {
			if ( fetched.hasAttribute( name ) ) {
				grid.setAttribute( name, fetched.getAttribute( name ) );
			} else {
				grid.removeAttribute( name );
			}
		} );
	};

	// Entries fetched later load lazily and never carry fetchpriority, whatever the server decided
	// for a direct visit.
	var lazy = function( element ) {
		element.querySelectorAll( 'img' ).forEach( function( img ) {
			img.setAttribute( 'loading', 'lazy' );
			img.removeAttribute( 'fetchpriority' );
		} );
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

		get( href, control() )
			.then( function( doc ) {
				var fetched = find( doc, grid );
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

				added.forEach( function( entry ) {
					lazy( entry );
					wrap.append( entry );
				} );

				copy( grid, fetched, [ 'data-page', 'data-next' ] );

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
			.catch( follow );
	};

	// Replaces a grid's entries and pagination with the fetched grid's. False, changing nothing,
	// when the fetched page has no such grid or shows another page than the one asked for.
	var swap = function( grid, fetched, page ) {
		var wrap   = grid.querySelector( ':scope > .entries-wrap' );
		var source = fetched && fetched.querySelector( ':scope > .entries-wrap' );

		if ( ! wrap || ! source || page !== +fetched.getAttribute( 'data-page' ) ) {
			return false;
		}

		var nav  = grid.querySelector( ':scope > .archive-pagination' );
		var next = fetched.querySelector( ':scope > .archive-pagination' );

		lazy( source );
		wrap.replaceChildren.apply( wrap, Array.from( source.children ) );

		if ( nav && next ) {
			nav.replaceWith( next );
		} else if ( nav ) {
			nav.remove();
		} else if ( next ) {
			wrap.after( next );
		}

		copy( grid, fetched, [ 'data-page', 'data-pages', 'data-next' ] );

		getLive( grid ).textContent = ( grid.getAttribute( 'data-page-loaded' ) || '' ).replace( '%d', page );

		return true;
	};

	// Ends a grid's fetch, unless a newer one has taken the grid over.
	var release = function( grid, controller ) {
		if ( grid.maiFetch === controller ) {
			grid.maiFetch = null;
			grid.removeAttribute( 'aria-busy' );
		}
	};

	// The current URL with only this grid's page changed. Links were rendered for the URL their grid
	// was fetched with, so another grid's page in the current URL may be missing from them.
	var urlFor = function( grid, page, hash ) {
		var url = new URL( location.href );
		var arg = 'mai-grid-' + keyOf( grid ) + '-page';

		if ( page > 1 ) {
			url.searchParams.set( arg, page );
		} else {
			url.searchParams.delete( arg );
		}

		url.hash = hash;

		return url.href;
	};

	var go = function( link, grid ) {
		var href       = link.href;
		var page       = pageOf( grid, href );
		var controller = control();
		var fail       = function() {
			grid.removeAttribute( 'aria-busy' );
			window.location.href = href;
		};

		// A click on the page the grid already shows does nothing.
		if ( link.hasAttribute( 'aria-current' ) || page === +grid.getAttribute( 'data-page' ) ) {
			return;
		}

		if ( ! sameOrigin( href ) ) {
			fail();
			return;
		}

		var hash = new URL( href ).hash;

		href = urlFor( grid, page, hash );

		grid.maiFetch = controller;
		grid.setAttribute( 'aria-busy', 'true' );

		// A live region added before the swap, so the first announcement is heard.
		getLive( grid );

		get( href, controller )
			.then( function( doc ) {
				// Back or Forward took this grid over, so it neither swaps nor adds history.
				if ( grid.maiFetch !== controller ) {
					return;
				}

				if ( ! swap( grid, find( doc, grid ), page ) ) {
					fail();
					return;
				}

				// Built now, so a swap that finished on another grid in the meantime stays in the URL.
				history.pushState( Object.assign( {}, history.state, { maiGrid: keyOf( grid ) } ), '', urlFor( grid, page, hash ) );

				// The grid's id carries the theme's scroll-margin-top, which clears a sticky header.
				if ( grid.getBoundingClientRect().top < ( parseFloat( getComputedStyle( grid ).scrollMarginTop ) || 0 ) ) {
					grid.scrollIntoView();
				}

				grid.setAttribute( 'tabindex', '-1' );
				grid.focus( { preventScroll: true } );
			} )
			.catch( function() {
				if ( grid.maiFetch === controller ) {
					fail();
				}
			} )
			.finally( function() {
				release( grid, controller );
			} );
	};

	document.addEventListener( 'click', function( event ) {
		var link = event.target.closest && event.target.closest( 'a' );
		var more = link && link.matches( '.mai-load-more' );
		var grid = link && ( more || link.closest( '[data-mai-grid][data-mai-swap] > .archive-pagination' ) ) && link.closest( '[data-mai-grid]' );

		// Modified and non-primary clicks open the page as usual, in a new tab for example.
		if ( ! grid || event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		event.preventDefault();

		// A link cannot be disabled, so ignore clicks while a page loads.
		if ( more ? 'true' === link.getAttribute( 'aria-disabled' ) : grid.hasAttribute( 'aria-busy' ) ) {
			return;
		}

		try {
			( more ? load : go )( link, grid );
		} catch ( error ) {
			release( grid, grid.maiFetch );
			window.location.href = link.href;
		}
	} );

	var popping;

	// Back and Forward. History entries are compared by URL, never by their state.
	window.addEventListener( 'popstate', function() {
		var url        = location.href;
		var controller = control();
		var grids      = Array.from( document.querySelectorAll( '[data-mai-grid][data-mai-swap]' ) ).filter( function( grid ) {
			// Any fetch still loading, a click or an earlier Back or Forward, belongs to a history
			// entry that is no longer current. Cancel it, so a click never adds history on top.
			// Releasing with the grid's own controller clears its busy state.
			stop( grid.maiFetch );
			release( grid, grid.maiFetch );

			return pageOf( grid, url ) !== +grid.getAttribute( 'data-page' );
		} );

		stop( popping );
		popping = null;

		// Nothing differs, such as an anchor jump or an entry no swap made.
		if ( ! grids.length ) {
			return;
		}

		popping = controller;

		try {
			grids.forEach( function( grid ) {
				grid.maiFetch = controller;
				grid.setAttribute( 'aria-busy', 'true' );
				getLive( grid );
			} );

			get( url, controller )
				.then( function( doc ) {
					if ( popping !== controller ) {
						return;
					}

					grids.forEach( function( grid ) {
						if ( ! swap( grid, find( doc, grid ), pageOf( grid, url ) ) ) {
							throw new Error();
						}
					} );
				} )
				.catch( function() {
					// A reload keeps Forward. location.replace() would not do here: the URL usually ends
					// in a hash, which makes it a same-document jump that fires popstate again.
					if ( popping === controller ) {
						location.reload();
					}
				} )
				.finally( function() {
					grids.forEach( function( grid ) {
						release( grid, controller );
					} );

					if ( popping === controller ) {
						popping = null;
					}
				} );
		} catch ( error ) {
			location.reload();
		}
	} );
} )();
