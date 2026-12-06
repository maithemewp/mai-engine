<?php
declare(strict_types=1);

/**
 * Mai Engine.
 *
 * @package   BizBudding\MaiEngine
 * @link      https://bizbudding.com
 * @author    BizBudding
 * @copyright Copyright © 2020 BizBudding
 * @license   GPL-2.0-or-later
 */

// Prevent direct file access.
defined( 'ABSPATH' ) || die;

/**
 * Gets the key that identifies a grid in the page arg.
 *
 * Taken from the args passed to Mai_Grid, before sanitizing and before the mai_grid_args filter,
 * so the key is the same on every page of the grid.
 *
 * @since 2.43.0
 *
 * @param array $args The args passed to Mai_Grid.
 *
 * @return string 8 lowercase hex characters.
 */
function mai_get_grid_key( array $args ): string {
	unset( $args['preview'] );

	$sort = static function ( array $array ) use ( &$sort ): array {
		ksort( $array );

		foreach ( $array as $key => $value ) {
			if ( is_array( $value ) ) {
				$array[ $key ] = $sort( $value );
			}
		}

		return $array;
	};

	return substr( md5( (string) wp_json_encode( $sort( $args ) ) ), 0, 8 );
}

/**
 * Claims a grid key for this request.
 *
 * The first grid with a key gets it as is. Later grids with the same key get -2, -3 and so on,
 * in render order.
 *
 * @since 2.43.0
 *
 * @param string $key The key from mai_get_grid_key().
 *
 * @return string
 */
function mai_claim_grid_key( string $key ): string {
	static $claimed = [];

	// An empty key is the reset signal from mai_reset_grid_keys().
	if ( '' === $key ) {
		$claimed = [];
		return '';
	}

	$claimed[ $key ] = ( $claimed[ $key ] ?? 0 ) + 1;

	return 1 === $claimed[ $key ] ? $key : "{$key}-{$claimed[ $key ]}";
}

/**
 * Forgets every claimed grid key.
 *
 * @since 2.43.0
 *
 * @access private
 *
 * @return void
 */
function mai_reset_grid_keys(): void {
	mai_claim_grid_key( '' );
}

/**
 * Gets the name of the query arg that holds a grid's page.
 *
 * @since 2.43.0
 *
 * @param string $key The claimed grid key.
 *
 * @return string
 */
function mai_get_grid_page_arg( string $key ): string {
	return "mai-grid-{$key}-page";
}

/**
 * Gets the page requested for a grid, from the URL.
 *
 * Anything below 2 is page 1. Does not check for the editor or a preview, the caller does.
 *
 * @since 2.43.0
 *
 * @param string $key The claimed grid key.
 *
 * @return int
 */
function mai_get_requested_grid_page( string $key ): int {
	$value = $_GET[ mai_get_grid_page_arg( $key ) ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( ! is_string( $value ) ) {
		return 1;
	}

	return max( 1, (int) wp_unslash( $value ) );
}

/**
 * Gets the URL of a grid's page, keeping every other query arg.
 *
 * Page 1 has no arg. Always on this site: the request path is put after the home URL, the way
 * core's get_pagenum_link() does, so a request like //other.example/ cannot become a host.
 * Escaping is the caller's job.
 *
 * @since 2.43.0
 *
 * @param string $key      The claimed grid key.
 * @param int    $page     The page number.
 * @param string $fragment Optional. The ID to jump to, without the #.
 *
 * @return string
 */
function mai_get_grid_page_url( string $key, int $page, string $fragment = '' ): string {
	$arg     = mai_get_grid_page_arg( $key );
	$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$home    = (string) wp_parse_url( home_url(), PHP_URL_PATH );
	$request = '' !== trim( $home, '/' ) ? (string) preg_replace( '#^' . preg_quote( untrailingslashit( $home ), '#' ) . '(?=/|\?|$)#i', '', $request ) : $request;
	$request = (string) preg_replace( '|^[/\\\\]+|', '', $request );
	$base    = trailingslashit( home_url() ) . $request;
	$url     = $page > 1 ? add_query_arg( $arg, $page, $base ) : remove_query_arg( $arg, $base );

	return '' !== $fragment ? "{$url}#{$fragment}" : $url;
}

/**
 * Gets the highest page a grid will query.
 *
 * Stops a huge page number turning into a huge OFFSET.
 *
 * @since 2.43.0
 *
 * @param array $args The grid args.
 *
 * @return int
 */
function mai_get_grid_max_page( array $args ): int {
	/**
	 * Filters the highest page a grid will query.
	 *
	 * @since 2.43.0
	 *
	 * @param int   $max  The highest page. Default 100.
	 * @param array $args The grid args.
	 */
	return max( 1, (int) apply_filters( 'mai_grid_max_page', 100, $args ) );
}

/**
 * Checks if the Mai Load More plugin is active.
 *
 * @since 2.43.0
 *
 * @return bool
 */
function mai_has_legacy_load_more(): bool {
	return class_exists( 'Mai\LoadMore\Ajax' );
}

add_action( 'init', 'mai_register_legacy_load_more_stubs' );
/**
 * Answers the old Mai Load More admin-ajax actions when that plugin is not active.
 *
 * Cached pages that still hold the old button then remove it cleanly.
 *
 * @since 2.43.0
 *
 * @return void
 */
function mai_register_legacy_load_more_stubs(): void {
	if ( mai_has_legacy_load_more() ) {
		return;
	}

	foreach ( [ 'mai_load_more_posts', 'mai_load_more_terms' ] as $action ) {
		add_action( 'wp_ajax_' . $action, 'mai_legacy_load_more_stub' );
		add_action( 'wp_ajax_nopriv_' . $action, 'mai_legacy_load_more_stub' );
	}
}

/**
 * Answers an old Mai Load More request with an error.
 *
 * @since 2.43.0
 *
 * @return never
 */
function mai_legacy_load_more_stub(): never {
	wp_send_json_error();
}

/**
 * Gets the pagination type of a grid.
 *
 * @since 2.43.0
 *
 * @param array $args The grid args.
 *
 * @return string One of '', 'numeric', 'prev-next' or 'load-more'.
 */
function mai_get_grid_pagination_type( array $args ): string {
	$types = [ 'numeric', 'prev-next', 'load-more' ];

	// A hand-picked list does not page.
	if ( 'id' === ( $args['query_by'] ?? '' ) ) {
		return '';
	}

	// Showing every entry does not page.
	foreach ( [ 'posts_per_page', 'number' ] as $setting ) {
		if ( isset( $args[ $setting ] ) && 0 === (int) $args[ $setting ] ) {
			return '';
		}
	}

	$pagination = (string) ( $args['pagination'] ?? '' );

	// Existing Mai Load More content. An active Mai Load More plugin keeps serving it.
	$classes = preg_split( '/\s+/', trim( (string) ( $args['class'] ?? '' ) ) );

	if ( in_array( 'mai-grid-load-more', $classes, true ) ) {
		if ( mai_has_legacy_load_more() ) {
			return '';
		}

		if ( '' === $pagination ) {
			return 'load-more';
		}
	}

	return in_array( $pagination, $types, true ) ? $pagination : '';
}

/**
 * Sanitizes the Pagination setting of a grid.
 *
 * @since 2.43.0
 *
 * @param string $value The saved value.
 *
 * @return string One of '', 'numeric', 'prev-next' or 'load-more'.
 */
function mai_sanitize_grid_pagination( string $value ): string {
	return in_array( $value, [ 'numeric', 'prev-next', 'load-more' ], true ) ? $value : '';
}

/**
 * Gets the ID a paginated grid's links jump to.
 *
 * The grid's own anchor when it has one, as mai_do_entries_open() prints it, otherwise
 * mai-grid-{key}.
 *
 * @since 2.43.0
 *
 * @param array $args The grid args.
 *
 * @return string
 */
function mai_get_grid_anchor( array $args ): string {
	$anchor = isset( $args['id'] ) && $args['id'] ? sanitize_key( (string) $args['id'] ) : '';

	return '' !== $anchor ? $anchor : 'mai-grid-' . (string) ( $args['pagination_key'] ?? '' );
}

/**
 * Checks if a grid swaps pages in place instead of reloading the page.
 *
 * Only Numeric and Previous / Next grids do. Load More, grids without pagination, archives and
 * the editor preview never do.
 *
 * @since 2.43.0
 *
 * @param array $args The grid args.
 *
 * @return bool
 */
function mai_grid_swaps_pages( array $args ): bool {
	if ( ! in_array( $args['pagination_type'] ?? '', [ 'numeric', 'prev-next' ], true ) ) {
		return false;
	}

	if ( ! empty( $args['preview'] ) || 'archive' === ( $args['context'] ?? '' ) ) {
		return false;
	}

	/**
	 * Filters whether a grid keeps full page reloads for its page links.
	 *
	 * Return true to stop a Numeric or Previous / Next grid swapping pages in place.
	 *
	 * @since 2.43.0
	 *
	 * @param bool  $reload Whether to keep full page reloads. Default false.
	 * @param array $args   The grid args.
	 */
	return ! apply_filters( 'mai_grid_pagination_reload', false, $args );
}

/**
 * Checks if a grid needs the Load More script.
 *
 * True for a Load More grid that shows its link, and for a grid that swaps pages in place and
 * shows page links. Never in the editor preview.
 *
 * @since 2.43.0
 *
 * @param array  $args            The grid args.
 * @param string $pagination_html The grid's page links or Load More link.
 *
 * @return bool
 */
function mai_grid_needs_script( array $args, string $pagination_html ): bool {
	if ( '' === $pagination_html ) {
		return false;
	}

	if ( 'load-more' === ( $args['pagination_type'] ?? '' ) ) {
		return empty( $args['preview'] );
	}

	return mai_grid_swaps_pages( $args );
}

/**
 * Adds a paginated grid's attributes to its .entries element.
 *
 * A grid without pagination gets its attributes back untouched.
 *
 * @since 2.43.0
 *
 * @param array $atts The .entries attributes.
 * @param array $args The grid args.
 *
 * @return array
 */
function mai_get_grid_entries_atts( array $atts, array $args ): array {
	if ( '' === (string) ( $args['pagination_type'] ?? '' ) ) {
		return $atts;
	}

	$key   = (string) ( $args['pagination_key'] ?? '' );
	$page  = max( 1, (int) ( $args['pagination_page'] ?? 1 ) );
	$total = (int) ( $args['pagination_total'] ?? 0 );

	$atts['data-mai-grid'] = $key;
	$atts['data-page']     = (string) $page;

	if ( $total > 0 ) {
		$atts['data-pages'] = (string) $total;
	}

	if ( ! empty( $args['pagination_has_next'] ) ) {
		$atts['data-next'] = esc_url_raw( mai_get_grid_page_url( $key, $page + 1 ) );
	}

	if ( empty( $atts['id'] ) ) {
		$atts['id'] = mai_get_grid_anchor( $args );
	}

	// Page links swap the entries in place. The script announces the text to screen readers.
	// The marker is true because genesis_attr() drops an empty value and prints true bare.
	if ( mai_grid_swaps_pages( $args ) ) {
		$atts['data-mai-swap']    = true;
		$atts['data-page-loaded'] = (string) mai_get_load_more_args()['page_loaded_text'];
	}

	return $atts;
}

/**
 * Gets how many entries come before the first entry of a page.
 *
 * mai_do_entries_open() moves the entry index on by this, so the first entry of page 2 gets
 * per page + 1.
 *
 * @since 2.43.0
 *
 * @param int $page     The page number.
 * @param int $per_page The entries per page.
 *
 * @return int
 */
function mai_get_grid_entry_index_start( int $page, int $per_page ): int {
	return max( 0, ( $page - 1 ) * $per_page );
}

/**
 * Gets the Load More link's classes and text.
 *
 * @since 2.43.0
 *
 * @return array
 */
function mai_get_load_more_args(): array {
	$defaults = [
		'button_wrap_class'   => 'has-xl-margin-top has-text-align-center',
		'button_class'        => 'button',
		'button_text'         => __( 'Load More', 'mai-engine' ),
		'button_text_loading' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-loader"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 6l0 -3" /><path d="M16.25 7.75l2.15 -2.15" /><path d="M18 12l3 0" /><path d="M16.25 16.25l2.15 2.15" /><path d="M12 18l0 3" /><path d="M7.75 16.25l-2.15 2.15" /><path d="M6 12l-3 0" /><path d="M7.75 7.75l-2.15 -2.15" /></svg>',
		'no_entries_text'     => __( 'No more entries to show', 'mai-engine' ),
		'no_entries_class'    => 'mai-no-entries has-md-margin-top has-text-align-center',
		/* translators: %d: number of entries just loaded. */
		'loaded_text'         => __( '%d more entries loaded', 'mai-engine' ),
		'loaded_text_one'     => __( '1 more entry loaded', 'mai-engine' ),
		/* translators: %d: page number just loaded. */
		'page_loaded_text'    => __( 'Page %d loaded', 'mai-engine' ),
	];

	/**
	 * Filters the Load More link's classes and text. The same filter Mai Load More used,
	 * plus loaded_text, which screen readers announce after a click (%d is the count), and
	 * loaded_text_one, announced instead when one entry loaded. page_loaded_text is announced
	 * after a Numeric or Previous / Next grid swaps its page (%d is the page number).
	 *
	 * @since 2.43.0
	 *
	 * @param array $args The classes and text.
	 */
	$args = apply_filters( 'mai_load_more_args', $defaults );

	return wp_parse_args( is_array( $args ) ? $args : [], $defaults );
}

/**
 * Gets the Load More link.
 *
 * @since 2.43.0
 *
 * @param string $url      The next page's URL.
 * @param string $fragment The ID to jump to, without the #.
 * @param bool   $nofollow Whether search engines should skip the link. Archives leave it off.
 *
 * @return string
 */
function mai_get_load_more_html( string $url, string $fragment, bool $nofollow = true ): string {
	$args = mai_get_load_more_args();
	$href = '' !== $fragment ? "{$url}#{$fragment}" : $url;

	return sprintf(
		'<p class="%s"><a class="%s" href="%s"%s data-loading="%s" data-loaded="%s" data-loaded-one="%s" data-no-entries="%s" data-no-entries-class="%s">%s</a></p>',
		esc_attr( (string) $args['button_wrap_class'] ),
		esc_attr( trim( 'mai-load-more ' . (string) $args['button_class'] ) ),
		esc_url( $href ),
		$nofollow ? ' rel="nofollow"' : '',
		esc_attr( (string) $args['button_text_loading'] ),
		esc_attr( (string) $args['loaded_text'] ),
		esc_attr( (string) $args['loaded_text_one'] ),
		esc_attr( (string) $args['no_entries_text'] ),
		esc_attr( (string) $args['no_entries_class'] ),
		esc_html( (string) $args['button_text'] )
	);
}

add_action( 'wp_enqueue_scripts', 'mai_register_load_more_assets' );
/**
 * Registers the Load More script and stylesheet.
 *
 * Only registered here. mai_enqueue_load_more_assets() enqueues them when a Load More link
 * renders, so they load only on pages that use it. The script is deferred, in the footer.
 *
 * @since 2.43.0
 *
 * @return void
 */
function mai_register_load_more_assets(): void {
	$handle = mai_get_handle() . '-load-more';
	$script = mai_get_asset_url( 'load-more.js' );
	$style  = mai_get_asset_url( 'load-more.css' );

	wp_register_script(
		$handle,
		$script,
		[],
		mai_get_asset_version( $script ),
		[
			'in_footer' => true,
			'strategy'  => 'defer',
		]
	);

	wp_register_style( $handle, $style, [], mai_get_asset_version( $style ) );

	// Lets WordPress print the tiny stylesheet inline instead of as a request. Since 6.9, classic
	// themes move late styles into the head (wp_hoist_late_printed_styles(), hooked by
	// wp_load_classic_theme_block_styles_on_demand()), where a linked stylesheet would block
	// rendering.
	wp_style_add_data( $handle, 'path', mai_get_dir() . 'assets/css/load-more.min.css' );
}

/**
 * Enqueues the Load More script and stylesheet. Called where a Load More link renders.
 *
 * @since 2.43.0
 *
 * @return void
 */
function mai_enqueue_load_more_assets(): void {
	$handle = mai_get_handle() . '-load-more';

	if ( ! wp_script_is( $handle, 'registered' ) ) {
		mai_register_load_more_assets();
	}

	wp_enqueue_script( $handle );
	wp_enqueue_style( $handle );
}

add_filter( 'wp_robots', 'mai_grid_page_robots' );
/**
 * Keeps page 2 and later of a paginated grid out of search results.
 *
 * @since 2.43.0
 *
 * @param array $robots The robots directives.
 *
 * @return array
 */
function mai_grid_page_robots( array $robots ): array {
	foreach ( $_GET as $name => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_scalar( $value ) || ! preg_match( '/^mai-grid-[a-f0-9]{8}(?:-\d+)?-page$/', (string) $name ) ) {
			continue;
		}

		if ( absint( $value ) >= 2 ) {
			$robots['noindex'] = true;
			break;
		}
	}

	return $robots;
}
