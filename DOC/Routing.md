# How routing works

The Domain Router selects **which Page to load**; the Landing Page Module decides **how to display it**. Routing currently supports WordPress Pages (`page`).

Example: `/promo/` displays Page 42 without changing the browser address. DNS, web-server aliases and HTTPS certificates are configured separately.

## Request flow

```text
Request: example.com/promo/
              |
              v
     Find an active mapping
              |
       +------+------+
     None          Found
       |             |
       v             v
    Normal      Check target,
   WordPress    conflicts and language
                     |
                     v
              Set the Page query
                     |
                     v
              WordPress applies
              visibility rules
                     |
                     v
              Landing enabled?
                     |
              +------+------+
             Yes            No
              |              |
              v              v
           Landing         Theme
           template        template
```

A conflicting subpath keeps native content; an invalid target produces a 404 query. See the outcomes below.

`handle_parse_request()` skips admin, AJAX and requests already marked as REST. It selects the first matching active mapping in ID order.

**`apply_page_request()` changes the query:** it sets `page_id`, `pagename` and `post_type = page` before the main query runs, retaining source and translated IDs. It does not issue an HTTP redirect.

## Matching rules

| Type | What must match | Example Value |
| --- | --- | --- |
| `subpath` | Exact normalized path; host is not checked | `/promo` |
| `subdomain` | Exact normalized host; path is not checked | `promo.example.com` |
| `external` | Same host comparison as Subdomain | `campaign.example.org` |

No wildcards or prefix matches. Host mappings can match multiple paths. The router reads `HTTP_HOST`, not `X-Forwarded-Host`.

Other publicly viewable native content wins over a conflicting subpath (`get_page_by_path()` / `url_to_postid()`, then `is_post_publicly_viewable()`); drafts and private content do not. This does not protect every WordPress endpoint. Subpaths are stored decoded (`/città`); incoming paths are decoded once, copied/canonical URLs encoded again.

The form rejects invalid targets, URL schemes, control characters, invalid hostnames and values longer than 255 normalized characters. Subpaths also reject query strings, fragments and `/`; use **Settings > Reading** for the main homepage.

Only one mapping per normalized address can be active, including equivalent Subdomain/External hosts. Inactive alternatives are allowed; older duplicates are flagged for manual correction, not deleted.

## Outcome and target page

| Situation | Behavior |
| --- | --- |
| No match, including a disabled mapping | Normal WordPress handling |
| Subpath collides with other published native content | Native content wins |
| Target missing, not a Page or trashed | 404 query |
| Valid translation with landing mode enabled | Serve the translation |
| Translation missing, invalid or not a landing | Serve the source Page |
| Served Page has landing mode disabled | Keep routing, use the normal theme template |

Language comes from `?kklpm_lang=xx` or the active adapter. See [Multilingual behavior](Multilingual.md) for translation selection and inherited landing settings.

WordPress still controls visibility: anonymous visitors get a 404 for drafts/private pages; authorized users can read private pages. Password-protected landings show the WordPress password form without sending saved HTML/CSS/JS until verification.

The mapping screen flags unpublished targets and disabled landing mode without blocking saves for those conditions. Invalid targets are rejected.

## Managing mappings

Open **Landing Pages → Landing Domain Router** to add or edit mappings.

- **Edit mapping** opens the route settings, highlights its row and identifies the address being edited. **Cancel** returns to the creation form. **Edit page** opens the target Page when you have permission to edit it.
- A rejected save keeps the entered values and edit mode, unless the mapping no longer exists. Invalid Value or Page fields are marked when the error concerns them.
- **Active / Inactive** badges identify the mapping state; inactive rows are dimmed. Page status and **Landing disabled** indicators describe the target separately and do not prevent saving.
- **Disable** asks for browser confirmation; enabling a mapping does not. Disabling restores normal WordPress handling at that address.
- **Delete** opens a separate confirmation screen with the address and target Page. Confirm to remove only the mapping, or choose **Cancel**. The Page and its HTML/CSS/JavaScript are kept.

## Rendering

A singular Page with landing mode enabled uses `templates/landing-page.php`, including visits to its native permalink. Other requests keep the theme template.

| Option | Result |
| --- | --- |
| Both off | Isolated document with title and saved HTML/CSS/JS |
| Load WordPress CSS/JS | Isolated document with `wp_head()` / `wp_footer()` and enqueued assets |
| Show theme header/footer | Theme structure, including block themes; the separate asset toggle has no effect |

The HTML field does not execute blocks or shortcodes.

## Canonical

The canonical is the preferred address for search engines, with the same policy in every rendering mode:

1. A mapped request uses the **source Page's** active Canonical mapping, otherwise its native permalink, even when a translation is served.
2. A subpath Canonical mapping overridden by other native content is skipped.
3. A direct visit uses the visited Page's own Canonical mapping if present; otherwise, WordPress' canonical.

With `wp_head()`, `get_canonical_url` supplies the value to WordPress. Otherwise, the template prints the tag when available, without duplicating core output.

Separately, `redirect_canonical` prevents core redirects from leaving a served mapping. Same-path redirects on the same host, including slash normalization, remain allowed, as do moves to the home host's www/non-www variant. Unrouted requests keep native redirects; other plugins may still redirect.

## References

| File | Main responsibilities |
| --- | --- |
| [Domain Router Module](../includes/domain-router/class-kklpm-domain-router-module.php) | `handle_parse_request()`, `resolve_target_page_context()`, **`apply_page_request()`**, 404, canonical and redirects |
| [Matcher](../includes/domain-router/class-kklpm-domain-router-matcher.php) | Normalize and compare host/path |
| [Repository](../includes/domain-router/class-kklpm-domain-map-repository.php) | Store mappings and retrieve active candidates |
| [Landing Page Module](../includes/core/class-kklpm-landing-page-module.php) | `filter_template_include()` selects the template |
| [Landing template](../templates/landing-page.php) | Render content and enforce password protection |

See [Permissions](Permissions.md), [Multilingual behavior](Multilingual.md) and [Apache configuration on Linux](System%20Configuration%20With%20Apache%20On%20Linux.md).
