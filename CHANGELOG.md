# Changelog

## 1.0.0

The first full release.

**Fixed**

- Custom post type: switching it on in a site's very first save left every one of its URLs answering 404. The first save now refreshes the rewrite rules like any later one.
- Custom post type: activating the plugin no longer writes rewrite rules for a post type that is switched off, and deactivating it takes its rules out.
- Comments: with comments off, the comment feeds still listed old comments. They now answer 404.
- Comments: the block editor's Notes (WordPress 6.9+) stopped working when comments were off. The comments route now stays open to people who can edit posts.
- Redirects: rules that lead back to each other (`/a` to `/b`, `/b` to `/a`) sent visitors round in circles. The line that closes the loop is now ignored and listed on the settings screen.
- Redirects: no rule matched on a WordPress install in a subdirectory.
- Tags: on WooCommerce's order-received page the tags could record the order key, which opens the order's details. The key is taken out of the address before any tag loads, and the pay-for-order page carries no tags.
- Settings: the screen no longer breaks when the redirects, WebMCP or tooling access module has been deleted.

**Changed**

- Revoking an application password is now a form submission, not a link, and the screen says whether it worked.
- The filter `ajr_starter_llms_excluded_ids` is now `ajr_starter_core_llms_excluded_ids`, so the rename steps in the README catch it.
- Redirects name the plugin in the `X-Redirect-By` header, so it is clear what sent them.
- CI also runs on PHP 8.4 and 8.5.
