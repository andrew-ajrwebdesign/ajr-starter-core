# Changelog

## 1.0.0

The first full release.

**Fixed**

- Custom post type: switching it on in a site's very first save left every one of its URLs answering 404. The first save now refreshes the rewrite rules like any later one.
- Custom post type: activating the plugin no longer writes rewrite rules for a post type that is switched off, and deactivating it takes its rules out.
- Comments: with comments off, the comment feeds still listed old comments. They now answer 404.
- Comments: the block editor's Notes (WordPress 6.9+) stopped working when comments were off. The comments route now stays open to people who can edit posts.
- Redirects: rules that lead back to each other (`/a` to `/b`, `/b` to `/a`) sent visitors round in circles. The line that closes the loop is now ignored and listed on the settings screen.
- Redirects: on a WordPress install in a subdirectory, a rule only matched when its old address included the subdirectory. It now matches with or without it, for both addresses.
- Redirects: a new address with a `#fragment` got its slash and query string after the fragment, and could loop.
- Renaming: following the README's steps gave a plugin that could not find its own classes. The namespace step is corrected, and CI now does the rename and checks that the result loads.
- Comments: the Comments and Latest Comments blocks and the Recent Comments widget still showed old comments.
- Tags: on WooCommerce's order pages the tags could record the order key, which opens the order's details. It is taken out of the address and the referrer before any tag loads. The pay-for-order page carries no tags, so a campaign link straight to that page is not credited.
- Settings: the screen no longer breaks when the redirects, WebMCP or tooling access module has been deleted.

**Changed**

- Revoking an application password is now a form submission, not a link, and the screen says whether it worked.
- The filter `ajr_starter_llms_excluded_ids` is now `ajr_starter_core_llms_excluded_ids`, so the rename steps in the README catch it.
- Tags always load at once on WooCommerce's order-received page, even when they are set to wait for the first interaction.
- Tooling access lists when each password was created, and says so when a new one can no longer be shown.
- One less database query on every request, and most page views no longer read the whole redirect map.
- Redirects name the plugin in the `X-Redirect-By` header, so it is clear what sent them.
- CI also runs on PHP 8.4 and 8.5.
