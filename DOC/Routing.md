# How routing works

The Domain Router selects the page; the Landing Page Module selects the template. DNS, virtual hosts and HTTPS certificates are configured separately.

## Request flow

1. On `parse_request`, the router skips admin, AJAX and requests already identified as REST.
2. It reads `HTTP_HOST` and `$wp->request`, normalizing the host and path.
3. It queries active candidates in `{prefix}kklpm_landing_domain_map` and selects the first match in ID order.
4. It checks collisions and the source page, then resolves any translation.
5. It sets the WordPress query to the resolved page, retaining both source and destination IDs.
6. WordPress applies its visibility rules; on `template_include`, the plugin selects the rendering mode.

The router rewrites the query internally without issuing an HTTP redirect. For a request it served, it also cancels a WordPress canonical redirect (`redirect_canonical`) that would leave the mapped address, so a mapping that targets the static front page keeps its address instead of moving to the home URL. Redirects that keep the same path on the same host (such as adding the final slash) or on the www/non-www variant of the home host still apply. Requests the router did not serve keep the native redirects; other components may still redirect requests.

## Matching rules

| Type | Comparison |
| --- | --- |
| `subpath` | Normalized path equals the mapping value |
| `subdomain` | Normalized host equals the mapping value |
| `external` | Same exact host comparison |

Wildcards and prefix matching are not supported. Host mappings do not distinguish paths; subpath mappings compare paths without a host constraint. `X-Forwarded-Host` is not used.

Subpath values are stored decoded (for example `/città`); the request path, which WordPress keeps percent-encoded, is decoded once before comparison. Canonical URLs and copied links encode each path segment again.

Before saving, the mapping form rejects: a target that is not an existing page outside the trash; values longer than 255 characters; URL schemes; control characters; query strings and fragments in subpaths; the root subpath `/`, which would replace the front page on every host (use *Settings > Reading* instead); hostnames with invalid labels.

Only one mapping per normalized address can be active, including equivalent Subdomain/External hosts. Create, edit and enable actions reject conflicts; inactive alternatives are allowed. Existing duplicates are listed as warnings for manual correction, without changing routing or deleting data.

For a subpath, native content other than the target page takes precedence: the check uses `get_page_by_path()` and `url_to_postid()`. This is not a general safeguard for all WordPress endpoints.

## Outcome and target page

| Situation | Behavior |
| --- | --- |
| No mapping or collision with native content | Normal WordPress handling |
| Target missing, not a Page or trashed | 404 query |
| Valid target | Query for the source page or a valid translation |
| Source without landing mode | Routing retained, diagnostic warning, and normal template if the resolved page is not a landing page |

Drafts, private pages and passwords remain subject to WordPress checks: visitors get a 404 until the page is published. The mapping screen flags these targets, in the page select and with a badge in the list, as well as targets with landing mode disabled; saving is never blocked. A missing, invalid or non-landing translation falls back to the source; see [Multilingual behavior](Multilingual.md).

The runtime method is `resolve_target_page_context()`; `resolve_target_page_id()` is a wrapper returning only the final ID.

## Rendering

A singular Page with landing mode enabled uses `templates/landing-page.php`; other requests keep the theme template.

- **Show theme header/footer**: inserts content into the theme structure, including block themes.
- **Load WordPress CSS/JS**: enables `wp_head()` and `wp_footer()` in the isolated template; it has no effect when the theme structure is enabled. If the theme does not support `title-tag`, the template prints the title itself, since `wp_head()` does not.
- Without these options, the plugin generates an isolated document with a title and the saved HTML/CSS/JS. It does not execute blocks or shortcodes in the HTML field.
- Before password verification, it shows the WordPress password form without sending protected raw content.

## Canonical

The same policy applies in every rendering mode:

1. A mapped request uses the **source page's** canonical, even when serving a translation.
2. The active mapping marked Canonical takes precedence; otherwise, the source permalink is used. A subpath mapping that native content overrides (see Matching rules) is skipped, because that address serves the native content.
3. Outside a mapped request, the visited page's own canonical mapping takes precedence if present; otherwise, the WordPress canonical is retained.

With `wp_head()`, the plugin filters `get_canonical_url` and leaves output to WordPress. In the isolated template without `wp_head()`, it prints the canonical directly using the same policy, when available. It does not add a second tag alongside the core tag.

## References

Code: `includes/domain-router/`, `includes/core/class-kklpm-landing-page-module.php`, `class-kklpm-landing-page-meta.php` and `templates/landing-page.php`.

See [Permissions](Permissions.md), [Multilingual behavior](Multilingual.md) and [Apache configuration on Linux](System%20Configuration%20With%20Apache%20On%20Linux.md).
