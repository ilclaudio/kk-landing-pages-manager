# Multilingual behavior

KKLPM does not translate content: it uses an adapter to query the active multilingual plugin. Without a recognized plugin, the Null adapter keeps the source page.

## Current support

| Plugin | Adapter behavior | Status |
| --- | --- | --- |
| Polylang | Finds the translated Page with `pll_get_post()` | Verified with native permalinks and subpath mappings |
| WPML | Finds the translated Page through `wpml_object_id` | Experimental; real integration not verified |
| TranslatePress | Keeps the same page ID | Experimental; dynamic translation not verified |
| Weglot | Keeps the same page ID | Experimental; dynamic translation not verified |
| MultilingualPress | Adapter excluded, including through the priority filter | Unsupported: requires pages on other network sites |
| None | Keeps the source | Single-language behavior |

An adapter class does not guarantee full integration with its plugin. For TranslatePress and Weglot, retaining the ID does not itself force their translation engine's language.

## Configuration

1. Activate and configure one multilingual plugin and link the page translations.
2. Create the mapping to the source page under **Landing Pages → Landing Domain Router**.
3. Check HTML, CSS, JavaScript and rendering options on each translation: they are read from the page actually served, without content fallback to the source.

The mapping form has no language field. The `lang` column in `{prefix}kklpm_landing_domain_map` remains for compatibility and does not drive routing.

A translation without an explicit landing-enabled value inherits that flag from the default-language source, when the adapter can identify it. An explicit save, including disabling landing mode, stops this inheritance. The plugin does not inherit the other fields.

## Resolution and fallback

After an exact host/path match, the router selects the language from `?kklpm_lang=xx`, when present and nonempty, or from the adapter.

A translation is used only if it is an existing Page, is not trashed and has landing mode enabled, including by inheritance. If it is missing or fails these checks, the source is retained. WordPress then handles visibility and passwords.

The resolver selects one adapter per request, in this priority order:

```text
WPML > Polylang > TranslatePress > Weglot > Null
```

The order can be changed through `kklpm_language_adapter_priority`; MultilingualPress remains excluded. Classes are in `includes/language-adapters/`.

## Manual language selection

For a `/promo` mapping to an Italian source linked to a French translation:

```text
/promo/?kklpm_lang=fr
```

The router looks up the French translation while retaining the requested address. Follow the slash convention shown by **Copy link** for the site's permalink structure.

The parameter applies to one request, without cookies or persistence. It cannot provide a translation the adapter cannot find. The path `/fr/promo/` does not automatically match `/promo`: matching is exact.

For a language switcher in the HTML field, insert ordinary links containing the parameter. Blocks and shortcodes pasted into the field are not executed. Page caching must distinguish languages and respect the parameter.

## Canonical and redirects

A translation served through a mapping declares the **mapping source's** canonical, including with `kklpm_lang`. A directly visited translation follows its own canonical policy: its canonical mapping if present, otherwise its WordPress permalink. No per-language `hreflang` is generated for mapped URLs.

The Polylang adapter suppresses `pll_check_canonical_url` only for requests marked by the router, preventing redirects to paths other than the mapping. Other requests retain Polylang's normal behavior. The other adapters do not include an equivalent verified fix.

See [Routing and canonical](Routing.md#canonical) and [Permissions](Permissions.md).
