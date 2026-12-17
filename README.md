# Hungry Nuggets WordPress Toolkit

Hungry Nuggets' internal WordPress toolkit: a set of modules that can be switched on and off from **Settings > HN Toolkit**.

Built and maintained by [Hungry Nuggets](https://hungrynuggets.com) for internal and client WordPress sites.

---

## Modules

The **Settings > HN Toolkit** page opens on a dashboard: one card per module (icon, name, description, *Réglages* link, on/off switch). The switch posts a form and reloads the page, so tabs and menus that depend on the active modules are refreshed. **An inactive module loads no code.**

| Module | Option (bool) | Default | Settings |
|--------|---------------|---------|----------|
| Conversion WebP / AVIF | `hn_module_image_optimizer` | on | Settings > Media |
| Désactiver les commentaires | `hn_disable_comments` | off | — |
| Désactiver les articles (blog) | `hn_disable_posts` | off | — |
| Désactiver les pages d'auteurs | `hn_disable_author_pages` | off | — |
| Désactiver les pages de médias | `hn_disable_media_pages` | off | — |
| Ordre manuel | `hn_module_ordre_manuel` | off | HN Toolkit > Ordre manuel |
| Schéma entreprise locale | `hn_module_schema_local` | off | HN Toolkit > Schéma entreprise locale |
| Sécurité | `hn_module_securite` | off | HN Toolkit > Sécurité |
| Garde-fous SEO Breakdance | `hn_module_seo_breakdance` | off | HN Toolkit > SEO Breakdance |
| Admin et marque blanche | `hn_module_admin` | off | HN Toolkit > Admin |
| Polices locales et GSAP | `hn_module_polices_gsap` | off | HN Toolkit > Polices et GSAP |
| Cookies et Consent Mode v2 | `hn_module_cookies` | off | HN Toolkit > Cookies |
| Mises à jour LW SEO | `hn_module_lw_seo_updater` | on | — |
| Import / export de la configuration | `hn_module_config` | on | HN Toolkit > Import / export |

Modules that existed before 1.4.0 keep their original option and default, so updating from 1.3.x changes nothing on a site.

### Conversion WebP / AVIF

- **Format conversion** — JPEG, PNG, GIF → WebP or AVIF on upload. The original file is replaced.
- **Alpha channel preservation** — PNG with transparency is converted via GD to preserve the alpha channel correctly.
- **Configurable via admin** — Format, quality (%), and max dimension (px) are set in Settings > Media.
- **MIME type bug workaround** — Correctly detects image type via file extension, bypassing a WP 6.9.x bug that misdetects JPEG as `image/avif`.
- **Thumbnail only** — Only the `thumbnail` intermediate size (150×150 crop) is generated.
- **Bulk regenerate** — Converts the existing library from Settings > Media.

### Ordre manuel

For each post type ticked in *HN Toolkit > Ordre manuel* (public, non-hierarchical types):

- the admin list is sorted by `menu_order` then date, with an « Ordre » column and a drag handle;
- rows are reordered by drag and drop (`jquery-ui-sortable`); each drop renumbers the **whole** list 1..N (saved in AJAX: nonce + `edit_post` capability on every ID);
- drag and drop is only enabled on the full list (no search, filter, status or column sort), shown on a single page;
- optional per type, off by default: *Appliquer l'ordre au site* sorts public queries of that type that have no explicit `orderby`.

Hooks for site code:

```php
// After a new order is saved (IDs in their new order, position 1 first).
add_action('hn_toolkit_ordre_enregistre', function (array $ids, string $post_type) { /* sync a custom field… */ }, 10, 2);

// Sort used in the admin list and on the site. The secondary key orders items
// that have no number yet: make it match the current order of the site.
add_filter('hn_toolkit_ordre_tri', function (array $orderby, string $post_type) {
    return ['menu_order' => 'ASC', 'date' => 'DESC'];
}, 10, 2);
```

After saving, the plugin runs `clean_post_cache()` on each post and `do_action('litespeed_purge_all')`.

### Sécurité

Brings into the Toolkit the hardening that was added by hand on the fleet after the « lost password » botnet of 26/08/2026 (the bot read `/wp-json/wp/v2/users` to harvest logins, then replayed them on `wp-login.php?action=lostpassword`). Off by default: a site that receives the update changes nothing. Each protection is a separate checkbox in *HN Toolkit > Sécurité* (option `hn_securite`, **not** in the config export: the agency whitelist must not travel between sites unnoticed). WP-CLI and cron are never restricted.

| Sub-option | Key | Default once the module is on | Replaces |
|---|---|---|---|
| Close the user list | `users` | on | `hn-hardening-users.php` |
| No reset e-mail for administrators | `reset` | on | FluentSnippets « Bloquer réinitialisation mot de passe (admins) » |
| 3 reset requests per hour, per IP and per account | `limite` | on | `hn-limit-reset.php` |
| File lock (agency whitelist) | `verrou` | off | `hn-lock-file-mods.php` |
| E-mail login code for administrators | `deuxfa` | off | `hn-2fa-admins.php` + Two Factor plugin |
| Alert on new administrator | `alerte` | off | `hn-alertes-securite.php` (creation / promotion part) |

- **Close the user list**: wraps the `permission_callback` of the GET `/wp/v2/users*` routes (filter `rest_endpoints`). Not `rest_pre_dispatch`: ACF / SCF hooks it and returns NULL unconditionally, which silently discards any earlier short-circuit (site looks protected, still answers 200). Anonymous: 401; logged in without `edit_posts` / `list_users`: 403; `edit_posts` keeps access (Gutenberg author selector). `/wp/v2/users/me` is left alone. Numeric `?author=N` returns a 404 for anonymous visitors (no 301, it would leak the slug). The `users` provider is removed from the core sitemap (`wp_sitemaps_add_provider`).
- **No reset e-mail for administrators**: `send_retrieve_password_email` returns false for protected roles. Core reads it *before* the key is generated, so the visitor gets the normal « check your e-mail » answer, no key is written and no mail is sent (works for every form using `retrieve_password()`, Breakdance included). WooCommerce: `woocommerce_email_enabled_customer_reset_password` (checked by reading WooCommerce's code, not tested: WooCommerce generates the key before the e-mail step, so a key is written but never sent). `allow_password_reset` is deliberately not used: its « not allowed for this user » message confirms the account exists. Protected roles: filter `hn_toolkit_securite_roles_reset` (default `['administrator']`; the old snippet also covered `editor` and `shop_manager`).
- **Rate limit**: `lostpassword_post` (core, WooCommerce, Breakdance), transients `hn_lp_ip_<md5>` and `hn_lp_u_<ID>`, 1 h. A logged-in user with `edit_users` sending a link from the users list is not counted. Client IP (`hn_securite_ip()`): `REMOTE_ADDR`, except when the connection comes from a known proxy. From a Cloudflare IP (official IPv4 and IPv6 ranges embedded, filter `hn_securite_cloudflare_ips`) the IP is read from `CF-Connecting-IP`. From a proxy listed in the filter `hn_securite_trusted_proxies` (CIDR, empty by default, e.g. the Traefik of the Coolify dev sites) it is the last entry of `X-Forwarded-For`. Each header value is validated with `FILTER_VALIDATE_IP`, and a forged header from any other address is ignored. Behind an undeclared proxy, every visitor shares one bucket.
- **File lock**: `user_has_cap` removes `install_*`, `upload_*`, `update_*`, `delete_*` for plugins and themes, `edit_plugins`, `edit_themes` and `update_core` from accounts outside the whitelist (e-mail domain, default `hungrynuggets.com`, plus a list of logins). Same list as `hn-lock-file-mods.php`. While the lock is on, a non-whitelisted account can neither deactivate the Toolkit (`map_meta_cap` on `deactivate_plugin`) nor change `hn_securite` / `hn_module_securite` (dashboard switch, settings, config import: `pre_update_option_*`). Saving the lock is refused if the current account is not itself whitelisted. **FluentSnippets** needs `install_plugins`: its menu disappears for non-whitelisted accounts (warning on the settings tab when it is active). Limits: an administrator can still change another account's e-mail; leave the domain empty and list logins for a stricter whitelist. Unlike a mu-plugin, the Toolkit can still be deleted over FTP / SSH.
- **E-mail login code**: after a successful password login (`wp_login`, last priority) of an administrator with a valid e-mail, the new session is destroyed, a 6-digit code (hashed in user meta `_hn_securite_2fa`, 10 min, 5 attempts) is e-mailed and the user is sent to `wp-login.php?action=hn_code`. At most 5 codes per account per hour (transient `hn_2fa_n_<ID>`), otherwise someone holding the password could request codes endlessly and flood the mailbox. Not tested with Plesk WP Toolkit one-click login. Application passwords and XML-RPC do not go through `wp_login` and are not covered. Lockout recovery: `wp option patch update hn_securite deuxfa 0`. If the Two Factor plugin is active, this part stays off.
- **Alert**: e-mail to the configured address (default: site admin e-mail) on `user_register`, `set_user_role`, `add_user_role` when the role becomes `administrator`, once per account and request.

**Duplicates**: if the old mu-plugin (detected by file in `WPMU_PLUGIN_DIR`) or the published snippet (`@status: published` in its storage file, even if FluentSnippets itself is inactive) is still there, the matching part stays inactive and the settings tab says so. To switch a site over: install the Toolkit, turn the module on, tick the options, then delete the old file **as the subscription user** (or deactivate the snippet in FluentSnippets); the module takes over on the next request.

### Garde-fous SEO Breakdance

Brings into the Toolkit the SEO fixes added by hand on Breakdance sites of the fleet. Off by default. Each part is a separate checkbox in *HN Toolkit > SEO Breakdance* (option `hn_seo_breakdance`, not in the config export: whether a site has a search or paginated pages is site-specific). Each SEO plugin hook is registered independently and is inert when that plugin is absent, so Rank Math and LW SEO can coexist during a migration.

| Sub-option | Key | Default once the module is on | Replaces |
|---|---|---|---|
| Duplicate `/page/N/` on the static front page | `accueil` | on | `hn-seo-canonical-fixes.php` (funerailles.eu), `e2-seo-guards.php` (hippotherapie-lentredeux.be), pagination part of `gd-seo.php` (gdhome-solutions.be) |
| Same on other static pages | `pages` | off | none |
| Answer: `301` to the URL without pagination, or `404` | `mode` | `301` | |
| Rank Math: rendered Breakdance content for score and link counter | `rendu` | on | `hn-seo-breakdance.php` (orthochatelain.com) |
| Rank Math: term robots « index » wins over « noindex empty archives » | `robots_terme` | on | `hn-seo-term-robots-override.php` (orthochatelain.com) |
| Remove SearchAction from the WebSite schema | `searchaction` | off | `nook-seo.php` (getnook.eu, SearchAction line only) |

- **Duplicate pagination**: on a static page (`is_page()`, which includes the static front page), `/page/N/` and `?paged=N` answer 200 with the page content and a canonical to the page (GSC « Autre page avec balise canonique correcte »). `template_redirect` priority 1 (before `redirect_canonical`, so `?paged=3` is one hop): 301 to the page URL, other query args (utm, gclid) kept; or `set_404()` + 404 status, the site's own 404 template (Breakdance or theme) renders. Archives, the posts page, a « latest posts » front page and search are never touched (their pagination is real). A page whose own Breakdance tree, or a Global Block it embeds (stored type `EssentialElements\Globalblock`, compared case-insensitively), contains a Post Loop / Posts List with `pagination` other than `none`, or whose content has `<!--nextpage-->` or a core Query Loop pagination block, is left alone; unreadable Breakdance data counts as paginated. A loop placed in a Breakdance **template** is not detected: filter `hn_seo_bd_pagination_reelle` (`bool $reelle, int $post_id`). Previews and Breakdance builder requests are skipped.
- **Rendered content (Rank Math)**: Rank Math reads raw `post_content`, empty on a Breakdance page, so the score stays « N/A » and the link counters at 0. The page is fetched from the site itself (`wp_remote_get` of the permalink, `sslverify` from `https_local_ssl_verify` like core loopbacks), reduced to its `<main>` (header, footer, nav, scripts, styles, SVG removed) and cached in post meta `_hn_seo_bd_html`, with a hash of `_breakdance_data` + `post_modified` (`_hn_seo_bd_hash`); a page rendered empty keeps its hash (no new render until it changes), a failed request keeps the previous render. The HTTP render only happens in Rank Math's score recalculation tool, WP-CLI and cron; elsewhere (front end, save) the cache is served, even stale, and a single cron render is scheduled (`hn_seo_bd_rendre`, also scheduled whenever `_breakdance_data` changes while Rank Math is active). When Breakdance's maintenance mode is on, the request carries the logged-in admin's cookie, or a 5-minute cookie of the first administrator (WP-CLI, cron), only to the site's own host and without following redirects; never otherwise (this path was not exercised on the template, whose maintenance mode is off).
  - Rank Math: `rank_math/recalculate_score/data` (score in the list instead of N/A) and `rank_math/links/content` (link counters). The score itself is computed in JavaScript: run `wp hn-toolkit seo render --links`, then *Rank Math > Status & Tools > Database Tools > Recalculate SEO scores*.
  - LW SEO and Slim SEO: nothing to feed, they have no content analysis. For LW's Markdown version (`?format=md`, `llms-full.txt`), a page with its own Breakdance tree already gets the rendered content through `the_content` (identical output with or without feeding `lw_seo_markdown_source_html`, tested on the template), so the module does not hook it.
  - WP-CLI: `wp hn-toolkit seo render [--force] [--links]`.
- **Term robots (Rank Math)**: Rank Math applies `noindex_empty_taxonomies` after the term setting, so an archive without posts but with real content could not be indexed. `rank_math/frontend/robots` priority 99: a term whose `rank_math_robots` contains `index` drops `noindex`. The Rank Math taxonomy sitemap still omits empty terms. **LW SEO** has a per-term noindex flag only, and no « noindex empty archives » setting: nothing to override. (A site that recreated that rule in a mu-plugin, e.g. `hn-lw-compat.php` `noindex_empty_terms`, handles it there.)
- **SearchAction**: Rank Math `rank_math/json_ld/disable_search`; Slim SEO `slim_seo_schema_searchaction_enable`; LW SEO `lw_seo_schema_node` for versions that have it, and for 1.9.x (no schema filter) LW's `wp_head` priority-99 output is buffered between priorities 98 and 100: each JSON-LD script containing a SearchAction is decoded, `potentialAction` is removed from the WebSite node only, and the script is re-encoded with LW's own flags. Unreadable JSON or an unexpected buffer level leaves the output untouched. Tested with LW SEO 1.9.9 and Rank Math 1.0.285; the Slim SEO hook was checked in its source (4.11.8), not run.

**Duplicates**: same rule as *Sécurité*: if one of the old mu-plugins listed above is present (file in `WPMU_PLUGIN_DIR`; for `gd-seo.php`, `e2-seo-guards.php`, `nook-seo.php` only when it contains the matching code), that part stays inactive and the settings tab says so. Remove the old code (or only the relevant lines of a file that does more) as the subscription user; the module takes over on the next request.

### Admin et marque blanche

Brings into the Toolkit the admin tweaks done by hand (mu-plugins, FluentSnippets) or with the White Label plugin on the fleet. Off by default. Each part is a separate checkbox in *HN Toolkit > Admin* (option `hn_admin`, not in the config export: hidden menu slugs depend on each site's plugins, and the agency list must not travel unnoticed, same reason as `hn_securite`).

**Clients vs agency**: one rule, no per-role matrix. Agency accounts = e-mail on the agency domain (default `hungrynuggets.com`) or a listed login; they always see everything. Every other account, whatever its role, is a client. Hiding is cosmetic: an admin URL typed by hand still works according to the account's WordPress capabilities. Nothing is blocked or redirected, and the only submenu removed is *Réglages > HN Toolkit* (option `toolkit`); Réglages keeps many other submenus, so the Kaleo case (a role left with a single submenu gets a 403) cannot happen.

| Sub-option | Key | Default once the module is on | Applies to | Replaces |
|---|---|---|---|---|
| Menu order: Media right after Appearance, Rank Math, SCF and LW Plugins at the bottom | `ordre` | on | everyone | `archipel-admin-menu-order.php` (archipel.be); menu part of `jmd-admin-menu.php` (lesconstructionsjmd, dev) only partly (its custom head order is not reproduced) |
| Hide checked side menus and admin bar entries | `masquer` (+ `menus`, `barre`, `barre_autres`, `toolkit`) | off | clients | White Label « Menus » (top-level menus only), FluentSnippets « Masquer les menus RankMath » (funerailles.eu, which hides for everyone) |
| « Articles » renamed « Actualités » | `actualites` | off | everyone | label part of `rename-posts-to-actualites.php` (archipel.be; the file also decodes SCF labels, keep that part) |
| Featured image column | `colonne_image` | on | everyone | FluentSnippets « Add Featured Image Column » (lesaubergesdejeunesse.be, wetrademotors.com), `membres-admin.php` (archipel.be, `membre` only) |
| Sortable « Modifié le » column | `colonne_modifie` | on | everyone | `lemef-admin-modified-column.php` (lemef.be) |
| Hide editor boxes (`boites`: `extrait`, `etiquettes`, `categories`, `discussion`, `champs`) | `metaboxes` | off | clients | UI part of FluentSnippets « Hide metabox » (lesaubergesdejeunesse.be) |
| Login page: logo (default: bundled HN logo), link, name, button colour | `connexion` (+ `logo`, `lien`, `nom`, `couleur`) | on | login page | White Label « Login » (logo, business name and URL, button colour) |
| Admin footer credit, HN logo instead of the WordPress logo in the admin bar | `pied` (+ `pied_texte`, `pied_lien`) | on | everyone | White Label « Visual tweaks » (`admin_footer_credit`, `admin_remove_wp_logo`) |
| Classic editor and classic widgets | `classique` | off | everyone | Classic Editor, Classic Widgets |

- **Menu order**: `custom_menu_order` + `menu_order` (priority 20), slugs only, no float positions. Filter `hn_admin_menus_en_bas` (`string[]`) to send other menus to the bottom.
- **Hiding**: `remove_menu_page()` on `admin_menu` priority 99999 and `WP_Admin_Bar::remove_node()` on `wp_before_admin_bar_render` priority 99999 (admin and front end). The settings tab lists the top-level menus and admin bar entries as registered on that page (before hiding); slugs saved but no longer registered stay listed. Front-only admin bar entries (Breakdance, Customize) are typed by ID. *Réglages > HN Toolkit* is hidden from clients too (`toolkit`, on by default). **Lock-out guard**: hiding is not saved if the account saving the form is not an agency account under the submitted settings.
- **Columns**: added on `load-edit.php` for the current post type, and on `wp_ajax_inline-save` priority 0 for the row re-rendered by Quick Edit (`manage_{type}_posts_columns` priority 20). Image after the checkbox, only for types that support `thumbnail`; « Modifié le » after Date, sorted by `modified`. If the list already has an equivalent column (`featured_image`, `thumbnail`, `thumb`, `membres_thumb`, `image`, `modified`, `last_modified`, `date_modified`), the module does not add its own.
- **Editor boxes**: classic editor `remove_meta_box()` (`add_meta_boxes` priority 99); block editor `removeEditorPanel()` of `core/editor` (fallback `core/edit-post`), which hides the panel without touching the account's preferences. Taxonomies and data are untouched.
- **Login page**: inline CSS on the `login` style, `login_headerurl`, `login_headertext`. With LiteSpeed Cache, `wp-login.php` can be served from cache: purge after switching this part on or off. Logos: `assets/hn-logo.svg` (grey, login page) and `assets/hn-logo-blanc.svg` (white, admin bar), copied from hungrynuggets.com.
- **Not covered** (still White Label only): dashboard widgets removal, hidden plugins in the plugin list, admin colour schemes, « Howdy » text, login background image and layout, hidden submenus, WordPress version removal on the front end.

**Duplicates**: same rule as *Sécurité*. A part stays inactive and the tab says so when: `ordre`, `archipel-admin-menu-order.php` or `jmd-admin-menu.php` (with `menu_order`) in mu-plugins; `actualites`, `rename-posts-to-actualites.php` (with `post_type_labels_post`) or `jmd-admin-menu.php`; `connexion`, `pied`, `masquer`, White Label active with *enable white label* on and the matching setting filled; `masquer`, a published FluentSnippets file `*masquer-les-menus*`; `classique`, Classic Editor active. Plugin state is read from `active_plugins`, so the check works on `wp-login.php`.

### Polices locales et GSAP

Serves from the site the files Breakdance fetches from third parties, so a page makes **no request to Google Fonts or unpkg** (GDPR: the visitor's IP is no longer sent to a third party before consent; performance: one origin less on the rendering path). Off by default. Each part is a separate checkbox in *HN Toolkit > Polices et GSAP* (option `hn_polices_gsap`, not in the config export: preloaded files depend on each site's fonts).

| Sub-option | Key | Default once the module is on | Replaces |
|---|---|---|---|
| Breakdance Google Fonts served locally | `polices` | on | Inter part of `nook-selfhost.php` (getnook.eu), Geist part of `e4b-site.php` (e4b.team) |
| Keep only the `latin` and `latin-ext` subsets | `latin` | on | |
| GSAP + ScrollTrigger served locally | `gsap` | on | `hn-gsap-local.php` (gdhome-solutions.be), GSAP part of `hn-perf-hints.php` (hungrynuggets.com), of `nook-selfhost.php` and of `e4b-site.php` |
| Preloaded font files (max 6) | `precharger` | none | `wp_head` preload of `nook-selfhost.php` and `e4b-site.php` |
| Preconnect origins (max 10) | `origines` | none | TermsFeed preconnect of `hn-perf-hints.php` |

- **Storage**: `wp-content/uploads/hn-toolkit/polices/` (per-family fragments in `familles/`, woff2 in `fichiers/<family>/`, one `site-<hash>.css` per family combination) and `wp-content/uploads/hn-toolkit/gsap/<version>/`. Files are **never deleted** when the module or a part is switched off, nor when the plugin is removed: a cached page that still points to them keeps working. *Supprimer les copies des polices* (tab) removes the font copies only.
- **Never during a visitor's request**: the filters only check `is_file()`. A font or GSAP file that is not copied yet keeps its original URL (rendering unchanged, but the third-party request is still made), is queued in `hn_polices_gsap_attente` and a single cron event `hn_polices_gsap_preparer` is scheduled. After a failed copy, rescheduling waits 15 minutes (transient `hn_pg_pause`). *Préparer maintenant* (tab) and `wp hn-toolkit polices preparer` copy immediately every family found in Breakdance's global and per-post dependency caches and the GSAP version Breakdance uses. Those caches are the list of fonts in use: before the module clears them (see GSAP) it queues their families, and when they are empty the preparation loads the home page once (loopback, page cache bypassed) to rebuild them. On Plesk, run the command as the subscription user (`su -s /bin/bash <user> -c "cd httpdocs && wpa hn-toolkit polices preparer"`), otherwise the copies belong to root.
- **Fonts**: filter `breakdance_google_fonts_url` priority 20. The URL is split into its `family=` parameters (kept raw: `parse_str` would keep one family and alter `+`). Each family is fetched alone from `fonts.googleapis.com` with a recent Chrome user agent (woff2, one `@font-face` per subset) and the stylesheet is kept as is (weights, variable axes such as `opsz`/`wdth`, `font-display`, `unicode-range`); only the `url()` are rewritten to the local woff2. With *latin* on, only the `latin` and `latin-ext` blocks are kept; the unnamed numbered slices of Japanese, Chinese and Korean fonts are dropped when the font has a named `latin` block. Only `fonts.googleapis.com` and `fonts.gstatic.com` are fetched (`wp_safe_remote_get`), each file must start with the `wOF2` signature. The combined stylesheet is built from the local fragments (no network) and served with `?ver=<mtime>`. Google Fonts are under free licences (OFL, Apache, UFL): self-hosting is allowed. Breakdance custom fonts (uploaded in Breakdance) are already local and untouched. Fonts are fetched with CORS: the uploads URL must be on the same origin as the pages (it is on a standard install; check a site whose uploads are served from another host). A single-weight family (display fonts) is flagged in the tab: above that weight the browser fakes bold, exactly as with Google.
- **GSAP**: filter `breakdance_reusable_dependencies_urls` priority 20. Any `https://unpkg.com/gsap@X.Y.Z/dist/<file>.min.js` is swapped for the local copy of the **same version**, all or nothing (never a local GSAP with a remote ScrollTrigger). A version is copied only if unpkg and jsDelivr return byte-identical files (sha256). Breakdance freezes script URLs in its CSS cache (post meta `_breakdance_dependency_cache`, global option `dependency_cache`): the module clears it (`Breakdance\Render\clearAllCssCachesAndDeleteCachedFiles()`) when the GSAP part changes state (option `hn_polices_gsap_bd`), when the module is switched off, and after a new version is copied. Breakdance rebuilds it page by page on the next visit.
- **Preload**: `<link rel="preload" as="font" type="font/woff2" crossorigin>` at `wp_head` priority 1, with exactly the URL the local stylesheet resolves to (otherwise the font is downloaded twice). Only latin files are offered. Skipped while another font filter (old code) is hooked.
- **Preconnect**: `wp_resource_hints` priority 20 adds the listed origins (`scheme://host[:port]` only) and removes hints to `fonts.googleapis.com` / `fonts.gstatic.com` (fonts part on) and `unpkg.com` (GSAP part on).
- **Caches**: after a copy, `do_action('litespeed_purge_all')`, `hn_cache_demander_purge()` when the nginx flag mu-plugin is present, then `do_action('hn_toolkit_polices_gsap_copies')`.
- **Not covered**: Google Fonts enqueued outside Breakdance (`wp_enqueue_style`, e.g. `inkori-pistes.php`), GSAP loaded by site code from another CDN (e.g. cdnjs 3.12.5 in `inkori-motion.php`), Elementor fonts (Elementor has its own local fonts setting), the Breakdance builder's own interface font (admin only).

**Duplicates**: the module only touches URLs that still point to `fonts.googleapis.com` or `unpkg.com`, after the mu-plugins (priority 20). An old mu-plugin that already does the job keeps it, without conflict. The tab lists it (known files above, checked for the matching code, plus any other function hooked on the same filter, located by reflection) so it can be removed; then click *Préparer maintenant*.

Tested on the template (Breakdance 3.0.3, Bricolage Grotesque + Geist Mono variable fonts, temporary page with entrance animations): zero request to Google Fonts or unpkg in a headless Chrome network log on 3 pages × 2 widths, local CSS without `gstatic`, woff2 served as `font/woff2`, GSAP 3.12.2 sha256 identical to unpkg, animated elements visible, screenshots before/after identical to the pixel (ImageMagick `compare -metric AE` = 0), preloaded file fetched once without console warning. Static family (Poppins, 9 weights + italics: 36 latin files) and single-weight display family (Dela Gothic One, 2 files instead of 120 with the CJK slices, faux bold at 600) rendered identical to Google to the pixel. Activation then immediate `wp hn-toolkit polices preparer` with no visit: everything copied (2.4 s). Copy by the natural WP-Cron after a first visit: about 15 s.

### Cookies et Consent Mode v2

The HN cookie banner (TermsFeed 4.2.0 + Google Consent Mode v2) as a module, replacing the snippets copied site by site (« HN Consent Default », « HN Cookie Banner », « HN Cookie Policy Shortcode », Google Maps and Mailchimp gates, Breakdance footer custom code). Off by default. Each part is a separate checkbox in *HN Toolkit > Cookies* (option `hn_cookies`, not in the config export: name, colours and policy text are specific to each client).

| Part | Key | Default once the module is on | Replaces |
|---|---|---|---|
| Consent Mode v2 default « all denied » | `defaut` | on | snippet « HN Consent Default », section 2 of the banner snippet / Breakdance footer |
| TermsFeed banner + consent listener + « Gérer les cookies » link | `banniere` | on | snippet « HN Cookie Banner », Breakdance footer custom code |
| Third-party embeds blocked before consent | `iframes` + `maps`, `youtube`, `mailchimp` | on | « HN Google Maps gate », « HN Gate Mailchimp MC.js », Breakdance header `hn-map-gate` |
| `[hn_cookie_policy]` shortcode | `politique` | on | snippet « HN Cookie Policy Shortcode » |

Banner settings: language (`auto` follows the page locale, TranslatePress / WPML / Polylang, falls back to `fr`), site name (default: blog name), privacy policy URL (default: the WordPress privacy page, then the `politique-de-confidentialite` page), main button colour, optional gradient end (also used for the outline of the other buttons), button text colour, font (default: inherit), extra CSS.

- **Default**: `wp_head` priority 0, before GA4 / GTM4WP / Site Kit / Rank Math (a plugin can do it, a FluentSnippets snippet cannot: priorities below 1 are clamped to 10). Same values as the validated snippet. The stored choice (cookie `cookie_consent_level`, only when `cookie_consent_user_accepted=true`) is replayed **in JS right after the default**, so the first tag of the page already sees it, and the output stays identical for every visitor (page cache safe). Wrapped in `<!--noptimize-->` and marked `data-no-optimize data-no-defer data-cfasync="false" nowprocket`.
- **Banner** (`wp_footer` priority 20): TermsFeed config of the HN template (`express`, `simple`, `light`, `strictly-necessary` on load, reject button shown). `cc_userConsentSaved` (reason `choice`) sends the full state (granted **and** denied) to Consent Mode, Clarity (`consentv2`) and the Meta pixel (`fbq('consent')`); `_ga`, `_gid`, `_gat` cookies are deleted when analytics is denied. The replay runs here only when the default part is not the module's. `cookieconsent.run()` waits for TermsFeed (poll, 5 s max) and for the DOM (`readyState` guard: Autoptimize / defer safe). Mapping: `tracking` → `analytics_storage`; `targeting` → `ad_storage`, `ad_user_data`, `ad_personalization`; `functionality` → `functionality_storage`, `personalization_storage`. Filter `hn_cookies_termsfeed` (TermsFeed config array).
- **« Gérer les cookies » link**: any element with id `open_preferences_center` or class `hn-cookie-reopen` (menu item: « Classes CSS » field) opens `cookieconsent.openPreferencesCenter()` (`closest()`, so a click on a child span works). Shortcode `[hn_gerer_cookies texte="…"]`, always registered when the module is on.
- **Third-party embeds**: Google Maps and YouTube (incl. youtube-nocookie) wait for `functionality`, Mailchimp (`list-manage.com`, `mailchi.mp` iframes, inline `<script id="mcjs">`) for `targeting`. Server side (`template_redirect` output buffer, priority 1): matching iframes get `data-hn-src` instead of `src` (+ `hidden`), `#mcjs` becomes `type="text/plain" data-cookie-consent="targeting"` (TermsFeed runs it after consent). The rewrite does not depend on the visitor (page cache safe); a PCRE failure returns the page untouched. Client side (head, before the body is parsed): iframes created in JS are caught **before insertion** (iframe `src` setter, `setAttribute`, `appendChild` / `insertBefore` / `append`…, `innerHTML` / `outerHTML` / `insertAdjacentHTML` strings), a `MutationObserver` handles the rest, a « Gérer mes cookies » placeholder replaces each blocked embed, and embeds load on consent (and unload on withdrawal) without a page reload. Placeholder texts in fr / nl / en / de (filter `hn_cookies_textes`). Filter `hn_cookies_services` adds a service: `['vimeo' => ['nom' => 'Vimeo', 'categorie' => 'functionality', 'motif' => '^(?:https?:)?//player\.vimeo\.com/']]` (regex without delimiters, valid in PHP and JS, no `#`).
- **Policy**: `[hn_cookie_policy]` prints the site's own HTML (*Contenu propre au site*) or a standard French text (categories, cookie table, consent, browser settings, link to the privacy policy). The table always lists the TermsFeed cookies (365 days, measured); add rows in *Cookies du site* (`name | provider | purpose | duration | category`). The standard text must be reviewed for each client.
- **Contexts**: nothing is printed in the admin, AJAX, REST, cron, feeds, embeds, robots or the Breakdance builder (`?breakdance`, `?breakdance_iframe`).
- **Caches**: saving the tab calls `litespeed_purge_all`, `hn_cache_demander_purge()` when the nginx flag mu-plugin is present, then `do_action('hn_toolkit_cookies_purge')`. Other page caches must be purged by hand.

**Duplicates (never two Consent Mode defaults)**: detection is static, since the module prints at priority 0, before any snippet. Sources read: published FluentSnippets snippets (only when `easy-code-manager` is active), active Code Snippets rows, Breakdance header and footer custom code, `wp-content/mu-plugins/*.php`. Per part: `'consent', 'default'` → default; `termsfeed.com/public/cookie-consent` or `cookieconsent.run(` → banner; `data-hn-src`, `data-hn-map-src`, `hn-map-gate` or a gated `#mcjs` → embeds; a third-party banner script (`cdn-cookieyes.com`, Cookiebot, iubenda, Termly, Cookie-Script) pauses the three parts. An active banner plugin (CookieYes, Complianz, Cookiebot, Cookie Notice, Real Cookie Banner, GDPR Cookie Compliance, iubenda, Termly, CookieAdmin, Borlabs) pauses the three parts. An existing `[hn_cookie_policy]` shortcode (registered before `wp_loaded`) pauses the policy part. A paused part prints nothing and the tab names the source. The result is stored in `hn_cookies_detection` with a signature of the sources (file names, mtimes and sizes, Breakdance code hashes, active plugins, CRC of active Code Snippets): removing the old code is seen on the next request, no fixed-duration cache. `wp hn-toolkit cookies etat` prints the state of each part and its sources (useful before and after migrating a site).

**Notices in the tab**: Site Kit Consent Mode (its default is region-limited: both coexist, the regional rule wins in Europe), PixelYourSite (own `dataLayerPYS`, not covered), Rank Math « Install code » (second GA tag).

**Not covered**: tags pasted in Breakdance elements or page content, Tally embeds (Tally's own integrations), server-side events (Meta CAPI), the Meta pixel opt-out logic (separate mu-plugin `hn-meta-optout`).

Tested on the template (Breakdance 3.0.3, LiteSpeed Cache, headless Chrome 150 with a desktop user agent, a fresh context per scenario, a temporary gtag at `wp_head` priority 1, Maps / YouTube / youtube-nocookie iframes in the HTML and created in JS by `appendChild`, `setAttribute`, `innerHTML`, `insertAdjacentHTML`, a fake `#mcjs`): the default is the first `dataLayer` entry, before `js` / `config`; no `_ga` and zero request to Google Maps, YouTube or Mailchimp before consent; after « J'accepte » `_ga` and `_ga_<id>` are set, the 6 embeds load and `#mcjs` runs without reload; on the next page the replay sits right after the default; « Je refuse » keeps everything blocked, also after reload; `[hn_gerer_cookies]` and the policy link reopen the preferences centre, and unticking everything sends a denied update, deletes `_ga` and unloads the embeds. With a published FluentSnippets « HN Consent Default » snippet, the default part pauses (exactly one default in the page) while the banner keeps working; deleting the snippet hands over to the module on the next request (a draft snippet is ignored). Detection patterns and the server rewrite run in a PHP 7.3 harness on real parc code: consent, banner, Maps gate and policy snippets (pikysolutions, salle-vinci, phoenix-auto, lovacroc, kwantify, cresussignals), a CookieYes snippet (belgatoiture), the Breakdance header gate of hippotherapie, `mw-consent.php`, and the four `hn-meta-optout*` mu-plugins (no false positive). Not read by the detection: WPCode / Insert Headers and Footers, GTM4WP's own consent default, Elementor or Oxygen custom code: before switching the module on, count the `'consent', 'default'` in the served HTML.

### Mises à jour LW SEO

[LW SEO](https://github.com/lwplugins/lw-seo) is not on wordpress.org and ships no updater. When `lw-seo/lw-seo.php` is installed, this module adds LW SEO to the `update_plugins` transient, so the update shows in *Extensions*, in « Voir les détails » and in `wp plugin update lw-seo`.

Two sources, chosen by `define('HN_TOOLKIT_LW_SEO_UPDATE_MODE', 'channel'|'latest');` in `wp-config.php` (default: `HN_Toolkit_LW_SEO_Updater::DEFAULT_MODE`, currently `channel`):

- **channel** — the manifest [`channels/lw-seo.json`](channels/lw-seo.json) of this repo (`version`, `package`, `sha256`, `requires`, `requires_php`, `tested`, `published`, `changelog`), read from raw.githubusercontent.com (no API quota). A new LW SEO version reaches the fleet only once this file is committed on `main`, after testing on the canary sites. The sha256 of the downloaded asset is checked (`upgrader_pre_download`); a mismatch or a missing hash cancels the update. Filter `hn_toolkit_lw_seo_channel_url` to read another manifest (tests, canaries).
- **latest** — upstream `releases/latest` (GitHub API, no token). The sha256 is checked when GitHub provides the asset `digest`. `tested`/`requires`/`requires_php` come from the tagged `readme.txt`.

Common rules:

- Only the release asset `https://github.com/lwplugins/lw-seo/releases/download/v<version>/lw-seo-<version>.zip` is accepted, never the zipball; drafts and pre-releases are ignored.
- Cached 12 h in the site transient `hn_toolkit_lw_seo_release` (1 h after a failure), 5 s timeout, silent on failure.
- The extracted folder is always renamed to `lw-seo/` (`upgrader_source_selection`), so the active install is replaced in place.
- `lw-seo` is removed from the list sent to `api.wordpress.org/plugins/update-check/`, so a plugin with the same slug published there could never be offered over it.
- Nothing is forced: automatic updates follow the WordPress / WP Toolkit switch of the plugin. The module only lists LW SEO in `no_update` when it is up to date, which should make that switch available.
- Off switch: the dashboard card, or `define('HN_TOOLKIT_DISABLE_LW_SEO_UPDATER', true);` in `wp-config.php`.

To publish a new LW SEO version on the channel: `sha256sum lw-seo-<version>.zip`, update `channels/lw-seo.json`, commit on `main`. No Toolkit release is needed.

### Schéma entreprise locale

Publishes the site's LocalBusiness JSON-LD without depending on Rank Math. Settings in *HN Toolkit > Schéma entreprise locale* (Settings API, option `hn_schema_local`): schema type (LocalBusiness subtypes, filter `hn_toolkit_schema_types`; any valid CamelCase type is accepted, e.g. imported from Rank Math), trade name, legalName, vatID, address, phone, e-mail, URL, logo (media library), optional geo, areaServed and sameAs (one per line), optional opening hours (several ranges), optional priceRange. Empty fields are never output.

The node `@id` is `home_url('/') . '#organization'`, the same as Rank Math and Slim SEO, so their references (`publisher`, `about`) keep working.

| Active SEO plugin | Output |
|---|---|
| Slim SEO | Replaces the Organization node of Slim SEO's graph (filter `slim_seo_schema_graph`); if our logo is set, Slim's `#logo` node is dropped. If Slim's *Schema* feature is off, a standalone script is printed in `wp_footer` (priority 99). |
| Rank Math | Nothing (notice on the settings tab). |
| None | Standalone `<script type="application/ld+json" id="hn-toolkit-schema">` in `wp_head`. |

Filters: `hn_toolkit_schema_node` (node before empty values are removed), `hn_toolkit_schema_output` (bool, e.g. to mute it next to another SEO plugin).

*Importer depuis Rank Math* (button, and WP-CLI) fills the fields from `rank-math-options-titles` (works even with Rank Math deactivated): type, name, address, first phone, e-mail, URL, logo, geo, legalName / vatID (`additional_info`), social profiles, opening hours (grouped by time range, unreadable ranges skipped and counted), price range. Fields Rank Math does not set are kept. areaServed is not a Rank Math option.

WP-CLI (loaded even when the module is off, to script the fleet):

```bash
wp hn-toolkit schema import-rankmath [--dry-run]
wp hn-toolkit schema get [<field>] [--format=json|yaml]
wp hn-toolkit schema set telephone "+32 81 12 34 56"
wp hn-toolkit schema set area_served '["Namur","Dinant"]'
wp hn-toolkit schema set hours '[{"days":["Monday","Friday"],"opens":"08:30","closes":"18:00"}]'
wp hn-toolkit schema set --data='{"type":"Electrician","price_range":"€€"}'   # --json is reserved by WP-CLI
wp hn-toolkit schema enable | disable
wp hn-toolkit schema preview
```

### Import / export

Exports every option above (module states included) to a JSON file and imports it on another site, through the same sanitize callbacks. The LocalBusiness data (`hn_schema_local`) is site-specific and deliberately left out (only the module on/off state is exported).

---

## Requirements

- PHP 8.0+
- WordPress 6.0+
- GD extension (for WebP — always available on Plesk/standard hosts)
- Imagick with libavif (only required if AVIF format is selected)

---

## Installation

### Via WP-CLI (recommended for Hungry Nuggets servers)

```bash
# Install latest release
wp plugin install https://github.com/thomasgermain93/hn-wordpress-toolkit/releases/latest/download/hn-wordpress-toolkit-<VERSION>.zip --activate --allow-root

# Or: force-update to latest
wp plugin install https://github.com/thomasgermain93/hn-wordpress-toolkit/releases/latest/download/hn-wordpress-toolkit-<VERSION>.zip --force --activate --allow-root
```

> Replace `<VERSION>` with the actual version number (e.g. `1.0.0`).  
> To find the latest ZIP URL: `gh release view --repo thomasgermain93/hn-wordpress-toolkit --json assets -q '.assets[].browserDownloadUrl'`

### Via WordPress admin

1. Download the latest `.zip` from [Releases](https://github.com/thomasgermain93/hn-wordpress-toolkit/releases).
2. Go to **Plugins > Add New > Upload Plugin**.
3. Upload the ZIP and activate.

---

## Image settings

Go to **Settings > Media**. The image module adds an **"Optimisation des images"** section with three fields:

| Setting | Default | Description |
|---------|---------|-------------|
| Format de conversion | `WebP` | Target format. AVIF requires Imagick + libavif. |
| Qualité de compression | `90` | Compression quality (1–100). Recommended: 85–92. |
| Taille max (px) | `2000` | Max width or height. Images are resized proportionally before conversion. |

---

## Auto-updates

The plugin checks `https://api.github.com/repos/thomasgermain93/hn-wordpress-toolkit/releases/latest` every 12 hours and injects the result into the WordPress update transient.

When a new version is available:
- It appears in **Dashboard > Updates** like any plugin.
- It can be updated via WP-CLI: `wp plugin update hn-wordpress-toolkit --allow-root`

The release ZIP contains a `hn-wordpress-toolkit/` folder. Since 1.4.0 the updater renames the extracted folder to the installed one (`upgrader_source_selection`), so a site that has the plugin in another folder (e.g. `hn-wordpress-toolkit-1.3.1/`) is updated in place. Sites still on 1.3.x need their folder renamed to `hn-wordpress-toolkit` once (then re-activate the plugin), because the update is driven by the installed version's code.

---

## Deploying a new version

```bash
# Bump version in hn-wordpress-toolkit.php (Plugin header + HN_TOOLKIT_VERSION)
git commit -am "chore: bump version to 1.x.x"
git tag v1.x.x
git push origin main --tags
```

GitHub Actions will automatically build and attach the ZIP to the release.

---

## Technical reference (for AI assistants)

### Files

| File | Role |
|------|------|
| `hn-wordpress-toolkit.php` | Header, constants, loads the active modules |
| `includes/modules.php` | Module registry `hn_toolkit_modules()`, `hn_module_active()`, config option list |
| `includes/admin-dashboard.php` | Settings > HN Toolkit page (dashboard + module tabs, filter `hn_toolkit_tabs`) |
| `includes/class-updater.php` | GitHub Releases updater |
| `includes/schema-local.php` | LocalBusiness data: sanitize, JSON-LD node, Rank Math import (functions only, always loaded) |
| `includes/cli-schema.php` | `wp hn-toolkit schema` commands (loaded under WP-CLI) |
| `includes/modules/*.php` | One file per module |
| `assets/hn-logo.svg`, `assets/hn-logo-blanc.svg` | HN logos (grey for the login page, white for the admin bar), module Admin et marque blanche |

### Image options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `hn_img_format` | string | `webp` | `'webp'` or `'avif'` |
| `hn_img_quality` | int | `90` | Compression quality 1–100 |
| `hn_img_maxsize` | int | `2000` | Max dimension in pixels |

### PHP functions

| Function | Returns | Description |
|----------|---------|-------------|
| `hn_img_format()` | `string` | Returns current format option |
| `hn_img_quality()` | `int` | Returns current quality option |
| `hn_img_maxsize()` | `int` | Returns current maxsize option |
| `hn_img_resize_gd(GdImage, int)` | `GdImage` | Proportional resize with alpha channel preservation |
| `hn_img_via_editor(string, string, string, int, int)` | `bool` | Convert via `wp_get_image_editor` (JPEG/GIF → WebP) |

### Hooks

| Hook | Priority | Action |
|------|----------|--------|
| `wp_handle_upload` | 5 | Convert image to target format, update `file`/`url`/`type` |
| `intermediate_image_sizes_advanced` | default | Return only `thumbnail` size |
| `jpeg_quality` | default | Return `hn_img_quality()` |
| `wp_editor_set_quality` | default | Return `hn_img_quality()` |
| `admin_init` | default | Register settings in `media` option group |

### Conversion logic

```
wp_handle_upload (priority 5)
├── Resolve actual MIME from file extension (WP 6.9 bug workaround)
├── Skip if not JPEG / PNG / GIF
├── format = webp?
│   ├── type = image/png?  → GD: imagecreatefrompng → hn_img_resize_gd → imagewebp
│   └── else               → hn_img_via_editor (wp_get_image_editor → save as image/webp)
├── format = avif?
│   └── Imagick: resizeImage → setImageFormat('avif') → writeImage
└── If converted: unlink original, update $upload['file'/'url'/'type']
```

### Update mechanism

`HN_Toolkit_Updater` (in `includes/class-updater.php`):
- Hooks into `pre_set_site_transient_update_plugins`
- Calls `https://api.github.com/repos/thomasgermain93/hn-wordpress-toolkit/releases/latest`
- Caches response in `hn_toolkit_github_release` transient for 12 hours (30 min on error)
- Injects update into WordPress transient if `tag_name` version > installed version
- ZIP URL: first `.zip` asset in the release, fallback to `zipball_url`
- `upgrader_source_selection` renames the extracted folder to the installed folder

---

## License

MIT — free to use, modify, and deploy on any client site.
