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
 * Page 1 has no arg. Escaping is the caller's job.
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
	$arg = mai_get_grid_page_arg( $key );
	$url = $page > 1 ? add_query_arg( $arg, $page ) : remove_query_arg( $arg );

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
