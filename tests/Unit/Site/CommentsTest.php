<?php
/**
 * Unit tests for Site\Comments: the routes that outlive the switched-off screens.
 *
 * @package AJR\StarterCore
 */

declare( strict_types=1 );

namespace AJR\StarterCore\Tests\Unit\Site;

use AJR\StarterCore\Site\Comments;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Tests for the feed and REST closures.
 */
class CommentsTest extends TestCase {

	protected const ROUTES = [
		'/wp/v2/comments'              => [],
		'/wp/v2/comments/(?P<id>[\d]+)' => [],
		'/wp/v2/posts'                 => [],
	];

	/**
	 * A visitor loses the comment routes and nothing else.
	 */
	public function test_a_visitor_cannot_reach_the_comment_routes(): void {
		WP_Mock::userFunction( 'current_user_can' )->with( 'edit_posts' )->andReturn( false );

		$this->assertSame( [ '/wp/v2/posts' ], array_keys( ( new Comments() )->remove_rest_endpoints( self::ROUTES ) ) );
	}

	/**
	 * The block editor's Notes are read through the same routes.
	 */
	public function test_an_editor_keeps_them_for_notes(): void {
		WP_Mock::userFunction( 'current_user_can' )->with( 'edit_posts' )->andReturn( true );

		$this->assertSame( self::ROUTES, ( new Comments() )->remove_rest_endpoints( self::ROUTES ) );
	}

	/**
	 * A comment feed is answered with a 404.
	 */
	public function test_a_comment_feed_is_closed(): void {
		WP_Mock::userFunction( 'is_comment_feed' )->andReturn( true );
		WP_Mock::userFunction( 'wp_die' )->once()->with( \Mockery::type( 'string' ), '', [ 'response' => 404 ] );

		( new Comments() )->close_comment_feeds();

		$this->assertConditionsMet();
	}

	/**
	 * Every other request, the main feed included, passes through.
	 */
	public function test_other_requests_pass(): void {
		WP_Mock::userFunction( 'is_comment_feed' )->andReturn( false );
		WP_Mock::userFunction( 'wp_die' )->never();

		( new Comments() )->close_comment_feeds();

		$this->assertConditionsMet();
	}

	/**
	 * Queries and what they get: the untouched null, or nothing.
	 *
	 * @return array<string,array{0:array<string,mixed>,1:array|int|null}>
	 */
	public function queries(): array {
		return [
			'a block asking for comments'  => [ [ 'type' => '' ], [] ],
			'a count'                      => [ [ 'type' => 'comment', 'count' => true ], 0 ],
			'comments on a post'           => [ [ 'post_id' => 1 ], [] ],
			'another plugin\'s records'    => [ [ 'type' => 'order_note' ], null ],
			'the plural spelling'          => [ [ 'type' => 'comments' ], [] ],
			'comments among other types'   => [ [ 'type' => [ 'comment', 'webmention' ] ], [] ],
			'only another plugin\'s type'  => [ [ 'type__in' => [ 'order_note' ] ], null ],
			'records on a private type'    => [ [ 'post_id' => 2, 'type' => '' ], null ],
		];
	}

	/**
	 * Visitor comments disappear; records other plugins keep as comments do not.
	 *
	 * @dataProvider queries
	 *
	 * @param array<string,mixed> $vars     Query vars.
	 * @param array|int|null      $expected Result.
	 */
	public function test_only_visitor_comments_are_hidden( array $vars, $expected ): void {
		WP_Mock::userFunction( 'get_post_type' )->andReturnUsing( static fn( int $id ) => 1 === $id ? 'post' : 'shop_order' );
		WP_Mock::userFunction( 'is_post_type_viewable' )->andReturnUsing( static fn( string $type ) => 'post' === $type );

		$query             = new \WP_Comment_Query();
		$query->query_vars = $vars;

		$this->assertSame( $expected, ( new Comments() )->no_public_comments( null, $query ) );
	}
}
