<?php
/**
 * Unit tests for Seo\Redirects::parse().
 *
 * A bad rule here takes a page, or the whole site, away from visitors, and nothing on the
 * server reports it. These cover what is accepted, what is refused, and that every refusal
 * is reported.
 *
 * @package AJR\StarterCore
 */

declare( strict_types=1 );

namespace AJR\StarterCore\Tests\Unit\Seo;

use AJR\StarterCore\Seo\Redirects;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Tests for the redirect map parser.
 */
class RedirectsTest extends TestCase {

	/**
	 * Stand in for the two WordPress functions the parser calls.
	 *
	 * @param string $home Site address.
	 */
	protected function site( string $home = 'https://example.test' ): void {
		WP_Mock::userFunction( 'home_url' )->andReturn( $home );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static fn( string $url, int $part = -1 ) => parse_url( $url, $part )
		);
	}

	/**
	 * Every separator, status and spelling the settings screen documents.
	 */
	public function test_valid_rules_are_read(): void {
		$this->site();

		$parsed = Redirects::parse( "# a comment\n\n/old-page/ /new-page\n/Two -> /three 302\n/four,https://other.test/x\n/caf%C3%A9 /coffee" );

		$this->assertSame( [], $parsed['errors'] );
		$this->assertSame( [ '/old-page', '/two', '/four', '/café' ], array_keys( $parsed['rules'] ) );
		$this->assertSame( 301, $parsed['rules']['/old-page']['status'] );
		$this->assertSame( 302, $parsed['rules']['/two']['status'] );
		$this->assertSame( 'https://other.test/x', $parsed['rules']['/four']['target'] );
	}

	/**
	 * Lines that must be refused, each with the number of rules that survive.
	 *
	 * @return array<string,array{0:string,1:array<int,string>}>
	 */
	public function refused(): array {
		return [
			'no target'                  => [ '/only', [] ],
			'unsupported status'         => [ '/a /b 200', [] ],
			'points at itself'           => [ '/a /a/', [] ],
			'itself, uppercase host'     => [ '/a https://EXAMPLE.TEST/a', [] ],
			'two rules in a loop'        => [ "/a /b\n/b /a", [ '/a' ] ],
			'three rules in a loop'      => [ "/a /b\n/b /c\n/c /a?x=1", [ '/a', '/b' ] ],
			'a loop through a full URL'  => [ "/a https://example.test/b/\n/b /a", [ '/a' ] ],
		];
	}

	/**
	 * A refused line is reported once and leaves the other rules alone.
	 *
	 * @dataProvider refused
	 *
	 * @param string            $map  Map text.
	 * @param array<int,string> $kept Sources that must survive.
	 */
	public function test_a_refused_line_is_reported( string $map, array $kept ): void {
		$this->site();

		$parsed = Redirects::parse( $map );

		$this->assertCount( 1, $parsed['errors'] );
		$this->assertSame( $kept, array_keys( $parsed['rules'] ) );
	}

	/**
	 * A chain is not a loop, and neither is the same path on another host.
	 */
	public function test_chains_and_other_hosts_are_not_loops(): void {
		$this->site();

		$parsed = Redirects::parse( "/a /b\n/b /c\n/c https://other.test/a" );

		$this->assertSame( [], $parsed['errors'] );
		$this->assertCount( 3, $parsed['rules'] );
	}

	/**
	 * On a subdirectory install a full URL compares by its path inside the site.
	 */
	public function test_a_subdirectory_install_sees_through_a_full_url(): void {
		$this->site( 'https://example.test/blog' );

		$parsed = Redirects::parse( "/a https://example.test/blog/a\n/b https://example.test/blogger/b" );

		$this->assertCount( 1, $parsed['errors'] );
		$this->assertSame( [ '/b' ], array_keys( $parsed['rules'] ) );
	}
}
