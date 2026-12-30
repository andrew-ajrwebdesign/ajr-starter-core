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
		WP_Mock::userFunction( 'home_url' )->andReturnUsing( static fn( string $path = '' ) => $home . $path );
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
			'itself, with www'           => [ '/a https://www.example.test/a', [] ],
			'itself, with a fragment'    => [ '/a /a#top', [] ],
			'a loop with a fragment'     => [ "/a /b\n/b /a#x", [ '/a' ] ],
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

	/**
	 * On a subdirectory install a rule means the same with and without the subdirectory, and
	 * the same path on the parent site is a different page.
	 */
	public function test_a_subdirectory_rule_works_written_either_way(): void {
		$this->site( 'https://example.test/blog' );

		$parsed = Redirects::parse( "/blog/old /new\n/two /blog/three\n/about https://example.test/about" );

		$this->assertSame( [], $parsed['errors'] );
		$this->assertSame( [ '/old', '/two', '/about' ], array_keys( $parsed['rules'] ) );
		$this->assertSame( '/old', $this->call( 'normalise', '/blog/Old/?utm_source=x' ) );
	}

	/**
	 * Where a rule sends the visitor.
	 *
	 * @return array<string,array{0:string,1:string,2:string,3:string}>
	 */
	public function destinations(): array {
		$site = 'https://example.test';
		return [
			'relative'                      => [ $site, '/new', '/old', 'https://example.test/new/' ],
			'keeps the campaign'            => [ $site, '/new', '/old?gclid=1', 'https://example.test/new/?gclid=1' ],
			'its own query wins'            => [ $site, '/new?a=1', '/old?b=2', 'https://example.test/new?a=1' ],
			'fragment goes last'            => [ $site, '/new#top', '/old?gclid=1', 'https://example.test/new/?gclid=1#top' ],
			'fragment on another host'      => [ $site, 'https://other.test/x#y', '/old?b=2', 'https://other.test/x?b=2#y' ],
			'a file gets no slash'          => [ $site, '/a.pdf', '/old', 'https://example.test/a.pdf' ],
			'subdirectory'                  => [ $site . '/blog', '/new', '/blog/old', 'https://example.test/blog/new/' ],
			'subdirectory, already written' => [ $site . '/blog', '/blog/New', '/blog/old', 'https://example.test/blog/New/' ],
		];
	}

	/**
	 * The query string survives, the fragment stays last and the subdirectory appears once.
	 *
	 * @dataProvider destinations
	 *
	 * @param string $home     Site address.
	 * @param string $target   Target as typed.
	 * @param string $uri      Request.
	 * @param string $expected Full address.
	 */
	public function test_the_destination( string $home, string $target, string $uri, string $expected ): void {
		$this->site( $home );
		WP_Mock::userFunction( 'user_trailingslashit' )->andReturnUsing( static fn( string $p ) => rtrim( $p, '/' ) . '/' );

		$this->assertSame( $expected, $this->call( 'destination', $target, $uri ) );
	}

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param string ...$args Arguments.
	 */
	protected function call( string $method, string ...$args ): string {
		$ref = new \ReflectionMethod( Redirects::class, $method );
		$ref->setAccessible( true );
		return $ref->invoke( null, ...$args );
	}
}
