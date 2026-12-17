<?php
/**
 * Module « Garde-fous SEO Breakdance ».
 *
 * Reprend dans le Toolkit les correctifs SEO posés à la main sur les sites
 * Breakdance du parc. Chaque partie s'active séparément dans Réglages > HN
 * Toolkit > SEO Breakdance (option hn_seo_breakdance) :
 *
 *  - accueil      : /page/N/ et ?paged=N sur l'accueil statique, qui
 *                   dupliquaient l'accueil en 200 (motif GSC « Autre page avec
 *                   balise canonique correcte ») : 301 vers l'accueil, ou 404
 *                   (ex hn-seo-canonical-fixes.php, e2-seo-guards.php, gd-seo.php) ;
 *  - pages        : même chose sur les autres pages statiques (/contact/page/2/) ;
 *  - rendu        : Rank Math, contenu rendu par Breakdance servi au score et
 *                   au compteur de liens, qui lisent post_content (vide sur
 *                   un site Breakdance) (ex hn-seo-breakdance.php) ;
 *  - robots_terme : Rank Math, le robots « index » posé sur un terme passe
 *                   devant le noindex des archives vides
 *                   (ex hn-seo-term-robots-override.php) ;
 *  - searchaction : SearchAction retiré du schéma WebSite, pour les sites sans
 *                   recherche (Rank Math, LW SEO, Slim SEO ; ex nook-seo.php).
 *
 * Une vraie pagination n'est jamais redirigée : archives, blog, recherche ne
 * sont pas concernés (seules les pages statiques le sont), et une page dont
 * le contenu Breakdance contient une boucle paginée (Post Loop, Posts List,
 * y compris dans un bloc global) est laissée telle quelle. Filtre
 * `hn_seo_bd_pagination_reelle` ($reelle, $post_id) pour les cas non détectés.
 *
 * Doublons : si l'ancien mu-plugin est encore là, la partie correspondante du
 * module reste inactive et la page de réglages l'indique.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

const HN_SEO_BD_META_HTML = '_hn_seo_bd_html';
const HN_SEO_BD_META_HASH = '_hn_seo_bd_hash';
const HN_SEO_BD_CRON      = 'hn_seo_bd_rendre';

// ─── Réglages ──────────────────────────────────────────────────────────────

/**
 * Valeurs par défaut à l'activation du module.
 *
 * Les autres pages statiques et le retrait du SearchAction se cochent à la
 * main : une boucle paginée peut vivre dans un modèle Breakdance que la
 * détection ne voit pas, et un site peut avoir une recherche.
 *
 * @return array<string, mixed>
 */
function hn_seo_bd_defauts(): array {
    return [
        'accueil'      => true,
        'pages'        => false,
        'mode'         => '301',
        'rendu'        => true,
        'robots_terme' => true,
        'searchaction' => false,
    ];
}

/**
 * Nettoie le tableau de réglages.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_seo_bd_nettoyer($v): array {
    $v   = is_array($v) ? $v : [];
    $def = hn_seo_bd_defauts();
    $out = [];
    foreach (['accueil', 'pages', 'rendu', 'robots_terme', 'searchaction'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? (bool) $v[$cle] : $def[$cle];
    }
    $out['mode'] = (isset($v['mode']) && (string) $v['mode'] === '404') ? '404' : '301';
    return $out;
}

/**
 * Réglages courants (mémorisés pour la requête, invalidés à l'enregistrement).
 *
 * @return array<string, mixed>
 */
function hn_seo_bd_reglages(): array {
    if (! isset($GLOBALS['hn_seo_bd_reglages'])) {
        $GLOBALS['hn_seo_bd_reglages'] = hn_seo_bd_nettoyer(get_option('hn_seo_breakdance', hn_seo_bd_defauts()));
    }
    return $GLOBALS['hn_seo_bd_reglages'];
}

$hn_seo_bd_vider_cache = function () {
    unset($GLOBALS['hn_seo_bd_reglages']);
};
add_action('add_option_hn_seo_breakdance', $hn_seo_bd_vider_cache);
add_action('update_option_hn_seo_breakdance', $hn_seo_bd_vider_cache);
add_action('delete_option_hn_seo_breakdance', $hn_seo_bd_vider_cache);
unset($hn_seo_bd_vider_cache);

/**
 * Ancien code équivalent encore en place pour une partie, ou '' s'il n'y en a pas.
 *
 * Fichier dans mu-plugins, avec une chaîne qui doit y figurer quand le
 * fichier fait aussi autre chose (gd-seo.php porte d'autres réglages).
 *
 * @param  string $partie accueil|pages|rendu|robots_terme|searchaction
 * @return string Chemin relatif de l'ancien code, pour l'afficher.
 */
function hn_seo_bd_doublon(string $partie): string {
    static $memo = [];
    if (isset($memo[$partie])) {
        return $memo[$partie];
    }

    $fichiers = [
        'accueil'      => [
            'hn-seo-canonical-fixes.php' => 'is_paged',
            'e2-seo-guards.php'          => '/page/',
            'gd-seo.php'                 => 'is_paged',
        ],
        'rendu'        => ['hn-seo-breakdance.php' => ''],
        'robots_terme' => ['hn-seo-term-robots-override.php' => ''],
        'searchaction' => ['nook-seo.php' => 'disable_search'],
    ];

    $trouve = '';
    if (isset($fichiers[$partie]) && defined('WPMU_PLUGIN_DIR')) {
        foreach ($fichiers[$partie] as $fichier => $aiguille) {
            $chemin = WPMU_PLUGIN_DIR . '/' . $fichier;
            if (! is_file($chemin)) {
                continue;
            }
            if ($aiguille === '' || strpos((string) file_get_contents($chemin), $aiguille) !== false) {
                $trouve = 'wp-content/mu-plugins/' . $fichier;
                break;
            }
        }
    }
    if ($trouve === '' && $partie === 'rendu' && function_exists('HN\SeoBreakdance\get_content')) {
        $trouve = 'mu-plugin hn-seo-breakdance (fonction HN\SeoBreakdance\get_content)';
    }

    $memo[$partie] = $trouve;
    return $trouve;
}

/**
 * La partie est-elle cochée et sans ancien code équivalent ?
 */
function hn_seo_bd_actif(string $partie): bool {
    $r = hn_seo_bd_reglages();
    return ! empty($r[$partie]) && hn_seo_bd_doublon($partie) === '';
}

/**
 * Plugins SEO actifs (plusieurs possibles pendant une migration).
 *
 * @return array<string, bool> lw|rankmath|slim => actif
 */
function hn_seo_bd_plugins_seo(): array {
    return [
        'lw'       => defined('LW_SEO_VERSION'),
        'rankmath' => defined('RANK_MATH_VERSION') || class_exists('RankMath', false),
        'slim'     => defined('SLIM_SEO_VER'),
    ];
}

// ─── 1. /page/N/ des pages statiques ───────────────────────────────────────

/**
 * La page contient-elle une vraie pagination (liens /page/N/ légitimes) ?
 *
 *  - contenu WordPress : <!--nextpage--> ou bloc de pagination de boucle ;
 *  - Breakdance : Post Loop ou Posts List avec une pagination autre que
 *    « aucune », dans la page ou dans un bloc global qu'elle insère.
 *
 * Dans le doute (données illisibles), on répond oui : mieux vaut laisser un
 * doublon que casser une liste.
 */
function hn_seo_bd_pagination_reelle(int $post_id): bool {
    static $memo = [];
    if (! isset($memo[$post_id])) {
        $contenu = (string) get_post_field('post_content', $post_id);
        $reelle  = strpos($contenu, '<!--nextpage-->') !== false || strpos($contenu, 'wp:query-pagination') !== false;
        if (! $reelle) {
            $vus    = [];
            $reelle = hn_seo_bd_arbre_pagine($post_id, $vus, 0);
        }
        /**
         * Force la réponse pour une page (true = vraie pagination, ne rien rediriger).
         *
         * @param bool $reelle
         * @param int  $post_id
         */
        $memo[$post_id] = (bool) apply_filters('hn_seo_bd_pagination_reelle', $reelle, $post_id);
    }
    return $memo[$post_id];
}

/**
 * Parcourt l'arbre Breakdance d'un contenu à la recherche d'une boucle paginée.
 *
 * @param int   $post_id
 * @param array $vus      Contenus déjà parcourus (blocs globaux imbriqués).
 * @param int   $niveau
 */
function hn_seo_bd_arbre_pagine(int $post_id, array &$vus, int $niveau): bool {
    if ($niveau > 3 || isset($vus[$post_id])) {
        return false;
    }
    $vus[$post_id] = true;

    $brut = get_post_meta($post_id, '_breakdance_data', true);
    if ($brut === '' || $brut === false || $brut === null) {
        return false;
    }
    $donnees = is_string($brut) ? json_decode($brut, true) : $brut;
    if (! is_array($donnees) || ! isset($donnees['tree_json_string']) || ! is_string($donnees['tree_json_string'])) {
        return true; // Format inconnu : on ne touche pas.
    }
    $arbre = json_decode($donnees['tree_json_string'], true);
    if (! is_array($arbre) || ! isset($arbre['root']) || ! is_array($arbre['root'])) {
        return true;
    }

    $pile = [$arbre['root']];
    while ($pile) {
        $noeud = array_pop($pile);
        if (! is_array($noeud)) {
            continue;
        }
        $type  = isset($noeud['data']['type']) && is_string($noeud['data']['type']) ? $noeud['data']['type'] : '';
        $props = isset($noeud['data']['properties']) && is_array($noeud['data']['properties']) ? $noeud['data']['properties'] : [];

        $pagination = isset($props['content']['pagination']['pagination']) ? $props['content']['pagination']['pagination'] : '';
        if (is_string($pagination) && ! in_array($pagination, ['', 'none'], true)) {
            return true;
        }
        // Type enregistré « EssentialElements\\Globalblock » (casse de la classe, pas du dossier).
        if (strtolower(substr($type, -11)) === 'globalblock' && ! empty($props['content']['content']['block'])) {
            if (hn_seo_bd_arbre_pagine((int) $props['content']['content']['block'], $vus, $niveau + 1)) {
                return true;
            }
        }
        if (! empty($noeud['children']) && is_array($noeud['children'])) {
            foreach ($noeud['children'] as $enfant) {
                $pile[] = $enfant;
            }
        }
    }
    return false;
}

// Priorité 1 : avant redirect_canonical (10), sinon ?paged=3 fait deux sauts.
add_action('template_redirect', function () {
    if (! hn_seo_bd_actif('accueil') && ! hn_seo_bd_actif('pages')) {
        return;
    }
    if (is_admin() || wp_doing_ajax() || is_feed() || is_robots() || is_preview() || is_customize_preview() || is_404()
        || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    // is_page() est vrai pour l'accueil statique ; un accueil « derniers articles » ou la page des
    // articles (is_home) ne sont jamais concernés : leur pagination est réelle.
    if (! is_paged() || ! is_page()) {
        return;
    }
    if (isset($_GET['breakdance']) || isset($_GET['breakdance_iframe'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }

    $post_id = (int) get_queried_object_id();
    $accueil = is_front_page();
    if (! $post_id || ! hn_seo_bd_actif($accueil ? 'accueil' : 'pages') || hn_seo_bd_pagination_reelle($post_id)) {
        return;
    }

    if (hn_seo_bd_reglages()['mode'] === '404') {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        // Sinon redirect_canonical (priorité 10) retire /page/N/ d'une 404 et redirige en 301.
        remove_action('template_redirect', 'redirect_canonical');
        return; // Le gabarit 404 du site (Breakdance ou thème) prend le relais.
    }

    $cible = $accueil ? home_url('/') : get_permalink($post_id);
    if (! $cible) {
        return;
    }
    // Les autres paramètres (utm_*, gclid...) suivent la redirection, pas paged.
    $params = array_diff_key(wp_unslash($_GET), ['paged' => 1]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ($params) {
        $cible = add_query_arg(urlencode_deep($params), $cible);
    }
    wp_safe_redirect($cible, 301, 'HN Toolkit');
    exit;
}, 1);

// ─── 2. Contenu rendu pour les plugins SEO ─────────────────────────────────

/**
 * Empreinte du contenu source : change dès que la page bouge dans le builder.
 */
function hn_seo_bd_empreinte(int $post_id): string {
    return md5(maybe_serialize(get_post_meta($post_id, '_breakdance_data', true)) . (string) get_post_field('post_modified', $post_id));
}

/**
 * Le contenu doit-il passer par le rendu (contenu Breakdance, post_content vide) ?
 */
function hn_seo_bd_a_rendre(int $post_id): bool {
    $post = get_post($post_id);
    if (! $post instanceof WP_Post || $post->post_status !== 'publish' || ! is_post_type_viewable($post->post_type) || $post->post_type === 'attachment') {
        return false;
    }
    return trim((string) $post->post_content) === '' || get_post_meta($post_id, '_breakdance_data', true) !== '';
}

/**
 * Isole la zone de contenu et retire le bruit non analysable.
 */
function hn_seo_bd_extraire(string $html): string {
    if ($html === '') {
        return '';
    }
    // Du premier <main> au dernier </main> : une page Breakdance en imbrique parfois plusieurs.
    if (preg_match('#<main\b[^>]*>(.*)</main>#is', $html, $m)) {
        $html = $m[1];
    } elseif (preg_match('#<body\b[^>]*>(.*)</body>#is', $html, $m)) {
        $html = $m[1];
    }
    $html = (string) preg_replace('#<(header|footer|nav)\b[^>]*>.*?</\1>#is', '', $html);
    $html = (string) preg_replace('#<(script|style|noscript|svg|template)\b[^>]*>.*?</\1>#is', '', $html);
    $html = (string) preg_replace('#<!--.*?-->#s', '', $html);
    return trim($html);
}

/**
 * Cookie de session pour passer le mode En construction de Breakdance, ou ''.
 *
 * Seulement si ce mode est actif : la session de l'administrateur connecté si
 * elle existe, sinon un cookie de 5 minutes pour le premier administrateur
 * (WP-CLI, cron). hn_seo_bd_recuperer() ne l'envoie qu'à l'hôte du site, sans
 * suivre de redirection.
 */
function hn_seo_bd_cookie(): string {
    $option = get_option('breakdance_maintenance_mode_options', '');
    $mode   = is_string($option) ? json_decode($option, true) : $option;
    if (! is_array($mode) || empty($mode['mode']) || $mode['mode'] === 'disabled') {
        return '';
    }
    if (is_user_logged_in() && ! empty($_COOKIE[LOGGED_IN_COOKIE])) {
        return LOGGED_IN_COOKIE . '=' . rawurlencode(sanitize_text_field(wp_unslash($_COOKIE[LOGGED_IN_COOKIE])));
    }
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID']);
    if (! $admins) {
        return '';
    }
    return LOGGED_IN_COOKIE . '=' . rawurlencode(wp_generate_auth_cookie($admins[0]->ID, time() + 300, 'logged_in'));
}

/**
 * Rend la page côté front (requête HTTP vers le site) et renvoie sa zone de contenu.
 *
 * @return string|null Zone de contenu ('' si la page est vide), null si la requête a échoué.
 */
function hn_seo_bd_recuperer(int $post_id) {
    $url = get_permalink($post_id);
    if (! $url) {
        return null;
    }
    $args = [
        'timeout'     => 20,
        'redirection' => 2,
        // Même règle que les requêtes de WordPress vers lui-même (cron, santé du site).
        'sslverify'   => (bool) apply_filters('https_local_ssl_verify', false),
        'user-agent'  => 'HN Toolkit SEO Breakdance; ' . home_url('/'),
    ];
    $cookie = hn_seo_bd_cookie();
    if ($cookie !== '') {
        // Cookie de session : seulement vers l'hôte du site, et jamais à travers une redirection.
        if (strtolower((string) wp_parse_url($url, PHP_URL_HOST)) !== strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST))) {
            return null;
        }
        $args['headers']     = ['Cookie' => $cookie];
        $args['redirection'] = 0;
    }
    $reponse = wp_remote_get($url, $args);
    if (is_wp_error($reponse) || (int) wp_remote_retrieve_response_code($reponse) !== 200) {
        return null;
    }
    return hn_seo_bd_extraire((string) wp_remote_retrieve_body($reponse));
}

/**
 * Contenu rendu d'une page, mis en cache tant qu'elle n'a pas bougé.
 *
 * Le rendu (requête HTTP) n'a lieu que si $peut_rendre : outil de recalcul de
 * Rank Math, WP-CLI, tâche planifiée. Ailleurs (front, enregistrement), on
 * sert le cache même périmé et on planifie un nouveau rendu.
 *
 * @param int  $post_id
 * @param bool $peut_rendre
 * @param bool $force       Rendre même si le cache est à jour.
 */
function hn_seo_bd_contenu(int $post_id, bool $peut_rendre = false, bool $force = false): string {
    if (! hn_seo_bd_a_rendre($post_id)) {
        return '';
    }
    $empreinte = hn_seo_bd_empreinte($post_id);
    $stocke    = (string) get_post_meta($post_id, HN_SEO_BD_META_HTML, true);
    // Une page rendue vide garde son empreinte : pas de nouveau rendu tant qu'elle ne bouge pas.
    $a_jour    = get_post_meta($post_id, HN_SEO_BD_META_HASH, true) === $empreinte;

    if ($a_jour && ! $force) {
        return $stocke;
    }
    if (! $peut_rendre) {
        hn_seo_bd_planifier($post_id);
        return $stocke;
    }
    $html = hn_seo_bd_recuperer($post_id);
    if ($html === null) {
        return $stocke; // Échec de la requête : on garde l'ancien rendu, nouvel essai plus tard.
    }
    if ($html === '') {
        delete_post_meta($post_id, HN_SEO_BD_META_HTML);
    } else {
        update_post_meta($post_id, HN_SEO_BD_META_HTML, wp_slash($html));
    }
    update_post_meta($post_id, HN_SEO_BD_META_HASH, $empreinte);
    return $html;
}

/**
 * Planifie le rendu d'une page dans une minute (une seule fois).
 */
function hn_seo_bd_planifier(int $post_id): void {
    if ($post_id > 0 && hn_seo_bd_a_rendre($post_id) && ! wp_next_scheduled(HN_SEO_BD_CRON, [$post_id])) {
        wp_schedule_single_event(time() + 60, HN_SEO_BD_CRON, [$post_id]);
    }
}

if (hn_seo_bd_actif('rendu')) {
    add_action(HN_SEO_BD_CRON, function ($post_id) {
        hn_seo_bd_contenu((int) $post_id, true);
    });

    // Page enregistrée dans le builder : nouveau rendu en tâche de fond (seulement avec Rank Math,
    // seul plugin qui se sert de ce contenu).
    $hn_seo_bd_meta = function ($meta_id, $post_id, $cle) {
        if ($cle === '_breakdance_data' && hn_seo_bd_plugins_seo()['rankmath']) {
            hn_seo_bd_planifier((int) $post_id);
        }
    };
    add_action('added_post_meta', $hn_seo_bd_meta, 10, 3);
    add_action('updated_post_meta', $hn_seo_bd_meta, 10, 3);
    unset($hn_seo_bd_meta);

    // Rank Math, outil « Recalculer les notes SEO » : contenu analysé pour le score.
    add_filter('rank_math/recalculate_score/data', function ($values, $post_id) {
        $html = hn_seo_bd_contenu((int) $post_id, true);
        if ($html !== '' && is_array($values)) {
            $values['content'] = $html;
        }
        return $values;
    }, 10, 2);

    // Rank Math, compteur de liens du listing (appelé à l'enregistrement : cache seulement).
    add_filter('rank_math/links/content', function ($content, $post_id) {
        $html = hn_seo_bd_contenu((int) $post_id);
        return $html !== '' ? $html : $content;
    }, 10, 2);
}

/**
 * Rend toutes les pages publiées concernées.
 *
 * @return array{ok: int, vides: int[]}
 */
function hn_seo_bd_tout_rendre(bool $force = false, bool $liens = false): array {
    $types = get_post_types(['public' => true]);
    unset($types['attachment']);
    $ids = get_posts([
        'post_type'        => array_values($types),
        'post_status'      => 'publish',
        'numberposts'      => -1,
        'fields'           => 'ids',
        'suppress_filters' => true,
    ]);
    $ok    = 0;
    $vides = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if (! hn_seo_bd_a_rendre($id)) {
            continue;
        }
        $html = hn_seo_bd_contenu($id, true, $force);
        if ($html === '') { // Page vide ou requête en échec.
            $vides[] = $id;
            continue;
        }
        $ok++;
        if ($liens && class_exists('\RankMath\Links\ContentProcessor')) {
            \RankMath\Links\ContentProcessor::get()->process($id, $html);
            update_post_meta($id, 'rank_math_internal_links_processed', true);
        }
    }
    return ['ok' => $ok, 'vides' => $vides];
}

if (defined('WP_CLI') && WP_CLI) {
    /**
     * Prépare le contenu rendu des pages Breakdance pour Rank Math.
     *
     * ## OPTIONS
     *
     * [--force]
     * : Rend même les pages dont le cache est à jour.
     *
     * [--links]
     * : Recalcule aussi les liens internes et externes de Rank Math.
     *
     * ## EXAMPLES
     *
     *     wp hn-toolkit seo render --links
     */
    WP_CLI::add_command('hn-toolkit seo render', function ($args, $assoc) {
        if (! hn_seo_bd_actif('rendu')) {
            WP_CLI::error('Partie « contenu rendu » inactive (décochée ou ancien mu-plugin présent).');
        }
        $res = hn_seo_bd_tout_rendre(isset($assoc['force']), isset($assoc['links']));
        WP_CLI::success(sprintf('%d pages rendues%s.', $res['ok'], isset($assoc['links']) ? ', liens Rank Math recalculés' : ''));
        if ($res['vides']) {
            WP_CLI::warning('Rendu vide pour : ' . implode(', ', $res['vides']));
        }
    });
}

// ─── 3. Rank Math : robots du terme avant le noindex des archives vides ────

add_filter('rank_math/frontend/robots', function ($robots) {
    if (! hn_seo_bd_actif('robots_terme') || ! is_array($robots) || (! is_tax() && ! is_category() && ! is_tag())) {
        return $robots;
    }
    $terme = get_queried_object();
    if (! $terme instanceof WP_Term) {
        return $robots;
    }
    $reglage = get_term_meta($terme->term_id, 'rank_math_robots', true);
    if (! is_array($reglage) || ! in_array('index', $reglage, true)) {
        return $robots;
    }
    unset($robots['noindex']);
    $robots['index'] = 'index';
    return $robots;
}, 99);

// ─── 4. SearchAction retiré du schéma WebSite ──────────────────────────────

if (hn_seo_bd_actif('searchaction')) {
    // Rank Math.
    add_filter('rank_math/json_ld/disable_search', '__return_true');

    // Slim SEO : l'entité SearchAction est désactivée, la référence disparaît avec.
    add_filter('slim_seo_schema_searchaction_enable', '__return_false');

    // LW SEO : filtre de nœud, pour les versions qui l'ont.
    add_filter('lw_seo_schema_node', function ($node) {
        return is_array($node) ? hn_seo_bd_sans_searchaction($node) : $node;
    });

    // LW SEO 1.9.x n'a aucun filtre de schéma : on reprend sa sortie (wp_head, priorité 99)
    // entre les priorités 98 et 100, sans rien changer d'autre que potentialAction.
    add_action('wp_head', function () {
        if (! defined('LW_SEO_VERSION')) {
            return;
        }
        ob_start();
        $GLOBALS['hn_seo_bd_ob'] = ob_get_level();
    }, 98);
    add_action('wp_head', function () {
        if (empty($GLOBALS['hn_seo_bd_ob'])) {
            return;
        }
        $niveau = (int) $GLOBALS['hn_seo_bd_ob'];
        unset($GLOBALS['hn_seo_bd_ob']);
        if (ob_get_level() !== $niveau) {
            return; // Un autre tampon s'est ouvert entre-temps : on ne touche à rien.
        }
        echo hn_seo_bd_filtrer_jsonld((string) ob_get_clean()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sortie de LW SEO, seul potentialAction est retiré.
    }, 100);
}

/**
 * Retire le SearchAction d'un nœud WebSite (les autres nœuds sont rendus tels quels).
 *
 * @param  array $node
 * @return array
 */
function hn_seo_bd_sans_searchaction(array $node): array {
    $types = isset($node['@type']) ? (array) $node['@type'] : [];
    if (! in_array('WebSite', $types, true) || ! isset($node['potentialAction'])) {
        return $node;
    }
    $actions = $node['potentialAction'];
    if (isset($actions['@type'])) {
        $actions = [$actions];
    }
    $garde = [];
    foreach ((array) $actions as $action) {
        if (! is_array($action) || ! in_array('SearchAction', isset($action['@type']) ? (array) $action['@type'] : [], true)) {
            $garde[] = $action;
        }
    }
    if ($garde) {
        $node['potentialAction'] = count($garde) === 1 ? $garde[0] : $garde;
    } else {
        unset($node['potentialAction']);
    }
    return $node;
}

/**
 * Retire le SearchAction des scripts JSON-LD d'un fragment HTML.
 *
 * Un script illisible est laissé tel quel ; un script réécrit l'est avec les
 * options d'encodage de LW SEO (JsonLd::encode).
 */
function hn_seo_bd_filtrer_jsonld(string $html): string {
    if (strpos($html, 'SearchAction') === false) {
        return $html;
    }
    return (string) preg_replace_callback(
        '#(<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>)(.*?)(</script>)#is',
        function ($m) {
            if (strpos($m[2], 'SearchAction') === false) {
                return $m[0];
            }
            $json = json_decode($m[2], true);
            if (! is_array($json)) {
                return $m[0];
            }
            if (isset($json['@graph']) && is_array($json['@graph'])) {
                foreach ($json['@graph'] as $i => $node) {
                    if (is_array($node)) {
                        $json['@graph'][$i] = hn_seo_bd_sans_searchaction($node);
                    }
                }
            } else {
                $json = hn_seo_bd_sans_searchaction($json);
            }
            $encode = wp_json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP);
            return is_string($encode) ? $m[1] . "\n" . $encode . "\n" . $m[3] : $m[0];
        },
        $html
    );
}

// ─── Onglet de réglages ────────────────────────────────────────────────────

add_action('admin_init', function () {
    register_setting('hn_toolkit_seo_breakdance', 'hn_seo_breakdance', ['sanitize_callback' => 'hn_seo_bd_nettoyer_formulaire']);
});

/**
 * Nettoyage du formulaire : une case décochée n'est pas envoyée.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_seo_bd_nettoyer_formulaire($v): array {
    $v = is_array($v) ? $v : [];
    foreach (['accueil', 'pages', 'rendu', 'robots_terme', 'searchaction'] as $cle) {
        $v[$cle] = ! empty($v[$cle]);
    }
    return hn_seo_bd_nettoyer($v);
}

add_filter('hn_toolkit_tabs', function (array $tabs): array {
    $tabs['seo_breakdance'] = ['label' => 'SEO Breakdance', 'render' => 'hn_seo_bd_render_settings'];
    return $tabs;
});

/**
 * Avertissement « ancien code présent » sous une option.
 */
function hn_seo_bd_render_doublon(string $partie): void {
    $ancien = hn_seo_bd_doublon($partie);
    if ($ancien === '') {
        return;
    }
    printf(
        '<p class="description" style="color:#b32d2e"><strong>Inactive ici : %s fait déjà ce travail.</strong> Pour passer sur le module, cochez l\'option puis retirez l\'ancien code (ou seulement la partie concernée si le fichier fait autre chose). Le module prend le relais à la requête suivante.</p>',
        esc_html($ancien)
    );
}

/**
 * Nombre de contenus dont le rendu est en cache.
 */
function hn_seo_bd_nb_rendus(): int {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", HN_SEO_BD_META_HTML));
}

/**
 * Onglet SEO Breakdance.
 */
function hn_seo_bd_render_settings(): void {
    $r       = hn_seo_bd_reglages();
    $nom     = 'hn_seo_breakdance';
    $plugins = hn_seo_bd_plugins_seo();
    $noms    = ['lw' => 'LW SEO', 'rankmath' => 'Rank Math', 'slim' => 'Slim SEO'];
    $actifs  = [];
    foreach ($plugins as $cle => $actif) {
        if ($actif) {
            $actifs[] = $noms[$cle];
        }
    }
    $accueil_statique = get_option('show_on_front') === 'page' && (int) get_option('page_on_front') > 0;
    settings_errors('hn_seo_breakdance');
    ?>
    <p style="max-width:760px">Correctifs SEO propres aux sites Breakdance. Plugin SEO détecté : <strong><?php echo esc_html($actifs ? implode(', ', $actifs) : 'aucun'); ?></strong>. Les parties liées à un plugin absent n'ont simplement pas d'effet.</p>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields('hn_toolkit_seo_breakdance'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Pages paginées en double</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[accueil]" value="1" <?php checked($r['accueil']); ?>> Accueil statique : <code>/page/2/</code>, <code>/page/3/</code> et <code>?paged=N</code></label>
                    <?php if (! $accueil_statique): ?>
                        <p class="description">L'accueil de ce site n'est pas une page statique : sa pagination est réelle et n'est pas touchée.</p>
                    <?php endif; ?>
                    <?php hn_seo_bd_render_doublon('accueil'); ?>
                    <p style="margin-top:8px"><label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[pages]" value="1" <?php checked($r['pages']); ?>> Autres pages statiques : <code>/contact/page/2/</code></label></p>
                    <p class="description">Ces adresses répondent 200 avec le contenu de la page et une balise canonique vers elle (motif Search Console « Autre page avec balise canonique correcte »). Les archives, le blog et la recherche ne sont jamais concernés. Une page dont le contenu Breakdance contient une boucle paginée (Post Loop ou Posts List, y compris dans un bloc global) est laissée telle quelle ; une boucle placée dans un modèle Breakdance n'est pas détectée : filtre <code>hn_seo_bd_pagination_reelle</code>.</p>
                    <fieldset style="margin-top:8px">
                        <legend class="screen-reader-text">Réponse</legend>
                        <label><input type="radio" name="<?php echo esc_attr($nom); ?>[mode]" value="301" <?php checked($r['mode'], '301'); ?>> Redirection 301 vers la page sans pagination</label><br>
                        <label><input type="radio" name="<?php echo esc_attr($nom); ?>[mode]" value="404" <?php checked($r['mode'], '404'); ?>> Erreur 404</label>
                    </fieldset>
                </td>
            </tr>
            <tr>
                <th scope="row">Contenu rendu</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[rendu]" value="1" <?php checked($r['rendu']); ?>> Rank Math : analyser le contenu affiché par Breakdance</label>
                    <p class="description">Rank Math lit le contenu WordPress, vide sur une page Breakdance : le score SEO reste « N/A » et le compteur de liens à 0. La page est rendue par une requête du site vers lui-même, puis gardée en cache jusqu'à sa prochaine modification ; le rendu se refait en tâche de fond après chaque enregistrement dans Breakdance. Pour tout préparer d'un coup : <code>wp hn-toolkit seo render --links</code>, puis Rank Math &gt; Statut et outils &gt; Recalculer les notes SEO. Sans effet avec LW SEO et Slim SEO, qui n'analysent pas le contenu (pour une page Breakdance, LW SEO reçoit déjà le contenu rendu par Breakdance pour son Markdown).</p>
                    <p class="description">Contenus en cache : <?php echo (int) hn_seo_bd_nb_rendus(); ?>.</p>
                    <?php hn_seo_bd_render_doublon('rendu'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Robots des termes</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[robots_terme]" value="1" <?php checked($r['robots_terme']); ?>> Rank Math : un terme réglé sur « index » reste indexable même sans contenu</label>
                    <p class="description">Rank Math applique « noindex des archives vides » après le réglage du terme : une archive sans contenu mais avec une vraie description ne pouvait pas être indexée. Seuls les termes qui portent explicitement « index » sont concernés. LW SEO n'a pas de noindex des archives vides : rien à corriger.</p>
                    <?php hn_seo_bd_render_doublon('robots_terme'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Recherche dans le schéma</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[searchaction]" value="1" <?php checked($r['searchaction']); ?>> Retirer le SearchAction du schéma WebSite</label>
                    <p class="description">À cocher seulement si le site n'a pas de recherche : le balisage annonce sinon à Google une recherche interne qui n'existe pas. Rank Math, LW SEO et Slim SEO. Le reste du schéma n'est pas modifié.</p>
                    <?php hn_seo_bd_render_doublon('searchaction'); ?>
                </td>
            </tr>
        </table>
        <?php submit_button(); ?>
    </form>
    <?php
}
