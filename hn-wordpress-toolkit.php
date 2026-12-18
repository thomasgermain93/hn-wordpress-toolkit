<?php
/**
 * Plugin Name:  Hungry Nuggets WordPress Toolkit
 * Plugin URI:   https://github.com/thomasgermain93/hn-wordpress-toolkit
 * Description:  Boîte à outils WordPress de Hungry Nuggets, en modules activables depuis Réglages > HN Toolkit : conversion WebP/AVIF, désactivation des commentaires / articles / pages d'auteurs / pages de médias, ordre manuel par glisser-déposer, schéma entreprise locale (JSON-LD LocalBusiness), sécurité (énumération des comptes, mot de passe oublié, verrou des plugins, code de connexion, alerte admin), garde-fous SEO Breakdance (pagination en double, contenu rendu pour Rank Math, robots des termes, SearchAction), admin et marque blanche (ordre du menu, menus masqués aux clients, Actualités, colonnes, logo et crédit HN, éditeur classique), polices Google et GSAP servis depuis le site (Breakdance), cookies et Consent Mode v2 (bannière TermsFeed, contenus tiers bloqués avant accord, politique cookies), mises à jour de LW SEO depuis GitHub, import/export de la configuration. Mise à jour automatique via GitHub.
 * Version:      1.6.0
 * Requires PHP: 7.3
 * Author:       Hungry Nuggets
 * Author URI:   https://hungrynuggets.com
 * License:      MIT
 *
 * -----------------------------------------------------------------------------
 * OVERVIEW (for developers and AI assistants)
 * -----------------------------------------------------------------------------
 * The plugin is a set of modules. Each module is a file in includes/modules/
 * and is only loaded when active: an inactive module registers no hook.
 *
 *  - includes/modules.php          Module registry (hn_toolkit_modules()),
 *                                  hn_module_active(), config option list.
 *  - includes/admin-dashboard.php  Settings > HN Toolkit: dashboard (one card
 *                                  and switch per module) + module tabs.
 *  - includes/class-updater.php    GitHub Releases auto-update.
 *  - includes/modules/*.php        The modules.
 *
 * Module states are boolean options. Modules that existed before 1.4.0 keep
 * their original option and default, so updating changes nothing on a site:
 *  - image_optimizer  hn_module_image_optimizer  default true
 *  - comments         hn_disable_comments        default false
 *  - posts            hn_disable_posts           default false
 *  - author_pages     hn_disable_author_pages    default false
 *  - media_pages      hn_disable_media_pages     default false
 *  - ordre_manuel     hn_module_ordre_manuel     default false
 *  - config           hn_module_config           default true
 *  - schema_local     hn_module_schema_local     default false
 *  - lw_seo_updater   hn_module_lw_seo_updater   default true
 *  - securite         hn_module_securite         default false
 *  - seo_breakdance   hn_module_seo_breakdance   default false
 *  - admin            hn_module_admin            default false
 *  - polices_gsap     hn_module_polices_gsap     default false
 *  - cookies          hn_module_cookies          default false
 *
 * lw_seo_updater is also switched off by the constant
 * HN_TOOLKIT_DISABLE_LW_SEO_UPDATER (wp-config.php); its source is set by
 * HN_TOOLKIT_LW_SEO_UPDATE_MODE ('channel' = channels/lw-seo.json, or 'latest').
 *
 * Other options: hn_img_format, hn_img_quality, hn_img_maxsize (image
 * optimizer), hn_ordre_manuel (ordre manuel). hn_schema_local (schéma
 * entreprise locale, propre à chaque site donc hors export de configuration, functions in includes/schema-local.php, WP-CLI
 * `wp hn-toolkit schema` in includes/cli-schema.php). All of them except hn_schema_local are
 * included in the config export. hn_securite (module Sécurité: sub-options,
 * agency whitelist, alert address) is also left out of the export: the
 * whitelist must not travel from site to site unnoticed. hn_seo_breakdance
 * (module Garde-fous SEO Breakdance: sub-options) is left out of the export
 * as well: what fits depends on each site (search, paginated pages).
 * hn_admin (module Admin et marque blanche: sub-options, hidden menus, agency
 * accounts, login logo and colours) is left out of the export too: hidden menu
 * slugs depend on each site's plugins, and the agency list must not travel
 * unnoticed (same reason as hn_securite).
 * hn_polices_gsap (module Polices locales et GSAP: sub-options, preloaded
 * files, preconnect origins) is left out of the export as well: preloaded
 * files depend on each site's fonts. Its working options (hn_polices_gsap_*:
 * queue, copied families, last errors, Breakdance cache state) are internal.
 * Local copies live in wp-content/uploads/hn-toolkit/ (polices/, gsap/).
 * hn_cookies (module Cookies et Consent Mode v2: sub-options, banner language,
 * name, privacy URL, colours, cookie policy content) is left out of the export
 * as well: it is specific to each client. hn_cookies_detection is internal
 * (duplicate detection result and the signature of the sources it read).
 * -----------------------------------------------------------------------------
 */

defined('ABSPATH') || exit;

define('HN_TOOLKIT_VERSION', '1.6.0');
define('HN_TOOLKIT_FILE',    __FILE__);

require_once __DIR__ . '/includes/class-updater.php';
require_once __DIR__ . '/includes/modules.php';
require_once __DIR__ . '/includes/admin-dashboard.php';
require_once __DIR__ . '/includes/schema-local.php';

if (defined('WP_CLI') && WP_CLI) {
    require_once __DIR__ . '/includes/cli-schema.php';
}

// ─── Auto-update via GitHub ────────────────────────────────────────────────
// Runs outside is_admin() so wp plugin update works in WP-CLI too.
add_action('init', function () {
    (new HN_Toolkit_Updater(
        HN_TOOLKIT_FILE,
        HN_TOOLKIT_VERSION,
        'thomasgermain93/hn-wordpress-toolkit'
    ))->init();
});

// ─── Active modules ────────────────────────────────────────────────────────
foreach (hn_toolkit_modules() as $hn_slug => $hn_module) {
    if (hn_module_active($hn_slug)) {
        require_once __DIR__ . '/includes/modules/' . $hn_module['file'];
    }
}
unset($hn_slug, $hn_module);
