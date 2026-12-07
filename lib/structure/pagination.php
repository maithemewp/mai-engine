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

add_filter( 'genesis_pre_get_option_posts_nav', 'mai_genesis_posts_nav' );
/**
 * Uses mai-engine config/setting for posts_nav.
 *
 * @since 2.9.1
 * @since 2.43.0 Gives Genesis prev-next on a Load More archive, and numeric when Load More cannot run.
 *
 * @param string $value The existing option value.
 *
 * @return string
 */
function mai_genesis_posts_nav( $value ) {
	// The archive nav is removed on a Load More archive. Genesis gets a type it knows, in case it reads it.
	if ( mai_is_archive_load_more() ) {
		return 'prev-next';
	}

	return mai_get_archive_posts_nav();
}

/**
 * Checks whether the archive uses Load More.
 *
 * Not with FacetWP, which drives its own pagination, and not while Mai Load More is active.
 * Not on an archive that Genesis renders instead of the engine loop, such as a plugin post
 * type archive without its own Content Archive settings: the link prints in the engine loop,
 * so the archive keeps its pagination there. Otherwise when the archive's Entry Pagination
 * Type is Load More, or when the mai_load_more_archive_should_run filter returns true.
 *
 * @since 2.43.0
 *
 * @param array|null $args The template args. Null reads mai_get_template_args() and checks
 *                         that the archive uses the engine loop.
 *
 * @return bool
 */
function mai_is_archive_load_more( ?array $args = null ): bool {
	if ( class_exists( 'facetwp' ) || mai_has_legacy_load_more() ) {
		return false;
	}

	// The real request. Passed args are for tests, which have no engine loop to check.
	if ( null === $args ) {
		if ( ! mai_has_custom_loop() ) {
			return false;
		}

		$args = mai_get_template_args();
	}

	if ( 'archive' !== ( $args['context'] ?? '' ) ) {
		return false;
	}

	if ( 'load-more' === ( $args['posts_nav'] ?? '' ) ) {
		return true;
	}

	/**
	 * Filters whether an archive uses Load More when its Entry Pagination Type is not Load More.
	 * Return true to turn it on. Not run where Load More cannot run (FacetWP, an active Mai Load
	 * More plugin, or an archive outside the engine loop).
	 *
	 * The filter Mai Load More used. Only params.args (the archive's template args) is carried
	 * over from its second argument. Its index, params.query and the other genesis_markup
	 * keys are not passed.
	 *
	 * @since 2.43.0
	 *
	 * @param bool  $run  Whether the archive uses Load More.
	 * @param array $args The archive's template args, in $args['params']['args'].
	 */
	return (bool) apply_filters( 'mai_load_more_archive_should_run', false, [ 'params' => [ 'args' => $args ] ] );
}

/**
 * Gets the archive's pagination type.
 *
 * Load More becomes numeric where the archive cannot use it, so the fallback gets the
 * styled numeric pagination.
 *
 * @since 2.43.0
 *
 * @param array|null $args The template args. Null reads mai_get_template_args().
 *
 * @return string
 */
function mai_get_archive_posts_nav( ?array $args = null ): string {
	// Null is passed on, so the real request also checks that the archive uses the engine loop.
	$type = (string) mai_isset( null === $args ? mai_get_template_args() : $args, 'posts_nav', 'numeric' );

	if ( 'load-more' === $type && ! mai_is_archive_load_more( $args ) ) {
		return 'numeric';
	}

	return $type;
}

/**
 * Gets the URL of the archive's next page.
 *
 * @since 2.43.0
 *
 * @return string Empty on the last page, and on an archive with one page.
 */
function mai_get_archive_next_url(): string {
	global $wp_query;

	$max = (int) ( $wp_query->max_num_pages ?? 0 );

	if ( max( 1, (int) get_query_var( 'paged' ) ) >= $max ) {
		return '';
	}

	return (string) get_next_posts_page_link( $max );
}

add_action( 'genesis_before_loop', 'mai_archive_load_more_remove_nav' );
/**
 * Removes the archive pagination on a Load More archive.
 *
 * Both are needed: mai_posts_nav() removes genesis_posts_nav() only when it runs.
 *
 * @since 2.43.0
 *
 * @return void
 */
function mai_archive_load_more_remove_nav(): void {
	if ( ! mai_is_archive_load_more() ) {
		return;
	}

	remove_action( 'genesis_after_endwhile', 'mai_posts_nav', 9 );
	remove_action( 'genesis_after_endwhile', 'genesis_posts_nav' );
}

// Remove alignment classes.
remove_filter( 'genesis_attr_pagination-previous', 'genesis_adjacent_entry_attr_previous_post' );
remove_filter( 'genesis_attr_pagination-next', 'genesis_adjacent_entry_attr_next_post' );

add_filter( 'genesis_markup_archive-pagination_content', 'mai_archive_pagination_wrap', 10, 2 );
/**
 * Adds wrap to archive pagination.
 *
 * @since 0.2.0
 * @since 2.42.0 Close the wrap when open and close arrive in one call.
 * @since 2.43.0 Type from mai_get_archive_posts_nav().
 *
 * @param string $content The existing content.
 * @param array  $args    The genesis_markup() element args.
 *
 * @return string
 */
function mai_archive_pagination_wrap( $content, $args ) {
	if ( isset( $args['open'] ) && $args['open'] ) {
		$type    = esc_html( mai_get_archive_posts_nav() );
		$classes = sprintf( 'wrap archive-pagination-wrap archive-pagination-%s-wrap', $type );
		$content = sprintf( '<div class="%s">', $classes ) . $content;
	}

	if ( isset( $args['close'] ) && $args['close'] ) {
		$content .= '</div>';
	}

	return $content;
}

add_filter( 'genesis_attr_archive-pagination', 'mai_archive_pagination_type' );
/**
 * Adds archive pagination type class.
 *
 * @since 2.9.1
 * @since 2.43.0 Type from mai_get_archive_posts_nav().
 *
 * @return array
 */
function mai_archive_pagination_type( $attributes ) {
	$type                 = esc_html( mai_get_archive_posts_nav() );
	$attributes['class'] .= sprintf( ' archive-pagination-%s', $type );

	return $attributes;
}

add_action( 'genesis_after_endwhile', 'mai_posts_nav', 9 );
/**
 * Add classes to pagination elements.
 * We can't use `genesis_markup_archive-pagination_content` filter because
 * it uses open/close, so the whole nav is buffered and walked instead.
 *
 * @since 1.0.0
 * @since 2.43.0 Type from mai_get_archive_posts_nav().
 * @since 2.43.0 Disabled Previous and Next at the ends.
 *
 * @return void
 */
function mai_posts_nav() {
	remove_action( 'genesis_after_endwhile', 'genesis_posts_nav' );

	ob_start();
	genesis_posts_nav();
	$pagination = ob_get_clean();

	if ( ! $pagination ) {
		return;
	}

	$type       = esc_html( mai_get_archive_posts_nav() );
	$pagination = str_replace( ' alignleft', '', $pagination );
	$pagination = str_replace( ' alignright', '', $pagination );
	$pagination = mai_get_posts_nav_with_classes( $pagination, $type );
	echo mai_add_disabled_posts_nav( $pagination, $type, max( 1, (int) get_query_var( 'paged' ) ), (int) $GLOBALS['wp_query']->max_num_pages );
}

/**
 * Adds a disabled Previous or Next control to archive pagination where there is no page to link to.
 *
 * Genesis builds this markup as a string, so the controls are spliced into the buffered
 * output. The controls are only added inside the Mai wrap. On a FacetWP archive the FacetWP
 * pager's own list sits in front of it in the same buffer, and that list is left alone.
 * Returns the markup unchanged for one page, for other types, or when the expected markup
 * is not found.
 *
 * @since 2.43.0
 *
 * @access private
 *
 * @param string $html The archive pagination markup.
 * @param string $type The pagination type, numeric or prev-next.
 * @param int    $page The current page.
 * @param int    $max  The number of pages.
 *
 * @return string
 */
function mai_add_disabled_posts_nav( string $html, string $type, int $page, int $max ): string {
	if ( $max <= 1 || ! in_array( $type, [ 'numeric', 'prev-next' ], true ) ) {
		return $html;
	}

	$wrap_pos = strpos( $html, 'archive-pagination-wrap' );

	if ( false === $wrap_pos ) {
		return $html;
	}

	// The end of the wrap's opening tag. Everything searched from here on is inside the Mai wrap.
	$end = strpos( $html, '>', $wrap_pos );

	if ( false === $end ) {
		return $html;
	}

	$start = $end + 1;

	if ( 'numeric' === $type ) {
		$ul_open = strpos( $html, '<ul', $start );
		$ul_end  = false === $ul_open ? false : strpos( $html, '>', $ul_open );
		$ul_stop = false === $ul_end ? false : strpos( $html, '</ul>', $ul_end );

		if ( false === $ul_stop ) {
			return $html;
		}

		$list = substr( $html, $ul_end + 1, $ul_stop - $ul_end - 1 );

		// Insert Next first. Previous goes earlier in the string, so inserting it last keeps Next's position valid.
		if ( $page >= $max && ! mai_has_string( 'pagination-next', $list ) ) {
			$html = substr_replace( $html, mai_get_pagination_disabled_html( 'next', $type, 'li' ), $ul_stop, 0 );
		}

		if ( $page <= 1 && ! mai_has_string( 'pagination-previous', $list ) ) {
			$html = substr_replace( $html, mai_get_pagination_disabled_html( 'previous', $type, 'li' ), $ul_end + 1, 0 );
		}

		return $html;
	}

	$inside = substr( $html, $start );

	// A list means Genesis rendered numeric markup, because another filter changed posts_nav.
	if ( mai_has_string( '<ul', $inside ) ) {
		return $html;
	}

	if ( $page >= $max && ! mai_has_string( 'pagination-next', $inside ) ) {
		// Genesis's Previous div holds only a link, so the first closing div after it is its own.
		$previous = strpos( $html, '<div class="pagination-previous', $start );
		$closer   = false === $previous ? false : strpos( $html, '</div>', $previous );

		if ( false !== $closer ) {
			$html = substr_replace( $html, mai_get_pagination_disabled_html( 'next', $type, 'div' ), $closer + strlen( '</div>' ), 0 );
		}
	}

	if ( $page <= 1 && ! mai_has_string( 'pagination-previous', $inside ) ) {
		$html = substr_replace( $html, mai_get_pagination_disabled_html( 'previous', $type, 'div' ), $start, 0 );
	}

	return $html;
}

/**
 * Adds the button classes to the links in archive pagination markup.
 * Split out of mai_posts_nav() so it can run without Genesis.
 *
 * @since 2.42.0
 *
 * @access private
 *
 * @param string $pagination The pagination markup from Genesis.
 * @param string $type       The pagination type, numeric or prev-next.
 *
 * @return string
 */
function mai_get_posts_nav_with_classes( $pagination, $type ) {
	if ( ! in_array( $type, [ 'numeric', 'prev-next' ], true ) ) {
		return $pagination;
	}

	$tags      = new WP_HTML_Tag_Processor( $pagination );
	$numeric   = 'numeric' === $type;
	$in_li     = false;
	$li_active = false;

	// Closers are visited so the numeric walk knows when it leaves an li.
	while ( $tags->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
		$name = $tags->get_tag();

		if ( 'LI' === $name ) {
			if ( $tags->is_tag_closer() ) {
				$in_li     = false;
				$li_active = false;
			} else {
				$class     = $tags->get_attribute( 'class' );
				$in_li     = true;
				$li_active = is_string( $class ) && mai_has_string( 'active', $class );
			}

			continue;
		}

		if ( 'A' !== $name || $tags->is_tag_closer() ) {
			continue;
		}

		// Genesis keeps every numeric link inside an li. Anything outside one is not ours.
		if ( $numeric && ! $in_li ) {
			continue;
		}

		$active   = $numeric ? $li_active : false;
		$existing = $tags->get_attribute( 'class' );
		$tags->set_attribute( 'class', mai_add_classes( mai_get_pagination_link_classes( $active, $type ), is_string( $existing ) ? $existing : '' ) );
	}

	return $tags->get_updated_html();
}

/**
 * Gets the classes a pagination link gets, after the mai_archive_pagination_link_classes filter.
 *
 * @since 2.43.0
 *
 * @param bool   $active Whether the link is the current page.
 * @param string $type   The pagination type, numeric or prev-next.
 *
 * @return string
 */
function mai_get_pagination_link_classes( bool $active, string $type ): string {
	$classes = [ 'pagination-link', 'button', 'button-small' ];

	if ( ! $active ) {
		$classes[] = 'button-secondary';
	}

	$classes = apply_filters( 'mai_archive_pagination_link_classes', $classes, $active, $type );

	return (string) mai_add_classes( $classes, '' );
}

/**
 * Gets the text of the Previous or Next pagination link.
 *
 * Uses the Genesis archive filters, so a site that renames the archive links renames these too.
 *
 * @since 2.43.0
 *
 * @param string $side Which control: 'previous' or 'next'.
 *
 * @return string The label text.
 */
function mai_get_pagination_label( string $side ): string {
	if ( 'previous' === $side ) {
		return (string) apply_filters( 'genesis_prev_link_text', esc_html__( 'Previous', 'mai-engine' ) );
	}

	return (string) apply_filters( 'genesis_next_link_text', esc_html__( 'Next', 'mai-engine' ) );
}

/**
 * Gets a disabled Previous or Next control, for where there is no page to link to.
 *
 * A span with the link's classes plus pagination-disabled, announced as an unavailable link.
 * Being a span, it has no href and never takes keyboard focus.
 *
 * @since 2.43.0
 *
 * @param string $side Which control: 'previous' or 'next'.
 * @param string $type The pagination type, numeric or prev-next.
 * @param string $tag  The wrapping tag, li or div.
 *
 * @return string The disabled control markup.
 */
function mai_get_pagination_disabled_html( string $side, string $type, string $tag ): string {
	// pagination-disabled stays outside the filter, so the disabled style can never be filtered away.
	$classes = mai_add_classes( 'pagination-disabled', mai_get_pagination_link_classes( false, $type ) );

	return sprintf(
		'<%1$s class="pagination-%2$s"><span class="%3$s" role="link" aria-disabled="true">%4$s</span></%1$s>%5$s',
		tag_escape( $tag ),
		esc_attr( $side ),
		$classes,
		mai_get_pagination_label( $side ),
		'li' === $tag ? "\n" : ''
	);
}

/**
 * Gets a paginated grid's pagination: page links or a Load More link.
 *
 * Numeric and Previous / Next copy the archive markup Genesis builds
 * (genesis_numeric_posts_nav() and genesis_prev_next_posts_nav()) with the Mai wrap and
 * button classes, so archive pagination styles apply. Every link is nofollow and jumps to
 * the grid. On Numeric and Previous / Next, Previous and Next both show once there is more
 * than one page, as a disabled control where there is no page to link to.
 * In the editor preview the links stay out of the tab order.
 *
 * @since 2.43.0
 *
 * @param array $args The grid args.
 *
 * @return string
 */
function mai_get_grid_pagination_html( array $args ): string {
	$type = (string) ( $args['pagination_type'] ?? '' );

	if ( '' === $type ) {
		return '';
	}

	$key      = (string) ( $args['pagination_key'] ?? '' );
	$page     = max( 1, (int) ( $args['pagination_page'] ?? 1 ) );
	$has_next = ! empty( $args['pagination_has_next'] );
	$max      = min( (int) ( $args['pagination_total'] ?? 0 ), mai_get_grid_max_page( $args ) );
	$anchor   = mai_get_grid_anchor( $args );

	// Numeric needs a total. Without one it shows Previous / Next.
	if ( 'numeric' === $type && $max < 1 ) {
		$type = 'prev-next';
	}

	$link = static function ( int $number, string $label, string $atts = '' ) use ( $key, $anchor ): string {
		return sprintf( '<a href="%s"%s rel="nofollow">%s</a>', esc_url( mai_get_grid_page_url( $key, $number, $anchor ) ), $atts, $label );
	};

	$previous = mai_get_pagination_label( 'previous' );
	$next     = mai_get_pagination_label( 'next' );

	switch ( $type ) {
		case 'numeric':
			if ( $max <= 1 ) {
				return '';
			}

			$before = sprintf( '<span class="screen-reader-text">%s</span>', esc_html__( 'Page', 'mai-engine' ) );
			$omit   = sprintf( '<li class="pagination-omission"><span class="screen-reader-text">%s</span> &#x02026;</li> ' . "\n", esc_html__( 'Interim pages omitted', 'mai-engine' ) );
			$links  = [ $page ];

			if ( $page >= 3 ) {
				$links[] = $page - 1;
				$links[] = $page - 2;
			}

			if ( ( $page + 2 ) <= $max ) {
				$links[] = $page + 2;
				$links[] = $page + 1;
			}

			sort( $links );

			$html = '<ul>';

			if ( $page > 1 ) {
				$html .= sprintf( '<li class="pagination-previous">%s</li>' . "\n", $link( $page - 1, $previous ) );
			} else {
				$html .= mai_get_pagination_disabled_html( 'previous', $type, 'li' );
			}

			if ( ! in_array( 1, $links, true ) ) {
				$html .= sprintf( '<li%s>%s</li>' . "\n", 1 === $page ? ' class="active"' : '', $link( 1, trim( $before . ' 1' ) ) );

				if ( ! in_array( 2, $links, true ) ) {
					$html .= $omit;
				}
			}

			foreach ( $links as $number ) {
				$current = $page === $number;
				$html   .= sprintf( '<li%s>%s</li>' . "\n", $current ? ' class="active" ' : '', $link( $number, trim( $before . ' ' . $number ), $current ? ' aria-current="page"' : '' ) );
			}

			if ( ! in_array( $max, $links, true ) ) {
				if ( ! in_array( $max - 1, $links, true ) ) {
					$html .= $omit;
				}

				$html .= sprintf( '<li%s>%s</li>' . "\n", $page === $max ? ' class="active"' : '', $link( $max, trim( $before . ' ' . $max ) ) );
			}

			if ( $page < $max ) {
				$html .= sprintf( '<li class="pagination-next">%s</li>' . "\n", $link( $page + 1, $next ) );
			} else {
				$html .= mai_get_pagination_disabled_html( 'next', $type, 'li' );
			}

			$html .= '</ul>';
			$open  = sprintf( '<div class="archive-pagination pagination archive-pagination-numeric" role="navigation" aria-label="%s">', esc_attr__( 'Pagination', 'mai-engine' ) );
		break;

		case 'prev-next':
			// One page has nothing to page through.
			if ( $page <= 1 && ! $has_next ) {
				return '';
			}

			$html  = $page > 1 ? sprintf( '<div class="pagination-previous">%s</div>', $link( $page - 1, $previous ) ) : mai_get_pagination_disabled_html( 'previous', $type, 'div' );
			$html .= $has_next ? sprintf( '<div class="pagination-next">%s</div>', $link( $page + 1, $next ) ) : mai_get_pagination_disabled_html( 'next', $type, 'div' );

			$open = '<div class="archive-pagination pagination archive-pagination-prev-next">';
		break;

		case 'load-more':
			if ( ! $has_next ) {
				return '';
			}

			$html = mai_get_load_more_html( mai_get_grid_page_url( $key, $page + 1 ), $anchor );
		break;

		default:
			return '';
	}

	// Page links get the archive wrap and button classes. The wrap sits inside, as on archives.
	if ( 'load-more' !== $type ) {
		$html = sprintf( '%s<div class="wrap archive-pagination-wrap archive-pagination-%s-wrap">%s</div></div>', $open, $type, $html );
		$html = mai_get_posts_nav_with_classes( $html, $type );
	}

	// The editor preview shows the links, but they lead nowhere there.
	if ( ! empty( $args['preview'] ) ) {
		$tags = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( 'A' ) ) {
			$tags->set_attribute( 'tabindex', '-1' );
			$tags->set_attribute( 'aria-disabled', 'true' );
		}

		$html = $tags->get_updated_html();
	}

	return $html;
}

add_filter( 'genesis_markup_pagination-previous_content', 'mai_adjacent_entry', 10, 2 );
add_filter( 'genesis_markup_pagination-next_content', 'mai_adjacent_entry', 10, 2 );
/**
 * Adds classes to adjacent entry nav elements.
 *
 * @since 2.9.1
 *
 * @param string $content Content being passed through Markup API.
 * @param array  $args  Array with markup arguments.
 *
 * @return string
 */
function mai_adjacent_entry( $content, $args ) {
	if ( ! $content ) {
		return $content;
	}

	if ( ! is_singular() ) {
		return $content;
	}

	$content = str_replace( 'adjacent-post-link', 'adjacent-entry-link-inner', $content );
	$tags    = new WP_HTML_Tag_Processor( $content );

	if ( $tags->next_tag() ) {
		$tags->add_class( 'adjacent-entry-link' );
	}

	return $tags->get_updated_html();
}

add_filter( 'genesis_prev_link_text', 'mai_previous_page_link', 8 );
/**
 * Changes the previous page link text.
 *
 * @since 0.1.0
 *
 * @return string
 */
function mai_previous_page_link() {
	return esc_html__( 'Previous', 'mai-engine' );
}

add_filter( 'genesis_next_link_text', 'mai_next_page_link', 8 );
/**
 * Changes the next page link text.
 *
 * @since 0.1.0
 *
 * @return string
 */
function mai_next_page_link() {
	return esc_html__( 'Next', 'mai-engine' );
}

add_filter( 'previous_post_link', 'mai_adjacent_entry_link_thumbnail', 10, 5 );
add_filter( 'next_post_link', 'mai_adjacent_entry_link_thumbnail', 10, 5 );
/**
 * Add adjacent entry images.
 *
 * The dynamic portion of the hook name, `$adjacent`, refers to the type
 * of adjacency, 'next' or 'previous'.
 *
 * @since 0.1.0
 *
 * @param string $output   The adjacent post link.
 * @param string $format   Link anchor format.
 * @param string $link     Link permalink format.
 * @param WP_Post $post    The adjacent post.
 * @param string $adjacent Whether the post is previous or next.
 *
 * @return string|HTML  The post link and image HTML.
 */
function mai_adjacent_entry_link_thumbnail( $output, $format, $link, $post, $adjacent ) {
	$image      = '';
	$show_image = apply_filters( 'mai_show_adjacent_entry_image', true );

	if ( ! $show_image ) {
		return str_replace( '%image', $image, $output );
	}

	// Queried only once the filter has allowed it. Adjacent posts are in no cache, so this is
	// an uncached meta lookup on every singular request.
	$image_id = get_post_thumbnail_id( $post );

	if ( $image_id ) {
		add_filter( 'wp_calculate_image_srcset_meta', '__return_null' );
		$image = wp_get_attachment_image(
			$image_id,
			'tiny',
			false,
			[
				'class'   => 'adjacent-entry-image',
				'loading' => 'lazy',
			]
		);
		remove_filter( 'wp_calculate_image_srcset_meta', '__return_null' );
	}

	return str_replace( '%image', $image, $output );
}
