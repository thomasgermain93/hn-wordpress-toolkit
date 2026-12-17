<?php
/**
 * Module « Admin et marque blanche ».
 *
 * Reprend dans le Toolkit les réglages d'admin posés à la main ou par
 * l'extension White Label sur le parc. Chaque partie s'active séparément dans
 * Réglages > HN Toolkit > Admin (option hn_admin) :
 *
 *  - ordre      : ordre du menu, Médias sous Apparence, Rank Math, SCF et
 *                 LW Plugins en bas (ex archipel-admin-menu-order.php,
 *                 jmd-admin-menu.php) ;
 *  - masquer    : menus et entrées de la barre d'admin masqués aux clients
 *                 (ex White Label, snippet « Masquer les menus RankMath ») ;
 *  - actualites : « Articles » renommé en « Actualités »
 *                 (ex rename-posts-to-actualites.php) ;
 *  - colonne_image, colonne_modifie : colonnes « Image » et « Modifié le »
 *                 dans les listes d'admin (ex lemef-admin-modified-column.php,
 *                 snippets « Add Featured Image Column ») ;
 *  - metaboxes  : boîtes de l'éditeur masquées aux clients (extrait,
 *                 étiquettes, catégories, discussion, champs personnalisés) ;
 *  - connexion  : logo, lien et couleur de la page de connexion (ex White Label) ;
 *  - pied       : crédit dans le pied de page de l'admin et logo HN à la place
 *                 du logo WordPress dans la barre d'admin (ex White Label) ;
 *  - classique  : éditeur classique et widgets classiques, en option
 *                 (ex extensions Classic Editor et Classic Widgets).
 *
 * « Clients » = tous les comptes hors liste agence (domaine e-mail ou
 * identifiants), quel que soit leur rôle. Les comptes agence voient tout.
 * Masquer n'est pas interdire : une adresse d'admin tapée à la main reste
 * accessible selon les droits WordPress du compte. Aucun blocage ni
 * redirection, ce qui évite les 403 vécus sur les rôles restreints (Kaleo).
 *
 * Doublons : si l'ancien code ou l'extension équivalente est encore actif, la
 * partie correspondante reste inactive et la page de réglages l'indique. Les
 * colonnes ne sont jamais ajoutées en double : si une colonne équivalente
 * existe déjà dans la liste, le module n'ajoute pas la sienne.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

// ─── Réglages ──────────────────────────────────────────────────────────────

/**
 * Valeurs par défaut à l'activation du module.
 *
 * L'ordre du menu, les colonnes, la page de connexion et le pied de page sont
 * cosmétiques et actifs d'emblée. Le masquage, le renommage, les boîtes et
 * l'éditeur classique changent ce que le client voit : ils se cochent à la main.
 *
 * @return array<string, mixed>
 */
function hn_admin_defauts(): array {
    return [
        'ordre'           => true,
        'masquer'         => false,
        'menus'           => [],
        'barre'           => [],
        'barre_autres'    => [],
        'toolkit'         => true,
        'domaine'         => 'hungrynuggets.com',
        'identifiants'    => [],
        'actualites'      => false,
        'colonne_image'   => true,
        'colonne_modifie' => true,
        'metaboxes'       => false,
        'boites'          => ['etiquettes', 'extrait', 'discussion', 'champs'],
        'connexion'       => true,
        'logo'            => '',
        'lien'            => 'https://hungrynuggets.com/',
        'nom'             => 'Hungry Nuggets',
        'couleur'         => '#121c30',
        'pied'            => true,
        'pied_texte'      => 'Site réalisé par Hungry Nuggets',
        'pied_lien'       => 'https://hungrynuggets.com/',
        'classique'       => false,
    ];
}

/**
 * Boîtes de l'éditeur que le module sait masquer.
 *
 * - classique : identifiants remove_meta_box() de l'éditeur classique ;
 * - blocs     : noms de panneaux de l'éditeur de blocs (removeEditorPanel).
 *
 * @return array<string, array{label: string, classique: string[], blocs: string[]}>
 */
function hn_admin_boites(): array {
    return [
        'extrait'    => ['label' => 'Extrait', 'classique' => ['postexcerpt'], 'blocs' => ['post-excerpt']],
        'etiquettes' => ['label' => 'Étiquettes', 'classique' => ['tagsdiv-post_tag'], 'blocs' => ['taxonomy-panel-post_tag']],
        'categories' => ['label' => 'Catégories', 'classique' => ['categorydiv'], 'blocs' => ['taxonomy-panel-category']],
        'discussion' => ['label' => 'Discussion (commentaires et rétroliens)', 'classique' => ['commentstatusdiv', 'commentsdiv', 'trackbacksdiv'], 'blocs' => ['discussion-panel']],
        'champs'     => ['label' => 'Champs personnalisés', 'classique' => ['postcustom'], 'blocs' => []],
    ];
}

/**
 * Liste de chaînes nettoyée (texte simple, sans doublon ni vide).
 *
 * Les identifiants de menu ne passent pas par sanitize_key() : des slugs comme
 * edit.php?post_type=page ou options-general.php?page=updraftplus le perdraient.
 *
 * @param  mixed $liste Tableau, ou texte séparé par des virgules ou des retours à la ligne.
 * @return string[]
 */
function hn_admin_liste($liste): array {
    if (is_string($liste)) {
        $liste = preg_split('/[\r\n,]+/', $liste);
    }
    $liste = is_array($liste) ? $liste : [];
    $out   = [];
    foreach ($liste as $valeur) {
        if (! is_scalar($valeur)) {
            continue;
        }
        $valeur = trim(sanitize_text_field((string) $valeur));
        if ($valeur !== '') {
            $out[] = $valeur;
        }
    }
    return array_values(array_unique($out));
}

/**
 * Nettoie le tableau de réglages.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_admin_nettoyer($v): array {
    $v   = is_array($v) ? $v : [];
    $def = hn_admin_defauts();
    $out = [];
    foreach (['ordre', 'masquer', 'toolkit', 'actualites', 'colonne_image', 'colonne_modifie', 'metaboxes', 'connexion', 'pied', 'classique'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? (bool) $v[$cle] : $def[$cle];
    }

    foreach (['menus', 'barre', 'barre_autres'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? hn_admin_liste($v[$cle]) : $def[$cle];
    }

    $boites        = isset($v['boites']) ? hn_admin_liste($v['boites']) : $def['boites'];
    $out['boites'] = array_values(array_intersect($boites, array_keys(hn_admin_boites())));

    $domaine        = isset($v['domaine']) ? strtolower(trim((string) $v['domaine'])) : $def['domaine'];
    $domaine        = ltrim($domaine, '@');
    $out['domaine'] = preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domaine) ? $domaine : '';

    $ids = isset($v['identifiants']) ? $v['identifiants'] : [];
    if (is_string($ids)) {
        $ids = preg_split('/[\r\n,]+/', $ids);
    }
    $ids                 = array_map('trim', array_map('sanitize_user', array_map('strval', is_array($ids) ? $ids : [])));
    $out['identifiants'] = array_values(array_unique(array_filter($ids, 'strlen')));

    foreach (['lien', 'pied_lien'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? esc_url_raw(trim((string) $v[$cle]), ['http', 'https']) : $def[$cle];
    }
    $out['logo'] = isset($v['logo']) ? esc_url_raw(trim((string) $v['logo']), ['http', 'https']) : $def['logo'];

    foreach (['nom', 'pied_texte'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? sanitize_text_field((string) $v[$cle]) : $def[$cle];
    }

    $couleur        = isset($v['couleur']) ? sanitize_hex_color((string) $v['couleur']) : $def['couleur'];
    $out['couleur'] = $couleur ? $couleur : $def['couleur'];

    return $out;
}

/**
 * Réglages courants (mémorisés pour la requête, invalidés à l'enregistrement).
 *
 * @return array<string, mixed>
 */
function hn_admin_reglages(): array {
    if (! isset($GLOBALS['hn_admin_reglages'])) {
        $GLOBALS['hn_admin_reglages'] = hn_admin_nettoyer(get_option('hn_admin', hn_admin_defauts()));
    }
    return $GLOBALS['hn_admin_reglages'];
}

$hn_admin_vider_cache = function () {
    unset($GLOBALS['hn_admin_reglages']);
};
add_action('add_option_hn_admin', $hn_admin_vider_cache);
add_action('update_option_hn_admin', $hn_admin_vider_cache);
add_action('delete_option_hn_admin', $hn_admin_vider_cache);
unset($hn_admin_vider_cache);

/**
 * Extension active ? Lit l'option active_plugins, car is_plugin_active()
 * n'est pas chargée sur wp-login.php ni sur le front.
 */
function hn_admin_extension_active(string $fichier): bool {
    $actives = (array) get_option('active_plugins', []);
    if (in_array($fichier, $actives, true)) {
        return true;
    }
    if (is_multisite()) {
        $reseau = (array) get_site_option('active_sitewide_plugins', []);
        return isset($reseau[$fichier]);
    }
    return false;
}

/**
 * Réglage White Label rempli ? (extension active et marque blanche activée)
 *
 * @param string $partie connexion|pied|masquer
 */
function hn_admin_white_label(string $partie): bool {
    if (! hn_admin_extension_active('white-label/white-label.php')) {
        return false;
    }
    $general = get_option('white_label_general');
    if (! is_array($general) || ($general['enable_white_label'] ?? '') !== 'on') {
        return false;
    }
    if ($partie === 'connexion') {
        $login = get_option('white_label_login');
        return is_array($login) && (! empty($login['login_logo_file']) || ! empty($login['business_url']) || ! empty($login['login_button_background_color']));
    }
    if ($partie === 'pied') {
        $tweaks = get_option('white_label_visual_tweaks');
        return is_array($tweaks) && (! empty($tweaks['admin_footer_credit']) || ($tweaks['admin_remove_wp_logo'] ?? '') === 'on');
    }
    if ($partie === 'masquer') {
        $menus = get_option('white_label_menus');
        return is_array($menus) && ! empty($menus['hidden_sidebar_menus']['parents']) && is_array($menus['hidden_sidebar_menus']['parents']);
    }
    return false;
}

/**
 * Ancien code équivalent encore en place pour une partie, ou '' s'il n'y en a pas.
 *
 * Fichier dans mu-plugins, avec une chaîne qui doit y figurer quand le fichier
 * fait aussi autre chose (rename-posts-to-actualites.php décode aussi les
 * libellés SCF), extension active, ou snippet FluentSnippets publié.
 *
 * @param  string $partie ordre|masquer|actualites|connexion|pied|classique
 * @return string Description de l'ancien code, pour l'afficher.
 */
function hn_admin_doublon(string $partie): string {
    static $memo = [];
    if (isset($memo[$partie])) {
        return $memo[$partie];
    }

    $fichiers = [
        'ordre'      => [
            'archipel-admin-menu-order.php' => '',
            'jmd-admin-menu.php'            => 'menu_order',
        ],
        'actualites' => [
            'rename-posts-to-actualites.php' => 'post_type_labels_post',
            'jmd-admin-menu.php'             => "'edit.php'",
        ],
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

    if ($trouve === '' && in_array($partie, ['connexion', 'pied', 'masquer'], true) && hn_admin_white_label($partie)) {
        $trouve = 'l\'extension White Label';
    }

    if ($trouve === '' && $partie === 'masquer') {
        $snippets = glob(WP_CONTENT_DIR . '/fluent-snippet-storage/*masquer-les-menus*.php');
        foreach (is_array($snippets) ? $snippets : [] as $fichier) {
            $entete = (string) file_get_contents($fichier, false, null, 0, 2048);
            if (strpos($entete, '@status: published') !== false) {
                $trouve = 'le snippet FluentSnippets « Masquer les menus » (' . basename($fichier) . ')';
                break;
            }
        }
    }

    if ($trouve === '' && $partie === 'classique' && hn_admin_extension_active('classic-editor/classic-editor.php')) {
        $trouve = 'l\'extension Classic Editor';
    }

    $memo[$partie] = $trouve;
    return $trouve;
}

/**
 * La partie est-elle cochée et sans ancien code équivalent ?
 */
function hn_admin_actif(string $partie): bool {
    $r = hn_admin_reglages();
    return ! empty($r[$partie]) && hn_admin_doublon($partie) === '';
}

/**
 * Le compte est-il un compte agence (domaine e-mail ou identifiant listé) ?
 *
 * @param WP_User|null $user
 * @param array|null   $reglages Réglages à utiliser (par défaut, les réglages courants).
 */
function hn_admin_compte_agence($user, $reglages = null): bool {
    if (! $user instanceof WP_User || ! $user->ID) {
        return false;
    }
    $r = is_array($reglages) ? $reglages : hn_admin_reglages();

    if (in_array($user->user_login, $r['identifiants'], true)) {
        return true;
    }
    $suffixe = '@' . $r['domaine'];
    $email   = strtolower((string) $user->user_email);
    return $r['domaine'] !== '' && strlen($email) > strlen($suffixe) && substr($email, -strlen($suffixe)) === $suffixe;
}

/**
 * Le compte connecté est-il un client (connecté et hors liste agence) ?
 */
function hn_admin_est_client(): bool {
    if (! is_user_logged_in()) {
        return false;
    }
    return ! hn_admin_compte_agence(wp_get_current_user());
}

/**
 * URL d'un fichier du dossier assets du Toolkit.
 */
function hn_admin_asset(string $fichier): string {
    return plugin_dir_url(HN_TOOLKIT_FILE) . 'assets/' . $fichier;
}

// ─── 1. Ordre du menu ──────────────────────────────────────────────────────

/**
 * Menus envoyés en bas du menu d'admin, dans cet ordre.
 *
 * Filtre `hn_admin_menus_en_bas` pour en ajouter.
 *
 * @return string[]
 */
function hn_admin_menus_en_bas(): array {
    return (array) apply_filters('hn_admin_menus_en_bas', ['rank-math', 'edit.php?post_type=acf-field-group', 'lw-plugins']);
}

/**
 * Nouvel ordre : Médias juste après Apparence, menus SEO et SCF en bas.
 *
 * @param  string[] $ordre Slugs du menu dans l'ordre courant (séparateurs compris).
 * @return string[]
 */
function hn_admin_ordonner(array $ordre): array {
    $bas    = hn_admin_menus_en_bas();
    $medias = in_array('upload.php', $ordre, true) && in_array('themes.php', $ordre, true);
    $out    = [];
    $fin    = [];
    foreach ($ordre as $slug) {
        if ($medias && $slug === 'upload.php') {
            continue;
        }
        if (in_array($slug, $bas, true)) {
            $fin[array_search($slug, $bas, true)] = $slug;
            continue;
        }
        $out[] = $slug;
        if ($medias && $slug === 'themes.php') {
            $out[] = 'upload.php';
        }
    }
    ksort($fin);
    return array_merge($out, array_values($fin));
}

if (hn_admin_actif('ordre')) {
    add_filter('custom_menu_order', '__return_true');
    add_filter('menu_order', function ($ordre) {
        return is_array($ordre) ? hn_admin_ordonner($ordre) : $ordre;
    }, 20);
}

// ─── 2. Menus et barre d'admin masqués aux clients ─────────────────────────

/**
 * Requête de la page Réglages > HN Toolkit ?
 */
function hn_admin_page_reglages(): bool {
    return isset($_GET['page']) && sanitize_key(wp_unslash($_GET['page'])) === 'hn-toolkit-config';
}

/**
 * Menus de premier niveau tels qu'enregistrés, avant masquage, pour la page de
 * réglages (seulement sur cette page).
 */
add_action('admin_menu', function () {
    if (! hn_admin_page_reglages()) {
        return;
    }
    global $menu;
    $liste = [];
    foreach ((array) $menu as $item) {
        if (empty($item[2]) || strpos((string) ($item[4] ?? ''), 'wp-menu-separator') !== false || ! current_user_can((string) ($item[1] ?? 'manage_options'))) {
            continue;
        }
        $libelle = trim(wp_strip_all_tags(preg_replace('#<span[^>]*class="[^"]*(?:count|update-plugins|awaiting-mod)[^"]*"[^>]*>.*?</span>#s', '', (string) $item[0])));
        $liste[(string) $item[2]] = $libelle !== '' ? $libelle : (string) $item[2];
    }
    $GLOBALS['hn_admin_menus_vus'] = $liste;
}, 99998);

/**
 * Entrées de premier niveau de la barre d'admin, avant masquage, pour la page
 * de réglages. Le compte et le bouton de menu mobile ne sont pas proposés.
 *
 * @param WP_Admin_Bar $barre
 */
function hn_admin_noter_barre($barre): void {
    if (! is_admin() || ! hn_admin_page_reglages() || ! $barre instanceof WP_Admin_Bar) {
        return;
    }
    $liste = [];
    foreach ((array) $barre->get_nodes() as $id => $noeud) {
        if (! in_array($noeud->parent, [false, '', 'top-secondary'], true) || in_array($id, ['top-secondary', 'my-account', 'menu-toggle'], true)) {
            continue;
        }
        $libelle    = trim(wp_strip_all_tags((string) $noeud->title));
        $liste[$id] = $libelle !== '' ? $libelle : $id;
    }
    $GLOBALS['hn_admin_barre_vue'] = $liste;
}

if (hn_admin_actif('masquer')) {
    add_action('admin_menu', function () {
        if (! hn_admin_est_client()) {
            return;
        }
        $r = hn_admin_reglages();
        foreach ($r['menus'] as $slug) {
            remove_menu_page($slug);
        }
        if ($r['toolkit']) {
            remove_submenu_page('options-general.php', 'hn-toolkit-config');
        }
    }, 99999);

    add_action('wp_before_admin_bar_render', function () {
        global $wp_admin_bar;
        hn_admin_noter_barre($wp_admin_bar);
        if (! hn_admin_est_client() || ! $wp_admin_bar instanceof WP_Admin_Bar) {
            return;
        }
        $r = hn_admin_reglages();
        foreach (array_merge($r['barre'], $r['barre_autres']) as $id) {
            $wp_admin_bar->remove_node($id);
        }
    }, 99999);
} else {
    add_action('wp_before_admin_bar_render', function () {
        global $wp_admin_bar;
        hn_admin_noter_barre($wp_admin_bar);
    }, 99999);
}

// ─── 3. « Articles » renommé en « Actualités » ─────────────────────────────

if (hn_admin_actif('actualites')) {
    add_filter('post_type_labels_post', function ($labels) {
        $nouveaux = [
            'name'                     => 'Actualités',
            'singular_name'            => 'Actualité',
            'menu_name'                => 'Actualités',
            'name_admin_bar'           => 'Actualité',
            'add_new'                  => 'Ajouter une actualité',
            'add_new_item'             => 'Ajouter une actualité',
            'new_item'                 => 'Nouvelle actualité',
            'edit_item'                => 'Modifier l\'actualité',
            'view_item'                => 'Voir l\'actualité',
            'view_items'               => 'Voir les actualités',
            'all_items'                => 'Toutes les actualités',
            'search_items'             => 'Rechercher des actualités',
            'not_found'                => 'Aucune actualité trouvée',
            'not_found_in_trash'       => 'Aucune actualité trouvée dans la corbeille',
            'archives'                 => 'Archives des actualités',
            'attributes'               => 'Attributs de l\'actualité',
            'filter_items_list'        => 'Filtrer la liste des actualités',
            'items_list_navigation'    => 'Navigation dans la liste des actualités',
            'items_list'               => 'Liste des actualités',
            'filter_by_date'           => 'Filtrer les actualités par date',
            'insert_into_item'         => 'Insérer dans l\'actualité',
            'uploaded_to_this_item'    => 'Téléversé sur cette actualité',
            'item_published'           => 'Actualité publiée.',
            'item_published_privately' => 'Actualité publiée en privé.',
            'item_reverted_to_draft'   => 'Actualité repassée en brouillon.',
            'item_scheduled'           => 'Actualité planifiée.',
            'item_updated'             => 'Actualité mise à jour.',
            'item_link'                => 'Lien vers l\'actualité',
            'item_link_description'    => 'Un lien vers une actualité.',
        ];
        foreach ($nouveaux as $cle => $valeur) {
            $labels->$cle = $valeur;
        }
        return $labels;
    });
}

// ─── 4. Colonnes « Image » et « Modifié le » ───────────────────────────────

/**
 * Clés de colonnes déjà utilisées pour la même chose par d'autres codes
 * (snippets, Admin Columns, mu-plugins) : si l'une est présente, on n'ajoute rien.
 */
function hn_admin_colonnes_existantes(string $type): array {
    if ($type === 'image') {
        return ['featured_image', 'featured-image', 'thumbnail', 'thumb', 'membres_thumb', 'image', 'hn_image'];
    }
    return ['modified', 'last_modified', 'date_modified', 'hn_modifie'];
}

/**
 * Ajoute les colonnes du module à la liste d'un type de contenu.
 *
 * @param  array  $colonnes
 * @param  string $post_type
 * @return array
 */
function hn_admin_ajouter_colonnes(array $colonnes, string $post_type): array {
    $r     = hn_admin_reglages();
    $image = $r['colonne_image'] && post_type_supports($post_type, 'thumbnail')
        && ! array_intersect(array_keys($colonnes), hn_admin_colonnes_existantes('image'));
    $modif = $r['colonne_modifie']
        && ! array_intersect(array_keys($colonnes), hn_admin_colonnes_existantes('modifie'));
    if (! $image && ! $modif) {
        return $colonnes;
    }

    $out = [];
    foreach ($colonnes as $cle => $libelle) {
        $out[$cle] = $libelle;
        if ($image && $cle === 'cb') {
            $out['hn_image'] = '<span class="screen-reader-text">Image mise en avant</span>';
        }
        if ($modif && $cle === 'date') {
            $out['hn_modifie'] = 'Modifié le';
        }
    }
    if ($image && ! isset($out['hn_image'])) {
        $out = array_merge(['hn_image' => '<span class="screen-reader-text">Image mise en avant</span>'], $out);
    }
    if ($modif && ! isset($out['hn_modifie'])) {
        $out['hn_modifie'] = 'Modifié le';
    }
    return $out;
}

/**
 * Contenu d'une cellule des colonnes du module.
 */
function hn_admin_afficher_colonne(string $colonne, int $post_id): void {
    if ($colonne === 'hn_image') {
        $miniature = get_the_post_thumbnail($post_id, [48, 48], ['alt' => '']);
        if ($miniature) {
            $lien = get_edit_post_link($post_id);
            echo $lien ? '<a href="' . esc_url($lien) . '">' . $miniature . '</a>' : $miniature; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML généré par WordPress.
        }
        return;
    }
    if ($colonne !== 'hn_modifie') {
        return;
    }
    $gmt = get_post_field('post_modified_gmt', $post_id);
    if (! $gmt || $gmt === '0000-00-00 00:00:00') {
        return;
    }
    $horodatage = strtotime($gmt . ' UTC');
    echo esc_html(wp_date((string) get_option('date_format'), $horodatage));
    echo '<br><span class="hn-modifie-heure">' . esc_html(wp_date((string) get_option('time_format'), $horodatage)) . '</span>';
}

/**
 * Branche les colonnes du module sur la liste d'un type de contenu.
 */
function hn_admin_brancher_colonnes(string $type): void {
    if ($type === '' || ! post_type_exists($type)) {
        return;
    }
    add_filter("manage_{$type}_posts_columns", function ($colonnes) use ($type) {
        return is_array($colonnes) ? hn_admin_ajouter_colonnes($colonnes, $type) : $colonnes;
    }, 20);
    add_action("manage_{$type}_posts_custom_column", function ($colonne, $post_id) {
        hn_admin_afficher_colonne((string) $colonne, (int) $post_id);
    }, 10, 2);
    add_filter("manage_edit-{$type}_sortable_columns", function ($colonnes) {
        $colonnes['hn_modifie'] = ['modified', true];
        return $colonnes;
    });
}

if (hn_admin_actif('colonne_image') || hn_admin_actif('colonne_modifie')) {
    add_action('load-edit.php', function () {
        $ecran = get_current_screen();
        if (! $ecran || ! $ecran->post_type) {
            return;
        }
        hn_admin_brancher_colonnes($ecran->post_type);
        add_action('admin_head', function () {
            echo '<style>.wp-list-table .column-hn_image{width:56px}.wp-list-table .column-hn_image img{width:48px;height:48px;object-fit:cover;border-radius:4px;display:block}.wp-list-table .column-hn_modifie{width:120px}.hn-modifie-heure{color:#646970;font-size:12px}</style>';
        });
    });
    // Modification rapide : la ligne est rendue à nouveau par admin-ajax.php, où load-edit.php ne passe pas.
    add_action('wp_ajax_inline-save', function () {
        $type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : '';
        hn_admin_brancher_colonnes($type);
    }, 0);
}

// ─── 5. Boîtes de l'éditeur masquées aux clients ───────────────────────────

if (hn_admin_actif('metaboxes')) {
    add_action('add_meta_boxes', function ($post_type) {
        if (! hn_admin_est_client()) {
            return;
        }
        $boites = hn_admin_boites();
        foreach (hn_admin_reglages()['boites'] as $cle) {
            foreach ($boites[$cle]['classique'] as $id) {
                foreach (['normal', 'advanced', 'side'] as $contexte) {
                    remove_meta_box($id, $post_type, $contexte);
                }
            }
        }
    }, 99);

    add_action('enqueue_block_editor_assets', function () {
        if (! hn_admin_est_client()) {
            return;
        }
        $ecran = get_current_screen();
        if (! $ecran || $ecran->base !== 'post') {
            return;
        }
        $boites   = hn_admin_boites();
        $panneaux = [];
        foreach (hn_admin_reglages()['boites'] as $cle) {
            $panneaux = array_merge($panneaux, $boites[$cle]['blocs']);
        }
        if (! $panneaux) {
            return;
        }
        // removeEditorPanel retire le panneau de l'interface sans toucher aux préférences du compte.
        $js = 'wp.domReady(function(){var d=wp.data.dispatch("core/editor");if(!d||!d.removeEditorPanel){d=wp.data.dispatch("core/edit-post");}'
            . 'if(!d||!d.removeEditorPanel){return;}' . wp_json_encode(array_values($panneaux)) . '.forEach(function(p){d.removeEditorPanel(p);});});';
        wp_add_inline_script('wp-edit-post', $js);
    });
}

// ─── 6. Page de connexion ──────────────────────────────────────────────────

if (hn_admin_actif('connexion')) {
    add_action('login_enqueue_scripts', function () {
        $r       = hn_admin_reglages();
        $logo    = $r['logo'] !== '' ? $r['logo'] : hn_admin_asset('hn-logo.svg');
        $couleur = $r['couleur'];
        $css     = '#login h1 a,.login h1 a{background-image:url("' . esc_url($logo) . '");background-size:contain;background-position:center;width:100%;max-width:320px;height:96px;}'
            . '.wp-core-ui .button-primary{background:' . $couleur . ';border-color:' . $couleur . ';}'
            . '.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:' . $couleur . ';border-color:' . $couleur . ';filter:brightness(1.15);}'
            . '.login #backtoblog a:hover,.login #nav a:hover,.login .privacy-policy-link:hover{color:' . $couleur . ';}'
            . '.login input[type=text]:focus,.login input[type=password]:focus,.login input[type=checkbox]:focus{border-color:' . $couleur . ';box-shadow:0 0 0 1px ' . $couleur . ';}';
        wp_add_inline_style('login', $css);
    });
    add_filter('login_headerurl', function ($url) {
        $lien = hn_admin_reglages()['lien'];
        return $lien !== '' ? $lien : $url;
    });
    add_filter('login_headertext', function ($texte) {
        $nom = hn_admin_reglages()['nom'];
        return $nom !== '' ? $nom : $texte;
    });
}

// ─── 7. Pied de page de l'admin et logo de la barre d'admin ────────────────

if (hn_admin_actif('pied')) {
    add_filter('admin_footer_text', function ($texte) {
        $r = hn_admin_reglages();
        if ($r['pied_texte'] === '') {
            return $texte;
        }
        if ($r['pied_lien'] === '') {
            return esc_html($r['pied_texte']);
        }
        return '<a href="' . esc_url($r['pied_lien']) . '" target="_blank" rel="noopener">' . esc_html($r['pied_texte']) . '</a>';
    }, 20);

    // Logo HN en tête de la barre d'admin, à la place du logo WordPress (ajouté en priorité 10).
    add_action('admin_bar_menu', function ($barre) {
        $r = hn_admin_reglages();
        $barre->add_node([
            'id'    => 'hn-logo',
            'title' => '<span class="hn-logo-image" aria-hidden="true"></span><span class="screen-reader-text">Hungry Nuggets</span>',
            'href'  => $r['pied_lien'] !== '' ? $r['pied_lien'] : false,
            'meta'  => ['target' => '_blank', 'rel' => 'noopener', 'title' => 'Hungry Nuggets'],
        ]);
    }, 5);
    add_action('admin_bar_menu', function ($barre) {
        $barre->remove_node('wp-logo');
    }, 11);

    $hn_admin_css_barre = function () {
        if (! is_admin_bar_showing()) {
            return;
        }
        echo '<style id="hn-admin-logo">#wpadminbar #wp-admin-bar-hn-logo>.ab-item{padding:0 8px;}#wpadminbar #wp-admin-bar-hn-logo .hn-logo-image{display:inline-block;width:38px;height:100%;background:url("' . esc_url(hn_admin_asset('hn-logo-blanc.svg')) . '") center/contain no-repeat;vertical-align:top;}</style>';
    };
    add_action('admin_head', $hn_admin_css_barre);
    add_action('wp_head', $hn_admin_css_barre);
    unset($hn_admin_css_barre);
}

// ─── 8. Éditeur classique ──────────────────────────────────────────────────

if (hn_admin_actif('classique')) {
    add_filter('use_block_editor_for_post', '__return_false', 100);
    add_filter('use_widgets_block_editor', '__return_false', 100);
}

// ─── Onglet de réglages ────────────────────────────────────────────────────

add_action('admin_init', function () {
    register_setting('hn_toolkit_admin', 'hn_admin', ['sanitize_callback' => 'hn_admin_nettoyer_formulaire']);
});

/**
 * Nettoyage du formulaire : une case décochée n'est pas envoyée.
 *
 * Garde-fou : le masquage n'est pas enregistré si le compte qui enregistre
 * n'est pas lui-même un compte agence avec la liste soumise (il se
 * masquerait les menus à lui-même).
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_admin_nettoyer_formulaire($v): array {
    $v = is_array($v) ? $v : [];
    foreach (['ordre', 'masquer', 'toolkit', 'actualites', 'colonne_image', 'colonne_modifie', 'metaboxes', 'connexion', 'pied', 'classique'] as $cle) {
        $v[$cle] = ! empty($v[$cle]);
    }
    foreach (['menus', 'barre', 'boites'] as $cle) {
        if (! isset($v[$cle])) {
            $v[$cle] = [];
        }
    }
    $out = hn_admin_nettoyer($v);

    if ($out['masquer'] && is_user_logged_in() && ! hn_admin_compte_agence(wp_get_current_user(), $out)) {
        $out['masquer'] = false;
        add_settings_error(
            'hn_admin',
            'masquer_refuse',
            'Masquage non activé : votre compte n\'est pas reconnu comme compte agence avec ces réglages, les menus cochés vous seraient masqués aussi. Ajoutez votre identifiant ou le domaine de votre adresse e-mail à la liste agence.',
            'error'
        );
    }
    return $out;
}

add_filter('hn_toolkit_tabs', function (array $tabs): array {
    $tabs['admin'] = ['label' => 'Admin', 'render' => 'hn_admin_render_settings'];
    return $tabs;
});

/**
 * Avertissement « ancien code présent » sous une option.
 */
function hn_admin_render_doublon(string $partie): void {
    $ancien = hn_admin_doublon($partie);
    if ($ancien === '') {
        return;
    }
    printf(
        '<p class="description" style="color:#b32d2e"><strong>Inactive ici : %s fait déjà ce travail.</strong> Pour passer sur le module, cochez l\'option puis retirez l\'ancien code ou désactivez le réglage de l\'extension. Le module prend le relais à la requête suivante.</p>',
        esc_html($ancien)
    );
}

/**
 * Cases à cocher d'une liste (menus, barre d'admin), y compris les valeurs
 * enregistrées qui ne sont plus présentes (extension désactivée).
 *
 * @param string               $nom      Nom du champ (tableau).
 * @param array<string,string> $vus      identifiant => libellé.
 * @param string[]             $coches   Valeurs enregistrées.
 */
function hn_admin_render_cases(string $nom, array $vus, array $coches): void {
    foreach ($coches as $valeur) {
        if (! isset($vus[$valeur])) {
            $vus[$valeur] = $valeur . ' (absent de cette page)';
        }
    }
    echo '<div style="columns:3 220px;max-width:900px">';
    foreach ($vus as $valeur => $libelle) {
        printf(
            '<label style="display:block;break-inside:avoid;margin:0 0 4px"><input type="checkbox" name="%s[]" value="%s" %s> %s <code style="font-size:11px">%s</code></label>',
            esc_attr($nom),
            esc_attr($valeur),
            checked(in_array((string) $valeur, $coches, true), true, false),
            esc_html($libelle),
            esc_html($valeur)
        );
    }
    echo '</div>';
}

/**
 * Onglet Admin.
 */
function hn_admin_render_settings(): void {
    $r       = hn_admin_reglages();
    $nom     = 'hn_admin';
    $agence  = hn_admin_compte_agence(wp_get_current_user());
    $menus   = isset($GLOBALS['hn_admin_menus_vus']) ? $GLOBALS['hn_admin_menus_vus'] : [];
    $barre   = isset($GLOBALS['hn_admin_barre_vue']) ? $GLOBALS['hn_admin_barre_vue'] : [];
    settings_errors('hn_admin');
    ?>
    <p style="max-width:760px">Réglages de l'admin pour les clients. Les comptes agence (liste ci-dessous) voient toujours tout. Votre compte : <strong><?php echo $agence ? 'compte agence' : 'compte client'; ?></strong>.</p>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields('hn_toolkit_admin'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Ordre du menu</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[ordre]" value="1" <?php checked($r['ordre']); ?>> Médias juste sous Apparence, Rank Math, SCF et LW Plugins en bas du menu</label>
                    <p class="description">Pour tous les comptes. Filtre <code>hn_admin_menus_en_bas</code> pour envoyer d'autres menus en bas.</p>
                    <?php hn_admin_render_doublon('ordre'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Comptes agence</th>
                <td>
                    <p><label>Domaine e-mail <input type="text" class="regular-text" name="<?php echo esc_attr($nom); ?>[domaine]" value="<?php echo esc_attr($r['domaine']); ?>" placeholder="hungrynuggets.com"></label></p>
                    <p style="margin-top:8px"><label for="hn-admin-identifiants">Identifiants en plus (un par ligne)</label><br>
                        <textarea id="hn-admin-identifiants" class="large-text" rows="3" name="<?php echo esc_attr($nom); ?>[identifiants]"><?php echo esc_textarea(implode("\n", $r['identifiants'])); ?></textarea></p>
                    <p class="description">Ces comptes ne sont concernés ni par le masquage des menus ni par celui des boîtes de l'éditeur. Tous les autres comptes, quel que soit leur rôle, sont traités comme des clients.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Menus masqués aux clients</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[masquer]" value="1" <?php checked($r['masquer']); ?>> Masquer aux clients les menus et entrées cochés</label>
                    <?php hn_admin_render_doublon('masquer'); ?>
                    <p class="description">Masquer n'est pas interdire : une adresse d'admin tapée à la main reste accessible selon les droits WordPress du compte. Seule la page HN Toolkit est retirée du sous-menu Réglages (si la case est cochée) : les autres sous-menus restent, ce qui évite les erreurs d'accès des rôles restreints.</p>
                    <h4 style="margin:16px 0 8px">Menu latéral</h4>
                    <?php hn_admin_render_cases($nom . '[menus]', $menus, $r['menus']); ?>
                    <p style="margin-top:8px"><label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[toolkit]" value="1" <?php checked($r['toolkit']); ?>> Réglages &gt; HN Toolkit</label></p>
                    <h4 style="margin:16px 0 8px">Barre d'admin</h4>
                    <?php hn_admin_render_cases($nom . '[barre]', $barre, $r['barre']); ?>
                    <p style="margin-top:8px"><label for="hn-admin-barre-autres">Autres identifiants de la barre (entrées visibles seulement sur le site, un par ligne)</label><br>
                        <textarea id="hn-admin-barre-autres" class="large-text" rows="2" name="<?php echo esc_attr($nom); ?>[barre_autres]"><?php echo esc_textarea(implode("\n", $r['barre_autres'])); ?></textarea></p>
                    <p class="description">L'identifiant est celui de l'élément <code>#wp-admin-bar-<em>identifiant</em></code> (par exemple <code>breakdance_admin_bar_menu</code>, <code>customize</code>).</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Articles</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[actualites]" value="1" <?php checked($r['actualites']); ?>> Renommer « Articles » en « Actualités »</label>
                    <p class="description">Menu, barre d'admin, écrans et messages. Les adresses du site ne changent pas.</p>
                    <?php hn_admin_render_doublon('actualites'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Colonnes des listes</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[colonne_image]" value="1" <?php checked($r['colonne_image']); ?>> Image mise en avant (types de contenu qui en ont une)</label><br>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[colonne_modifie]" value="1" <?php checked($r['colonne_modifie']); ?>> « Modifié le », triable</label>
                    <p class="description">Pour tous les comptes. Si une colonne équivalente existe déjà (snippet, mu-plugin, Admin Columns), le module n'ajoute pas la sienne.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Boîtes de l'éditeur</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[metaboxes]" value="1" <?php checked($r['metaboxes']); ?>> Masquer aux clients les boîtes cochées</label>
                    <div style="margin-top:8px">
                        <?php foreach (hn_admin_boites() as $cle => $boite): ?>
                            <label style="display:block;margin:0 0 4px"><input type="checkbox" name="<?php echo esc_attr($nom); ?>[boites][]" value="<?php echo esc_attr($cle); ?>" <?php checked(in_array($cle, $r['boites'], true)); ?>> <?php echo esc_html($boite['label']); ?></label>
                        <?php endforeach; ?>
                    </div>
                    <p class="description">Éditeur classique et éditeur de blocs, tous types de contenu. L'interface seulement : les taxonomies et les données restent en place.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Page de connexion</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[connexion]" value="1" <?php checked($r['connexion']); ?>> Logo, lien et couleur de la page de connexion</label>
                    <?php hn_admin_render_doublon('connexion'); ?>
                    <p style="margin-top:8px"><label>Logo (URL d'une image) <input type="url" class="large-text" name="<?php echo esc_attr($nom); ?>[logo]" value="<?php echo esc_attr($r['logo']); ?>" placeholder="<?php echo esc_attr(hn_admin_asset('hn-logo.svg')); ?>"></label></p>
                    <p class="description">Vide : logo Hungry Nuggets. Pour le logo du client, copier l'URL du fichier depuis la médiathèque.</p>
                    <p style="margin-top:8px"><label>Lien du logo <input type="url" class="regular-text" name="<?php echo esc_attr($nom); ?>[lien]" value="<?php echo esc_attr($r['lien']); ?>"></label></p>
                    <p style="margin-top:8px"><label>Nom (texte du lien) <input type="text" class="regular-text" name="<?php echo esc_attr($nom); ?>[nom]" value="<?php echo esc_attr($r['nom']); ?>"></label></p>
                    <p style="margin-top:8px"><label>Couleur des boutons <input type="color" name="<?php echo esc_attr($nom); ?>[couleur]" value="<?php echo esc_attr($r['couleur']); ?>"></label></p>
                </td>
            </tr>
            <tr>
                <th scope="row">Pied de page et barre d'admin</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[pied]" value="1" <?php checked($r['pied']); ?>> Crédit dans le pied de page de l'admin, logo Hungry Nuggets à la place du logo WordPress dans la barre d'admin</label>
                    <?php hn_admin_render_doublon('pied'); ?>
                    <p style="margin-top:8px"><label>Texte <input type="text" class="regular-text" name="<?php echo esc_attr($nom); ?>[pied_texte]" value="<?php echo esc_attr($r['pied_texte']); ?>"></label></p>
                    <p style="margin-top:8px"><label>Lien <input type="url" class="regular-text" name="<?php echo esc_attr($nom); ?>[pied_lien]" value="<?php echo esc_attr($r['pied_lien']); ?>"></label></p>
                    <p class="description">Pour tous les comptes.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Éditeur classique</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[classique]" value="1" <?php checked($r['classique']); ?>> Éditeur classique pour tous les contenus, widgets classiques</label>
                    <p class="description">Remplace l'éditeur de blocs de WordPress. Sans effet sur Breakdance, qui a son propre éditeur.</p>
                    <?php hn_admin_render_doublon('classique'); ?>
                </td>
            </tr>
        </table>
        <?php submit_button(); ?>
    </form>
    <?php
}
