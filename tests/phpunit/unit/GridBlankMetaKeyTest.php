<?php
// tests/phpunit/unit/GridBlankMetaKeyTest.php
declare(strict_types=1);

namespace BizBudding\MaiEngine\Tests\Unit;

use Brain\Monkey\Functions;
use BizBudding\MaiEngine\Tests\TestCase;
use Mai_Grid;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * A grid set to Order By "Meta Value Number" with no Meta key sorts by date.
 */
final class GridBlankMetaKeyTest extends TestCase {

	/** The query args of a grid sorted by a meta value, built without the field layer. */
	private function query_args( ?string $meta_key ): array {
		Functions\when( 'apply_filters' )->alias( fn( $tag, $value ) => $value );
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'is_singular' )->justReturn( false );

		$grid = ( new \ReflectionClass( Mai_Grid::class ) )->newInstanceWithoutConstructor();

		( new ReflectionProperty( Mai_Grid::class, 'args' ) )->setValue( $grid, [
			'post_type'        => [ 'post' ],
			'posts_per_page'   => 6,
			'offset'           => 0,
			'query_by'         => 'tax_meta',
			'orderby'          => 'meta_value_num',
			'orderby_meta_key' => $meta_key,
			'order'            => 'ASC',
			'post__not_in'     => '',
			'excludes'         => '',
			'taxonomies'       => '',
			'meta_keys'        => '',
			'date_after'       => '',
			'date_before'      => '',
		] );

		return $grid->get_post_query_args();
	}

	public static function blank_keys(): array {
		return [
			'empty'  => [ '' ],
			'spaces' => [ '  ' ],
			'null'   => [ null ],
		];
	}

	#[DataProvider( 'blank_keys' )]
	public function test_a_blank_key_sorts_by_date( ?string $meta_key ): void {
		$args = $this->query_args( $meta_key );

		$this->assertSame( 'date', $args['orderby'] );
		$this->assertSame( 'ASC', $args['order'], 'the grid keeps its order' );
		$this->assertArrayNotHasKey( 'meta_key', $args );
	}

	public function test_a_set_key_still_sorts_by_its_value(): void {
		$args = $this->query_args( 'rank' );

		$this->assertSame( 'meta_value_num', $args['orderby'] );
		$this->assertSame( 'rank', $args['meta_key'] );
	}
}
