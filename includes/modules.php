<?php
/**
 * Registre des modules du Toolkit.
 *
 * Chaque module est une option booléenne. Les modules qui existaient avant la
 * 1.4.0 gardent leur option d'origine et leur valeur par défaut d'origine, si
 * bien qu'une mise à jour depuis la 1.3.1 ne change le comportement d'aucun
 * site : la conversion d'images et l'import/export restent actifs, les
 * « désactivations » restent dans l'état où elles étaient, le nouveau module
 * « Ordre manuel » est inactif.
 *
 * Un module inactif ne charge pas son fichier : aucun de ses hooks n'existe.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

/**
 * Définition des modules, dans l'ordre d'affichage du tableau de bord.
 *
 * - option   : option WordPress qui stocke l'état (bool)
 * - default  : état quand l'option n'existe pas encore
 * - file     : fichier dans includes/modules/
 * - settings : URL admin des réglages du module ('' si aucun)
 *
 * @return array<string, array{name: string, description: string, icon: string, option: string, default: bool, file: string, settings: string}>
 */
function hn_toolkit_modules(): array {
    return [
        'image_optimizer' => [
            'name'        => 'Conversion WebP / AVIF',
            'description' => 'Convertit les images JPEG, PNG et GIF en WebP ou AVIF à l\'envoi, les redimensionne et ne génère que la miniature.',
            'icon'        => 'dashicons-format-image',
            'option'      => 'hn_module_image_optimizer',
            'default'     => true,
            'file'        => 'image-optimizer.php',
            'settings'    => admin_url('options-media.php#hn_img_format'),
        ],
        'comments' => [
            'name'        => 'Désactiver les commentaires',
            'description' => 'Ferme les commentaires et les pings sur tout le site et masque le menu Commentaires.',
            'icon'        => 'dashicons-admin-comments',
            'option'      => 'hn_disable_comments',
            'default'     => false,
            'file'        => 'comments.php',
            'settings'    => '',
        ],
        'posts' => [
            'name'        => 'Désactiver les articles (blog)',
            'description' => 'Masque le menu Articles et redirige les articles et leurs archives vers l\'accueil (301).',
            'icon'        => 'dashicons-admin-post',
            'option'      => 'hn_disable_posts',
            'default'     => false,
            'file'        => 'posts.php',
            'settings'    => '',
        ],
        'author_pages' => [
            'name'        => 'Désactiver les pages d\'auteurs',
            'description' => 'Redirige les archives auteur vers l\'accueil (301).',
            'icon'        => 'dashicons-admin-users',
            'option'      => 'hn_disable_author_pages',
            'default'     => false,
            'file'        => 'author-pages.php',
            'settings'    => '',
        ],
        'media_pages' => [
            'name'        => 'Désactiver les pages de médias',
            'description' => 'Redirige les pages de fichiers joints vers l\'URL directe du fichier (301).',
            'icon'        => 'dashicons-admin-media',
            'option'      => 'hn_disable_media_pages',
            'default'     => false,
            'file'        => 'media-pages.php',
            'settings'    => '',
        ],
        'ordre_manuel' => [
            'name'        => 'Ordre manuel',
            'description' => 'Réordonner les contenus par glisser-déposer dans les listes d\'admin, et appliquer cet ordre au site si besoin.',
            'icon'        => 'dashicons-move',
            'option'      => 'hn_module_ordre_manuel',
            'default'     => false,
            'file'        => 'ordre-manuel.php',
            'settings'    => hn_toolkit_page_url('ordre'),
        ],
        'schema_local' => [
            'name'        => 'Schéma entreprise locale',
            'description' => 'Publie le balisage LocalBusiness (JSON-LD) du site sans dépendre de Rank Math : intégré au graphe de Slim SEO, ou seul sans plugin SEO.',
            'icon'        => 'dashicons-store',
            'option'      => 'hn_module_schema_local',
            'default'     => false,
            'file'        => 'schema-local.php',
            'settings'    => hn_toolkit_page_url('schema'),
        ],
        'securite' => [
            'name'        => 'Sécurité',
            'description' => 'Ferme la liste des comptes aux anonymes, coupe le mot de passe oublié des administrateurs et le limite à 3 demandes par heure. En option : verrou des plugins et thèmes, code de connexion par e-mail, alerte nouvel administrateur.',
            'icon'        => 'dashicons-shield',
            'option'      => 'hn_module_securite',
            'default'     => false,
            'file'        => 'securite.php',
            'settings'    => hn_toolkit_page_url('securite'),
        ],
        'seo_breakdance' => [
            'name'        => 'Garde-fous SEO Breakdance',
            'description' => 'Pages paginées en double (/page/2/ sur l\'accueil statique) redirigées, contenu rendu par Breakdance donné à Rank Math (score, liens), robots des termes prioritaire, SearchAction retiré en option.',
            'icon'        => 'dashicons-search',
            'option'      => 'hn_module_seo_breakdance',
            'default'     => false,
            'file'        => 'seo-breakdance.php',
            'settings'    => hn_toolkit_page_url('seo_breakdance'),
        ],
        'admin' => [
            'name'        => 'Admin et marque blanche',
            'description' => 'Ordre du menu, colonnes « Image » et « Modifié le », logo et crédit Hungry Nuggets sur la connexion et dans l\'admin. En option : menus, entrées de barre et boîtes de l\'éditeur masqués aux clients, « Articles » renommé en « Actualités », éditeur classique.',
            'icon'        => 'dashicons-admin-appearance',
            'option'      => 'hn_module_admin',
            'default'     => false,
            'file'        => 'admin-marque-blanche.php',
            'settings'    => hn_toolkit_page_url('admin'),
        ],
        'polices_gsap' => [
            'name'        => 'Polices locales et GSAP',
            'description' => 'Polices Google et GSAP de Breakdance servis depuis le site : plus aucune requête vers Google Fonts ni unpkg (RGPD, rendu plus rapide). Préchargement des polices et préconnexion des autres tiers en option.',
            'icon'        => 'dashicons-editor-textcolor',
            'option'      => 'hn_module_polices_gsap',
            'default'     => false,
            'file'        => 'polices-gsap.php',
            'settings'    => hn_toolkit_page_url('polices_gsap'),
        ],
        'cookies' => [
            'name'        => 'Cookies et Consent Mode v2',
            'description' => 'Bannière cookies HN (TermsFeed) et Google Consent Mode v2 refusé par défaut avant tout tag, accord et refus transmis à Google, lien « Gérer les cookies », cartes, vidéos et formulaires de tiers bloqués avant accord, shortcode de politique cookies. Une partie déjà faite par un ancien code reste en pause.',
            'icon'        => 'dashicons-privacy',
            'option'      => 'hn_module_cookies',
            'default'     => false,
            'file'        => 'cookies.php',
            'settings'    => hn_toolkit_page_url('cookies'),
        ],
        'lw_seo_updater' => [
            'name'        => 'Mises à jour LW SEO',
            'description' => 'Propose les mises à jour de LW SEO (hors wordpress.org) depuis ses releases GitHub. Les mises à jour automatiques restent réglées par WordPress.',
            'icon'        => 'dashicons-update',
            'option'      => 'hn_module_lw_seo_updater',
            'default'     => true,
            'file'        => 'lw-seo-updater.php',
            'settings'    => '',
        ],
        'config' => [
            'name'        => 'Import / export de la configuration',
            'description' => 'Exporte les réglages du Toolkit dans un fichier JSON et les importe sur un autre site.',
            'icon'        => 'dashicons-migrate',
            'option'      => 'hn_module_config',
            'default'     => true,
            'file'        => 'config.php',
            'settings'    => hn_toolkit_page_url('config'),
        ],
    ];
}

/**
 * Whether a module is active.
 */
function hn_module_active(string $slug): bool {
    $modules = hn_toolkit_modules();
    if (! isset($modules[$slug])) {
        return false;
    }
    return (bool) get_option($modules[$slug]['option'], $modules[$slug]['default']);
}

/**
 * URL of the Settings > HN Toolkit page, optionally on a given tab.
 */
function hn_toolkit_page_url(string $tab = ''): string {
    $url = admin_url('options-general.php?page=hn-toolkit-config');
    return $tab ? add_query_arg('tab', $tab, $url) : $url;
}

/**
 * Admin notice shown on a native settings screen that a module overrides.
 */
function hn_toolkit_module_notice(string $message): void {
    printf(
        '<div class="notice notice-info"><p>%s <a href="%s">Gérer les modules HN Toolkit</a></p></div>',
        esc_html($message),
        esc_url(hn_toolkit_page_url())
    );
}

// Kept for backward compatibility (public helpers of the 1.3.x series).
function hn_comments_disabled(): bool     { return hn_module_active('comments'); }
function hn_posts_disabled(): bool        { return hn_module_active('posts'); }
function hn_author_pages_disabled(): bool { return hn_module_active('author_pages'); }
function hn_media_pages_disabled(): bool  { return hn_module_active('media_pages'); }

// ─── Configuration (import / export) ──────────────────────────────────────

/**
 * Sanitize the « Ordre manuel » settings.
 *
 * Shape: ['types' => string[], 'front' => string[]] — `front` is a subset of
 * `types` (the order is applied to the site only for sortable types).
 *
 * @param  mixed $v
 * @return array{types: string[], front: string[]}
 */
function hn_ordre_manuel_sanitize($v): array {
    $v     = is_array($v) ? $v : [];
    $clean = function ($list) {
        return array_values(array_unique(array_filter(array_map('sanitize_key', is_array($list) ? $list : []))));
    };
    $types = $clean($v['types'] ?? []);
    return [
        'types' => $types,
        'front' => array_values(array_intersect($clean($v['front'] ?? []), $types)),
    ];
}

/**
 * Sanitize callbacks for all recognised options, with their default values.
 * Used by the import/export module.
 *
 * @return array<string, array{0: mixed, 1: callable}> option => [default, sanitize]
 */
function hn_config_options(): array {
    $bool    = function ($v) { return (bool) $v; };
    $options = [
        'hn_img_format'   => ['webp', function ($v) { return in_array($v, ['webp', 'avif'], true) ? $v : 'webp'; }],
        'hn_img_quality'  => [90,     function ($v) { return max(1, min(100, (int) $v)); }],
        'hn_img_maxsize'  => [2000,   function ($v) { return max(100, (int) $v); }],
        'hn_ordre_manuel' => [[],     'hn_ordre_manuel_sanitize'],
    ];
    foreach (hn_toolkit_modules() as $module) {
        $options[$module['option']] = [$module['default'], $bool];
    }
    return $options;
}

/**
 * Sanitize callbacks for all recognised hn_* options.
 *
 * @return array<string, callable>
 */
function hn_config_sanitizers(): array {
    return array_map(function ($o) { return $o[1]; }, hn_config_options());
}

/**
 * Current value of every recognised option (defaults applied), for export.
 *
 * @return array<string, mixed>
 */
function hn_config_current_values(): array {
    $values = [];
    foreach (hn_config_options() as $key => $o) {
        $values[$key] = call_user_func($o[1], get_option($key, $o[0]));
    }
    return $values;
}
