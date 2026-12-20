# Permissions

KKLPM adds capabilities to existing WordPress roles; it does not create custom roles.

## Access

| Operation | Required capabilities | Default roles |
| --- | --- | --- |
| View Overview and the landing page list | `edit_pages` | Administrator, Editor |
| Enable landing mode and change rendering options | `kklpm_manage_landing_pages` and `edit_post` on the page | Administrator, Editor |
| Edit raw HTML, CSS and JavaScript | The above, plus `unfiltered_html` | Administrator, Editor on single-site WordPress |
| Manage domain mappings and canonical selection | `kklpm_manage_domain_router` | Administrator |
| Open Landing Pages > Settings and turn the GitHub update check on or off | `update_plugins` | Administrator; super admin on multisite |

WordPress normally grants `unfiltered_html` to Administrators and Editors on single-site installations. On multisite, only Super Admins can use it; site configuration can restrict it further.

Without `unfiltered_html`, the raw fields are disabled and submitted changes to them are ignored. Landing settings remain editable with the other required permissions. Saves also check the page nonce and reject autosaves and revisions.

## Enforcement and customization

The landing module checks capabilities when registering its meta box and saving a page. The router checks its capability on the settings page and every save, delete and toggle handler. “Manage routes” links use the same router capability. In the mapping list, “Edit page” appears only when the target page exists outside the trash and the current user has `edit_post` on it.

Default capabilities are granted on activation and checked again on every `admin_init`. Administrators can grant them to other roles or users, but removing a default grant from Administrator or Editor is temporary: the next check restores it.

## Multisite and uninstall

Network activation is refused; activate separately on each site.

Uninstall removes both plugin capabilities from roles on the **current site**. It retains page metadata and the mapping table, does not remove direct user grants, and does not clean up other sites in the network.

## Code and related guides

Implementation: `includes/core/class-kklpm-plugin.php`, `class-kklpm-landing-page-module.php`, the domain-router admin class, and `uninstall.php`.

See [Routing](Routing.md) and [Multilingual behavior](Multilingual.md).
