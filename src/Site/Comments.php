<?php
/**
 * Comments — switch the whole commenting system off, properly.
 *
 * WHY THIS IS IN CORE RATHER THAN A PLUGIN
 *
 * Every build needs this and it is 60 lines. Installing Disable Comments to do it adds a
 * plugin to update forever, one more thing to audit on a security pass, and one more thing
 * that can be deactivated by someone tidying the plugins screen — at which point months of
 * spam appears on a site whose owner thought commenting was off.
 *
 * ⛔ ORDER OF OPERATIONS WHEN REPLACING THE PLUGIN ON A LIVE SITE
 * Enable this setting FIRST, confirm comments are closed, and only then deactivate the
 * third-party plugin. Doing it the other way round leaves a window where comment forms are
 * live on every post, and spam bots find a WordPress site faster than anyone expects.
 *
 * WHY "CLOSE COMMENTS" IS NOT ENOUGH ON ITS OWN
 *
 * Unchecking the discussion settings only affects NEW posts. Existing posts keep their
 * stored `comment_status`, the comment feeds keep responding, the admin menu keeps its
 * Comments item, and the REST API keeps serving /wp/v2/comments. Each is a separate switch,
 * which is why this file is longer than "one line" and why doing it by hand gets it wrong.
 *
 * TO REMOVE THIS MODULE: delete this file, delete its line in Core\Plugin::modules(), and
 * delete the `comments.*` keys from Core\Config::schema().
 *
 * @package AJR\StarterCore
 */

declare( strict_types=1 );

namespace AJR\StarterCore\Site;

use AJR\StarterCore\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Disables comments across the front end, the admin and the REST API.
 */
class Comments {

	/**
	 * Register hooks — only when the setting is on.
	 */
	public function register(): void {
		if ( ! Config::get( 'comments.disable' ) ) {
			return;
		}

		// Front end: report every post type as closed, and empty every comment list.
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'comments_array', '__return_empty_array', 20 );
		add_filter( 'get_comments_number', '__return_zero', 20 );

		// Remove comment support from every post type that declares it, so the metabox
		// and the "Discussion" panel disappear rather than merely being ignored.
		add_action( 'init', [ $this, 'remove_post_type_support' ], 100 );

		// Admin: hide the menu, the admin-bar node and the dashboard widget.
		add_action( 'admin_menu', [ $this, 'remove_admin_menu' ] );
		add_action( 'admin_init', [ $this, 'redirect_admin_pages' ] );
		add_action( 'wp_before_admin_bar_render', [ $this, 'remove_admin_bar_node' ] );
		add_action( 'wp_dashboard_setup', [ $this, 'remove_dashboard_widget' ] );

		// Feeds and REST: the two routes that keep answering after the UI is gone.
		add_action( 'template_redirect', [ $this, 'close_comment_feeds' ], 5 );
		add_action( 'template_redirect', [ $this, 'hide_comment_lists' ], 5 );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_filter( 'rest_endpoints', [ $this, 'remove_rest_endpoints' ] );

		// Do not advertise a form that cannot be used.
		add_filter( 'comments_template', [ $this, 'empty_template' ], 20 );
	}

	/**
	 * Strip comment and trackback support from all post types.
	 */
	public function remove_post_type_support(): void {
		foreach ( get_post_types( [], 'names' ) as $type ) {
			if ( post_type_supports( $type, 'comments' ) ) {
				remove_post_type_support( $type, 'comments' );
				remove_post_type_support( $type, 'trackbacks' );
			}
		}
	}

	/**
	 * Remove the Comments item from the admin menu.
	 */
	public function remove_admin_menu(): void {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Send anyone who reaches the comment screens directly back to the dashboard.
	 *
	 * Hiding a menu item does not protect the page behind it — the URL still works, and a
	 * bookmarked edit-comments.php would otherwise present a working moderation queue for
	 * a feature the site does not have.
	 */
	public function redirect_admin_pages(): void {
		global $pagenow;

		if ( in_array( $pagenow, [ 'edit-comments.php', 'options-discussion.php' ], true ) ) {
			wp_safe_redirect( admin_url(), 302, 'AJR Starter Core (comments off)' );
			exit;
		}
	}

	/**
	 * Remove the admin-bar comments bubble.
	 */
	public function remove_admin_bar_node(): void {
		global $wp_admin_bar;

		if ( $wp_admin_bar instanceof \WP_Admin_Bar ) {
			$wp_admin_bar->remove_node( 'comments' );
		}
	}

	/**
	 * Remove the dashboard "Recent Comments" widget.
	 */
	public function remove_dashboard_widget(): void {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	/**
	 * Empty the comment lists a page prints for itself.
	 *
	 * The Comments and Latest Comments blocks and the Recent Comments widget ask the database
	 * directly and never pass through `comments_array`. Added here, on template_redirect, so
	 * it only ever touches front-end pages.
	 */
	public function hide_comment_lists(): void {
		add_filter( 'comments_pre_query', [ $this, 'no_public_comments' ], 20, 2 );
	}

	/**
	 * Answer a query for visitor comments with nothing.
	 *
	 * Other plugins keep their own records as comments (WooCommerce order notes, for one), so
	 * other comment types, and comments on content that has no public page, are left alone.
	 *
	 * @param array|int|null    $data  Result so far; null lets the query run.
	 * @param \WP_Comment_Query $query The query.
	 * @return array|int|null
	 */
	public function no_public_comments( $data, $query ) {
		$public = [ 'all', 'comment', 'comments', 'review', 'pings', 'pingback', 'trackback' ];
		$asked  = array_filter( array_merge( (array) ( $query->query_vars['type'] ?? [] ), (array) ( $query->query_vars['type__in'] ?? [] ) ) );
		if ( $asked && ! array_intersect( $asked, $public ) ) {
			return $data;
		}

		$post_id = (int) ( $query->query_vars['post_id'] ?? 0 );
		if ( $post_id && ! is_post_type_viewable( (string) get_post_type( $post_id ) ) ) {
			return $data;
		}

		return empty( $query->query_vars['count'] ) ? [] : 0;
	}

	/**
	 * Answer every comment feed with a 404.
	 *
	 * Removing the feed's link from <head> does not close the feed: /comments/feed/ and each
	 * post's own /feed/ read the comments straight from the database, so until 1.0.0 old
	 * comments stayed public there after the setting said they were off. The site's main post
	 * feed is not a comment feed and is untouched.
	 */
	public function close_comment_feeds(): void {
		if ( ! is_comment_feed() ) {
			return;
		}

		wp_die(
			esc_html__( 'Comments are switched off on this site.', 'ajr-starter-core' ),
			'',
			[ 'response' => 404 ]
		);
	}

	/**
	 * Unregister the REST comment routes for everyone who cannot edit posts.
	 *
	 * ⛔ Not for editors. The block editor stores its Notes (WordPress 6.9+) as comments and
	 * reads them through /wp/v2/comments, so removing the route for everybody broke Notes on
	 * every site with this setting on. WordPress's own permission checks still apply.
	 *
	 * @param array<string,mixed> $endpoints Registered REST endpoints.
	 * @return array<string,mixed>
	 */
	public function remove_rest_endpoints( array $endpoints ): array {
		if ( current_user_can( 'edit_posts' ) ) {
			return $endpoints;
		}

		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( (string) $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Point the comments template at an empty file so a theme cannot render a form.
	 *
	 * @return string
	 */
	public function empty_template(): string {
		return __DIR__ . '/empty-comments.php';
	}
}
