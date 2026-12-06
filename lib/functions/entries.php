<?php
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
 * Render the entries opening markup.
 *
 * @since 0.1.0
 * @since 2.43.0 Adds the attributes of a paginated grid, and starts its entry index after earlier pages.
 *               Adds the Load More attributes of a Load More archive.
 *
 * @param array $args       Entries open args.
 * @param array $query_args Query args.
 *
 * @link  https://github.com/studiopress/genesis/blob/master/lib/structure/loops.php#L64
 * @link  https://github.com/studiopress/genesis/blob/master/lib/structure/post.php
 *
 * @return void
 */
function mai_do_entries_open( $args, $query = null ) {
	// Start the atts.
	$atts = [
		'class'   => mai_add_classes( 'entries', isset( $args['class'] ) ? $args['class'] : '' ),
		'style'   => '',
	];

	// ID.
	if ( isset( $args['id'] ) && $args['id'] ) {
		$atts['id'] = sanitize_key( $args['id'] );
	}

	// Context.
	$context       = 'block' === $args['context'] ? 'grid' : $args['context'];
	$atts['class'] = mai_add_classes( 'entries-' . $context, $atts['class'] );

	// Boxed.
	if ( $args['boxed'] && ! ( in_array( 'image', $args['show'], true ) && ( 'background' === $args['image_position'] ) ) ) {
		$atts['class'] .= ' has-boxed';
	}

	// Title size.
	if ( $args['title_size'] ) {
		$atts['style'] .= sprintf( '--entry-title-font-size:var(--font-size-%s);', $args['title_size'] );
	}

	$is_masonry = mai_is_masonry( $args );

	// Image position.
	if ( in_array( 'image', $args['show'], true ) && $args['image_position'] ) {
		$atts['class'] .= ' has-image-' . $args['image_position'];

		// Aspect ratio. Not for masonry, where each image keeps its own shape.
		if ( ! $is_masonry && in_array( $args['image_position'], [ 'background', 'left-full', 'right-full' ], true ) ) {
			$aspect_ratio   = mai_has_image_orientiation( $args['image_orientation'] ) ? mai_get_aspect_ratio_from_orientation( $args['image_orientation'] ) : mai_get_image_aspect_ratio( $args['image_size'] );
			$atts['style'] .= sprintf( '--aspect-ratio:%s;', $aspect_ratio );
		}

		if ( 'background' !== $args['image_position'] ) {

			$left_right = mai_has_string( [ 'left', 'right' ], $args['image_position'] );
			$share      = $left_right ? match ( $args['image_width'] ) {
				'half'   => '50%',
				'third'  => '33.33333333%',
				'fourth' => '25%',
				default  => '',
			} : '';

			// Image width.
			if ( 'custom' === $args['image_orientation'] ) {
				if ( isset( $args['class'] ) && ( mai_has_string( 'alignfull', $args['class'] ) || mai_has_string( 'alignwide', $args['class'] ) ) ) {
					$image_width = mai_get_image_width( $args['image_size'] );
					$image_width = $image_width ? mai_get_unit_value( $image_width ) : 'unset';
				} else {
					// A theme picks which orientations it registers, so the chosen size may not
					// exist. Fall back to one that does rather than a hardcoded name.
					$image_width = mai_get_image_width( $args['image_size'] );
					$image_width = $image_width ? $image_width : mai_get_image_width( mai_get_default_image_size() );
					$image_width = $image_width ? $image_width . 'px' : 'unset';
				}

				// On the left or right, a custom size takes its share of the card like any other
				// image, but never grows past the size's own width, so a small size stays small.
				if ( $share ) {
					$image_width = 'unset' === $image_width ? $share : sprintf( 'min(%s,%s)', $image_width, $share );
				}

				$atts['style'] .= sprintf( '--entry-image-link-max-width:%s;', $image_width );

			} elseif ( $share ) {
				$atts['style'] .= sprintf( '--entry-image-link-max-width:%s;', $share );
			}

			// Image alternating.
			if ( $left_right && $args['image_alternate'] ) {
				if ( mai_has_string( 'left', $args['image_position'] ) ) {
					$atts['class'] .= ' has-image-odd-first';
				} elseif ( mai_has_string( 'right', $args['image_position'] ) ) {
					$atts['class'] .= ' has-image-even-first';
				}
			}
		}
	}

	// Check isset because customizer archives don't have margin settings.
	if ( isset( $args['margin_top'] ) && $args['margin_top'] ) {
		$atts['class'] = mai_add_classes( sprintf( 'has-%s-margin-top', $args['margin_top'] ), $atts['class'] );
	}

	// Check isset because customizer archives don't have margin settings.
	if ( isset( $args['margin_bottom'] ) && $args['margin_bottom'] ) {
		$atts['class'] = mai_add_classes( sprintf( 'has-%s-margin-bottom', $args['margin_bottom'] ), $atts['class'] );
	}

	$atts['style'] .= sprintf( '--align-text:%s;', mai_get_align_text( $args['align_text'] ) );

	if ( isset( $args['align_text_vertical'] ) && mai_has_string( [
		'left',
		'right',
		'background',
	], $args['image_position'] ) ) {
		$atts['style'] .= sprintf( '--align-text-vertical:%s;', mai_get_align_text( $args['align_text_vertical'] ) );
	}

	if ( isset( $args['border_radius'] ) && '' !== $args['border_radius'] && ( ( 'background' === $args['image_position'] ) || $args['boxed'] ) ) {
		$atts['style'] .= sprintf( '--border-radius:%s;', mai_get_unit_value( $args['border_radius'] ) );
	}

	$atts['style'] .= sprintf( '--entry-meta-text-align:%s;', mai_get_align_text( $args['align_text'] ) );

	// Pagination. Only a paginated grid carries a pagination type.
	$paginated = isset( $args['pagination_type'] ) && '' !== $args['pagination_type'];

	if ( $paginated ) {
		$atts = mai_get_grid_entries_atts( $atts, $args );
	}

	// Archive Load More. The script finds the archive by its fixed key and appends from the next page.
	if ( 'archive' === $args['context'] && mai_is_archive_load_more() ) {
		$next                  = mai_get_archive_next_url();
		$atts['data-mai-grid'] = 'archive';
		$atts['data-page']     = (string) max( 1, (int) get_query_var( 'paged' ) );

		if ( '' !== $next ) {
			$atts['data-next'] = esc_url_raw( $next );
		}
	}

	genesis_markup(
		[
			'open'    => '<div %s>',
			'context' => 'entries',
			'echo'    => true,
			'atts'    => $atts,
			'params'  => [
				'args'  => $args,
				'query' => $query,
			],
		]
	);

	$wrap_atts = [
		'class' => 'entries-wrap',
	];

	$wrap_atts = mai_get_columns_atts( $wrap_atts, $args );

	// Add image stack class to entries-wrap so it intercepts the inline variable so we don't need overly specific CSS.
	if ( $args['image_stack'] && in_array( 'image', $args['show'], true ) && $args['image_position'] && mai_has_string( [
			'left',
			'right',
		], $args['image_position'] ) ) {

		$wrap_atts['class'] = mai_add_classes( 'has-image-stack', $wrap_atts['class'] );
	}

	genesis_markup(
		[
			'open'    => '<div %s>',
			'context' => 'entries-wrap',
			'echo'    => true,
			'atts'    => $wrap_atts,
			'params'  => [
				'args'  => $args,
				'query' => $query,
			],
		]
	);

	// Reset entry index.
	mai_get_index( mai_get_entry_index_context( $args['context'] ), true );

	// On page N the index carries on after the entries of earlier pages.
	if ( $paginated ) {
		if ( $query instanceof WP_Term_Query ) {
			$per_page = (int) ( $query->query_vars['number'] ?? 0 );
		} elseif ( $query instanceof WP_Query ) {
			$per_page = (int) $query->get( 'posts_per_page' );
		} else {
			$per_page = (int) ( $args['posts_per_page'] ?? $args['number'] ?? 0 );
		}

		$start = mai_get_grid_entry_index_start( (int) ( $args['pagination_page'] ?? 1 ), max( 0, $per_page ) );

		for ( $i = 0; $i < $start; $i++ ) {
			mai_get_index( mai_get_entry_index_context( $args['context'] ) );
		}
	}
}

/**
 * Render the entries closing markup.
 *
 * @since 0.1.0
 * @since 2.43.0 Adds the page links or Load More link of a paginated grid, and the Load More link of a Load More archive.
 *
 * @param array                       $args  Entries close args.
 * @param WP_Query|WP_Term_Query|null $query Query args.
 *
 * @return void
 */
function mai_do_entries_close( $args, $query = null ) {
	genesis_markup(
		[
			'close'   => '</div>',
			'context' => 'entries-wrap',
			'echo'    => true,
			'params'  => [
				'args'  => $args,
				'query' => $query,
			],
		]
	);

	// Page links or Load More, after .entries-wrap. Only a paginated grid carries a pagination type.
	if ( isset( $args['pagination_type'] ) && '' !== $args['pagination_type'] ) {
		$pagination = mai_get_grid_pagination_html( $args );

		// The Load More script and styles load only where a Load More link shows, and not in the editor preview.
		if ( 'load-more' === $args['pagination_type'] && '' !== $pagination && empty( $args['preview'] ) ) {
			mai_enqueue_load_more_assets();
		}

		echo $pagination;
	}

	// Archive Load More, after .entries-wrap. Followable, since paged archives are real archive pages.
	if ( 'archive' === $args['context'] && mai_is_archive_load_more() ) {
		$next = mai_get_archive_next_url();

		if ( '' !== $next ) {
			mai_enqueue_load_more_assets();
			echo mai_get_load_more_html( $next, isset( $args['id'] ) && $args['id'] ? sanitize_key( $args['id'] ) : '', false );
		}
	}

	genesis_markup(
		[
			'close'   => '</div>',
			'context' => 'entries',
			'echo'    => true,
			'params'  => [
				'args'  => $args,
				'query' => $query,
			],
		]
	);
}

/**
 * Render a grid entry.
 *
 * @since 0.1.0
 *
 * @param WP_Post|WP_Term $entry The (post, term, user) entry object.
 * @param array           $args  The object to get the entry.
 *
 * @return  void
 */
function mai_do_entry( $entry, $args = [] ) {
	$entry = new Mai_Entry( $entry, $args );
	$entry->render();
}

/**
 * Get the entry index context, for use in mai_get_index().
 *
 * @since 2.34.0
 *
 * @param string $context The existing context.
 *
 * @return string
 */
function mai_get_entry_index_context( $context ) {
	switch ( $context ) {
		case 'archive':
			$return = 'entry-archive';
		break;
		case 'block':
			$return = 'entry-grid';
		break;
		default:
			$return = "entry-$context";
	}

	return $return;
}