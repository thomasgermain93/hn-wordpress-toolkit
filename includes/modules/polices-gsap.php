<?php
/**
 * Module « Polices locales et GSAP ».
 *
 * Sert depuis le site les fichiers que Breakdance va chercher ailleurs, pour
 * qu'une page ne fasse plus aucune requête vers Google Fonts ni unpkg (RGPD :
 * l'adresse IP du visiteur n'est plus envoyée à un tiers avant consentement ;
 * performance : une origine de moins sur le chemin du rendu). Chaque partie
 * s'active séparément dans Réglages > HN Toolkit > Polices et GSAP (option
 * hn_polices_gsap) :
 *
 *  - polices    : la feuille Google Fonts de Breakdance (filtre
 *                 breakdance_google_fonts_url) remplacée par une copie locale
 *                 (ex nook-selfhost.php, police Geist de e4b-site.php) ;
 *  - latin      : seulement les jeux de caractères latin et latin étendu ;
 *  - gsap       : GSAP et ScrollTrigger (animations Breakdance, filtre
 *                 breakdance_reusable_dependencies_urls) servis depuis le site
 *                 (ex hn-gsap-local.php, hn-perf-hints.php, nook-selfhost.php) ;
 *  - precharger : fichiers de police préchargés (link rel=preload) ;
 *  - origines   : origines tierces ouvertes tôt (preconnect, ex
 *                 hn-perf-hints.php pour TermsFeed). Les origines Google Fonts
 *                 et unpkg sont retirées des indications quand la partie
 *                 correspondante est active.
 *
 * Les fichiers sont copiés dans wp-content/uploads/hn-toolkit/ (polices/ et
 * gsap/<version>/) : jamais pendant une requête de visiteur, toujours par une
 * tâche planifiée, le bouton « Préparer maintenant » ou
 * `wp hn-toolkit polices preparer`. Ils restent en place quand le module est
 * coupé ou le Toolkit supprimé : une page encore en cache qui y renvoie ne
 * casse pas.
 *
 * Tant que la copie locale d'une police ou de GSAP n'est pas prête, l'adresse
 * d'origine est gardée (rendu intact, mais requête vers le tiers) et l'onglet
 * l'affiche « en attente ». La copie se fait à la première occasion.
 *
 * GSAP : Breakdance fige les adresses de ses scripts dans son cache CSS
 * (méta _breakdance_dependency_cache). Le module vide ce cache quand la partie
 * GSAP change d'état ou qu'une nouvelle version est copiée. Une version n'est
 * servie en local que si unpkg et jsDelivr donnent exactement le même fichier.
 *
 * Doublons : le module ne touche qu'aux adresses qui pointent encore vers
 * fonts.googleapis.com ou unpkg.com, après les mu-plugins (priorité 20).
 * Un ancien code qui fait déjà le travail garde donc la main sans conflit ;
 * l'onglet le signale pour qu'il soit retiré.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

const HN_PG_CRON = 'hn_polices_gsap_preparer';
const HN_PG_UA   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

// ─── Réglages ──────────────────────────────────────────────────────────────

/**
 * Valeurs par défaut à l'activation du module.
 *
 * Polices et GSAP en local sont le but du module : actifs d'emblée. Le
 * préchargement se choisit fichier par fichier, les origines à la main.
 *
 * @return array<string, mixed>
 */
function hn_pg_defauts(): array {
    return [
        'polices'    => true,
        'latin'      => true,
        'gsap'       => true,
        'precharger' => [],
        'origines'   => [],
    ];
}

/**
 * Nettoie le tableau de réglages.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_pg_nettoyer($v): array {
    $v   = is_array($v) ? $v : [];
    $def = hn_pg_defauts();
    $out = [];
    foreach (['polices', 'latin', 'gsap'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? (bool) $v[$cle] : $def[$cle];
    }

    $out['precharger'] = [];
    foreach ((isset($v['precharger']) && is_array($v['precharger'])) ? $v['precharger'] : [] as $chemin) {
        $chemin = hn_pg_chemin_police((string) $chemin);
        if ($chemin !== '') {
            $out['precharger'][] = $chemin;
        }
    }
    $out['precharger'] = array_slice(array_values(array_unique($out['precharger'])), 0, 6);

    $origines = isset($v['origines']) ? $v['origines'] : [];
    if (is_string($origines)) {
        $origines = preg_split('/[\s,]+/', $origines);
    }
    $out['origines'] = [];
    foreach (is_array($origines) ? $origines : [] as $o) {
        $o = hn_pg_origine((string) $o);
        if ($o !== '') {
            $out['origines'][] = $o;
        }
    }
    $out['origines'] = array_slice(array_values(array_unique($out['origines'])), 0, 10);

    return $out;
}

/**
 * Chemin de police valide (relatif au dossier polices/), ou ''.
 */
function hn_pg_chemin_police(string $chemin): string {
    return preg_match('~^fichiers/[a-z0-9_-]+/[A-Za-z0-9_.-]+\.woff2$~', $chemin) ? $chemin : '';
}

/**
 * Origine https://hote[:port] valide, ou ''.
 */
function hn_pg_origine(string $o): string {
    $o = trim($o);
    if ($o === '') {
        return '';
    }
    if (strpos($o, '//') === false) {
        $o = 'https://' . $o;
    }
    $p = wp_parse_url($o);
    if (! is_array($p) || empty($p['host']) || ! in_array($p['scheme'] ?? '', ['http', 'https'], true)) {
        return '';
    }
    $hote = strtolower((string) $p['host']);
    if (! preg_match('/^[a-z0-9.-]+$/', $hote)) {
        return '';
    }
    return $p['scheme'] . '://' . $hote . (isset($p['port']) ? ':' . (int) $p['port'] : '');
}

/**
 * Réglages courants (mémorisés pour la requête, invalidés à l'enregistrement).
 *
 * @return array<string, mixed>
 */
function hn_pg_reglages(): array {
    if (! isset($GLOBALS['hn_pg_reglages'])) {
        $GLOBALS['hn_pg_reglages'] = hn_pg_nettoyer(get_option('hn_polices_gsap', hn_pg_defauts()));
    }
    return $GLOBALS['hn_pg_reglages'];
}

$hn_pg_vider_cache = function () {
    unset($GLOBALS['hn_pg_reglages']);
};
add_action('add_option_hn_polices_gsap', $hn_pg_vider_cache);
add_action('update_option_hn_polices_gsap', $hn_pg_vider_cache, 1);
add_action('delete_option_hn_polices_gsap', $hn_pg_vider_cache);
unset($hn_pg_vider_cache);

/**
 * La partie est-elle cochée ?
 */
function hn_pg_actif(string $partie): bool {
    $r = hn_pg_reglages();
    return ! empty($r[$partie]);
}

// ─── Fichiers ──────────────────────────────────────────────────────────────

/**
 * Dossier et URL de base des copies locales (wp-content/uploads/hn-toolkit/…).
 *
 * @return array{dir: string, url: string}
 */
function hn_pg_base(string $sous): array {
    $up = wp_upload_dir(null, false);
    return [
        'dir' => trailingslashit($up['basedir']) . 'hn-toolkit/' . $sous,
        'url' => set_url_scheme(trailingslashit($up['baseurl']) . 'hn-toolkit/' . $sous),
    ];
}

/**
 * Écrit un fichier d'un coup (fichier temporaire puis renommage).
 */
function hn_pg_ecrire(string $chemin, string $contenu): bool {
    if (! wp_mkdir_p(dirname($chemin))) {
        return false;
    }
    $tmp = $chemin . '.' . wp_generate_password(6, false) . '.tmp';
    if (@file_put_contents($tmp, $contenu) !== strlen($contenu)) {
        @unlink($tmp);
        return false;
    }
    if (! @rename($tmp, $chemin)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * Télécharge une adresse d'un hôte autorisé.
 *
 * @return string|WP_Error Corps de la réponse.
 */
function hn_pg_telecharger(string $url, array $hotes, int $max) {
    $hote = (string) wp_parse_url($url, PHP_URL_HOST);
    if (strpos($url, 'https://') !== 0 || ! in_array($hote, $hotes, true)) {
        return new WP_Error('hn_pg_hote', 'Adresse refusée : ' . $url);
    }
    $r = wp_safe_remote_get($url, ['timeout' => 20, 'user-agent' => HN_PG_UA, 'redirection' => 2]);
    if (is_wp_error($r)) {
        return new WP_Error('hn_pg_http', $hote . ' : ' . $r->get_error_message());
    }
    $code = (int) wp_remote_retrieve_response_code($r);
    $body = (string) wp_remote_retrieve_body($r);
    if ($code !== 200 || $body === '') {
        return new WP_Error('hn_pg_http', sprintf('%s : réponse %d pour %s', $hote, $code, $url));
    }
    if (strlen($body) > $max) {
        return new WP_Error('hn_pg_taille', 'Fichier trop lourd : ' . $url);
    }
    return $body;
}

// ─── File d'attente et préparation ─────────────────────────────────────────

/**
 * Ajoute des éléments à copier et planifie la copie.
 *
 * Après un échec, la copie n'est replanifiée qu'au bout de 15 minutes : un
 * site sans accès sortant ne relance pas une tâche à chaque visite.
 *
 * @param string $type      familles|gsap
 * @param array  $elements  clé => valeur (paramètre de famille => display, ou version/fichier => URL)
 * @param bool   $planifier planifier la copie (pas pendant la copie elle-même)
 */
function hn_pg_mettre_en_attente(string $type, array $elements, bool $planifier = true): void {
    $attente = get_option('hn_polices_gsap_attente', []);
    $attente = is_array($attente) ? $attente : [];
    $avant   = $attente[$type] ?? [];
    $apres   = array_merge(is_array($avant) ? $avant : [], $elements);
    if ($apres != $avant) {
        $attente[$type] = $apres;
        update_option('hn_polices_gsap_attente', $attente, false);
    }
    if ($planifier && ! get_transient('hn_pg_pause') && ! wp_next_scheduled(HN_PG_CRON)) {
        wp_schedule_single_event(time(), HN_PG_CRON);
    }
}

add_action(HN_PG_CRON, function () {
    hn_pg_tout_preparer();
});

/**
 * Copie tout ce qui est en attente : polices puis GSAP.
 *
 * @return array{faits: string[], erreurs: string[]}
 */
function hn_pg_preparer(): array {
    $res = ['faits' => [], 'erreurs' => []];
    if (get_transient('hn_pg_verrou')) {
        $res['erreurs'][] = 'Une préparation est déjà en cours, réessayez dans une minute.';
        return $res;
    }
    set_transient('hn_pg_verrou', 1, 5 * MINUTE_IN_SECONDS);

    $attente = get_option('hn_polices_gsap_attente', []);
    $attente = is_array($attente) ? $attente : [];
    $gsap_copie = false;

    foreach ((array) ($attente['familles'] ?? []) as $param => $display) {
        $ok = hn_pg_preparer_famille((string) $param, (string) $display);
        if (is_wp_error($ok)) {
            $res['erreurs'][] = $ok->get_error_message();
        } else {
            $res['faits'][] = $ok;
            unset($attente['familles'][$param]);
        }
    }
    foreach ((array) ($attente['gsap'] ?? []) as $cle => $url) {
        $ok = hn_pg_preparer_gsap((string) $url);
        if (is_wp_error($ok)) {
            $res['erreurs'][] = $ok->get_error_message();
        } else {
            $res['faits'][] = $ok;
            $gsap_copie     = true;
            unset($attente['gsap'][$cle]);
        }
    }

    update_option('hn_polices_gsap_attente', $attente, false);
    update_option('hn_polices_gsap_erreurs', ['date' => time(), 'erreurs' => $res['erreurs']], false);
    if ($res['erreurs']) {
        set_transient('hn_pg_pause', 1, 15 * MINUTE_IN_SECONDS);
    } else {
        delete_transient('hn_pg_pause');
    }
    if ($gsap_copie && hn_pg_actif('gsap')) {
        hn_pg_vider_cache_breakdance();
    }
    if ($res['faits']) {
        hn_pg_purger_caches();
    }
    delete_transient('hn_pg_verrou');
    return $res;
}

/**
 * Met en attente tout ce que Breakdance utilise déjà (polices des réglages
 * globaux et des contenus en cache, version de GSAP), puis copie.
 *
 * @return array{faits: string[], erreurs: string[]}
 */
function hn_pg_tout_preparer(): array {
    if (hn_pg_actif('polices')) {
        hn_pg_mettre_familles_en_attente(hn_pg_familles_breakdance());
    }
    if (hn_pg_actif('gsap')) {
        $manquants = [];
        foreach (hn_pg_urls_gsap_brutes() as $url) {
            $v = hn_pg_gsap_version($url);
            if ($v && hn_pg_gsap_local($v[0], $v[1]) === '') {
                $manquants[$v[0] . '/' . $v[1]] = $url;
            }
        }
        if ($manquants) {
            hn_pg_mettre_en_attente('gsap', $manquants, false);
        }
    }
    $attente = get_option('hn_polices_gsap_attente', []);
    if (hn_pg_actif('polices') && empty($attente['familles']) && ! hn_pg_familles_breakdance()) {
        // Caches Breakdance vides (activation, cache vidé) : une visite de l'accueil, hors
        // cache de page, les reconstruit et les filtres du module mettent en attente ce qui manque.
        wp_remote_get(add_query_arg('hn_pg', time(), home_url('/')), ['timeout' => 20, 'sslverify' => apply_filters('https_local_ssl_verify', false)]);
        hn_pg_mettre_familles_en_attente(hn_pg_familles_breakdance());
    }
    return hn_pg_preparer();
}

/**
 * Met en attente les familles Google pas encore copiées (sans planifier).
 *
 * @param string[] $noms Noms de familles (« Geist Mono »).
 */
function hn_pg_mettre_familles_en_attente(array $noms): void {
    if (! hn_pg_actif('polices') || ! $noms) {
        return;
    }
    $familles = [];
    foreach ($noms as $nom) {
        foreach (hn_pg_familles_url(hn_pg_url_google_brute([$nom])) as $param => $display) {
            if (! is_file(hn_pg_base('polices')['dir'] . '/familles/' . hn_pg_nom_fragment($param, $display))) {
                $familles[$param] = $display;
            }
        }
    }
    if ($familles) {
        hn_pg_mettre_en_attente('familles', $familles, false);
    }
}

/**
 * Familles Google utilisées par Breakdance : réglages globaux et contenus
 * dont le cache est déjà construit.
 *
 * @return string[]
 */
function hn_pg_familles_breakdance(): array {
    $noms = [];
    if (function_exists('Breakdance\Data\get_global_option')) {
        $g = \Breakdance\Data\get_global_option('dependency_cache');
        if (is_array($g) && ! empty($g['googleFonts']) && is_array($g['googleFonts'])) {
            $noms = array_merge($noms, $g['googleFonts']);
        }
    }
    if (function_exists('Breakdance\Data\get_meta')) {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 2000", '_breakdance_dependency_cache'));
        foreach ($ids as $id) {
            $d = \Breakdance\Data\get_meta((int) $id, '_breakdance_dependency_cache');
            if (is_array($d) && ! empty($d['googleFonts']) && is_array($d['googleFonts'])) {
                $noms = array_merge($noms, $d['googleFonts']);
            }
        }
    }
    return array_values(array_unique(array_filter(array_map('strval', $noms))));
}

/**
 * Vide les caches de page connus (LiteSpeed, cache nginx HN par fichier drapeau).
 */
function hn_pg_purger_caches(): void {
    do_action('litespeed_purge_all');
    if (function_exists('hn_cache_demander_purge')) {
        hn_cache_demander_purge();
    }
    do_action('hn_toolkit_polices_gsap_copies');
}

/**
 * Vide le cache CSS de Breakdance, qui fige les adresses des scripts (GSAP).
 * Breakdance le reconstruit page par page à la visite suivante.
 */
function hn_pg_vider_cache_breakdance(): void {
    // Ces caches sont la liste des polices utilisées : la relever avant de les vider.
    hn_pg_mettre_familles_en_attente(hn_pg_familles_breakdance());
    if (function_exists('Breakdance\Render\clearAllCssCachesAndDeleteCachedFiles')) {
        \Breakdance\Render\clearAllCssCachesAndDeleteCachedFiles();
    }
    hn_pg_purger_caches();
}

// ─── Polices Google ────────────────────────────────────────────────────────

/**
 * Familles d'une adresse css2 de Google Fonts.
 *
 * Paramètres gardés bruts (Breakdance y met « + », « : », « ; », « @ ») :
 * parse_str garderait une seule famille et changerait les « + ».
 *
 * @return array<string, string> paramètre « family=… » => valeur de display
 */
function hn_pg_familles_url(string $url): array {
    if (strpos($url, 'https://fonts.googleapis.com/css2?') !== 0) {
        return [];
    }
    $requete  = (string) substr($url, strlen('https://fonts.googleapis.com/css2?'));
    $familles = [];
    $display  = 'swap';
    foreach (explode('&', str_replace('&amp;', '&', $requete)) as $part) {
        if (strpos($part, 'family=') === 0 && strlen($part) > 7) {
            $familles[] = $part;
        } elseif (strpos($part, 'display=') === 0) {
            $d = substr($part, 8);
            $display = in_array($d, ['auto', 'block', 'swap', 'fallback', 'optional'], true) ? $d : 'swap';
        }
    }
    $out = [];
    foreach ($familles as $f) {
        if (! preg_match('~^family=[A-Za-z0-9+%:;,.@_-]+$~', $f)) {
            // Famille illisible : ne rien toucher plutôt que servir une feuille sans elle.
            return [];
        }
        $out[$f] = $display;
    }
    return $out;
}

/**
 * Nom lisible d'une famille (« family=Geist+Mono:wght@… » → « Geist Mono »).
 */
function hn_pg_nom_famille(string $param): string {
    $nom = substr($param, 7);
    $pos = strpos($nom, ':');
    if ($pos !== false) {
        $nom = substr($nom, 0, $pos);
    }
    return trim(urldecode(str_replace('+', ' ', $nom)));
}

/**
 * Nom du fragment CSS local d'une famille (famille, axes, display, jeux).
 */
function hn_pg_nom_fragment(string $param, string $display): string {
    $jeux = hn_pg_actif('latin') ? 'latin' : 'tous';
    return sanitize_title(hn_pg_nom_famille($param)) . '-' . substr(md5($param . '|' . $display . '|' . $jeux), 0, 10) . '.css';
}

/**
 * Adresse Google Fonts que Breakdance construirait, sans le filtre du module.
 *
 * @param string[] $familles
 */
function hn_pg_url_google_brute(array $familles): string {
    if (! function_exists('Breakdance\GoogleFontsPlugin\buildGoogleFontUrl')) {
        return '';
    }
    $avait = has_filter('breakdance_google_fonts_url', 'hn_pg_filtre_polices');
    if ($avait !== false) {
        remove_filter('breakdance_google_fonts_url', 'hn_pg_filtre_polices', 20);
    }
    // Le filtre d'un ancien code reste branché : l'adresse peut ne plus pointer vers Google.
    $url = (string) \Breakdance\GoogleFontsPlugin\buildGoogleFontUrl($familles);
    if ($avait !== false) {
        add_filter('breakdance_google_fonts_url', 'hn_pg_filtre_polices', 20);
    }
    return $url;
}

/**
 * Filtre Breakdance : adresse Google remplacée par la feuille locale si toutes
 * les familles sont prêtes. Sinon : adresse d'origine et copie planifiée.
 *
 * @param  mixed $url
 * @return mixed
 */
function hn_pg_filtre_polices($url) {
    if (! is_string($url)) {
        return $url;
    }
    $familles = hn_pg_familles_url($url);
    if (! $familles) {
        return $url;
    }
    $base       = hn_pg_base('polices');
    $fragments  = [];
    $manquantes = [];
    foreach ($familles as $param => $display) {
        $nom = hn_pg_nom_fragment($param, $display);
        if (is_file($base['dir'] . '/familles/' . $nom)) {
            $fragments[] = $nom;
        } else {
            $manquantes[$param] = $display;
        }
    }
    if ($manquantes) {
        hn_pg_mettre_en_attente('familles', $manquantes);
        return $url;
    }
    $local = hn_pg_feuille_locale($fragments);
    return $local !== '' ? $local : $url;
}

/**
 * Feuille locale qui réunit les familles d'une page (une seule requête CSS,
 * comme chez Google). Construite à partir des fragments, sans réseau.
 *
 * @param string[] $fragments
 * @return string URL, ou '' en cas d'échec d'écriture.
 */
function hn_pg_feuille_locale(array $fragments): string {
    $base   = hn_pg_base('polices');
    $nom    = 'site-' . substr(md5(implode('|', $fragments)), 0, 12) . '.css';
    $chemin = $base['dir'] . '/' . $nom;
    if (! is_file($chemin)) {
        $css = "/* HN Toolkit : polices servies depuis le site, aucune requête vers Google Fonts. */\n";
        foreach ($fragments as $f) {
            $morceau = @file_get_contents($base['dir'] . '/familles/' . $f);
            if (! is_string($morceau) || $morceau === '') {
                return '';
            }
            $css .= $morceau . "\n";
        }
        if (! hn_pg_ecrire($chemin, $css)) {
            return '';
        }
    }
    return $base['url'] . '/' . $nom . '?ver=' . (int) @filemtime($chemin);
}

/**
 * Copie locale d'une famille : feuille Google (navigateur récent, donc woff2)
 * gardée telle quelle, seules les adresses des fichiers sont réécrites.
 *
 * @return string|WP_Error Nom de la famille copiée.
 */
function hn_pg_preparer_famille(string $param, string $display) {
    if (! preg_match('~^family=[A-Za-z0-9+%:;,.@_-]+$~', $param)) {
        return new WP_Error('hn_pg_famille', 'Paramètre de police invalide.');
    }
    $nom_famille = hn_pg_nom_famille($param);
    $url         = 'https://fonts.googleapis.com/css2?' . $param . '&display=' . rawurlencode($display);
    $css         = hn_pg_telecharger($url, ['fonts.googleapis.com'], 2 * MB_IN_BYTES);
    if (is_wp_error($css)) {
        return $css;
    }
    // Chaque bloc est précédé du nom de son jeu (« latin », « cyrillic »…), sauf les tranches
    // numérotées des polices japonaises, chinoises et coréennes (fichier « .12.woff2 »).
    if (! preg_match_all('~(?:/\*\s*([^*]{1,40}?)\s*\*/\s*)?(@font-face\s*\{[^}]*\})~i', $css, $blocs, PREG_SET_ORDER)) {
        return new WP_Error('hn_pg_css', $nom_famille . ' : aucune déclaration @font-face dans la réponse de Google.');
    }

    $base    = hn_pg_base('polices');
    $latin   = hn_pg_actif('latin');
    $sortie  = [];
    $infos   = [];
    // Latin seul : un bloc sans nom de jeu n'est gardé que si la police n'a pas de jeu latin nommé.
    $a_latin = (bool) array_filter($blocs, function ($b) { return strtolower(trim((string) $b[1])) === 'latin'; });
    foreach ($blocs as $b) {
        $jeu  = strtolower(trim((string) $b[1]));
        $bloc = $b[2];
        if ($latin && ! in_array($jeu, ['latin', 'latin-ext'], true) && ($jeu !== '' || $a_latin)) {
            continue;
        }
        if (! preg_match_all('~url\((["\']?)(https://fonts\.gstatic\.com/[^)"\'\s]+)\1\)~', $bloc, $urls, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($urls as $u) {
            $chemin = hn_pg_copier_woff2($u[2], $base['dir']);
            if (is_wp_error($chemin)) {
                return new WP_Error($chemin->get_error_code(), $nom_famille . ' : ' . $chemin->get_error_message());
            }
            $bloc    = str_replace($u[0], 'url(' . $chemin . ')', $bloc);
            $infos[] = [
                'chemin' => $chemin,
                'jeu'    => $jeu,
                'style'  => preg_match('~font-style:\s*([a-z]+)~i', $bloc, $m) ? strtolower($m[1]) : 'normal',
                'graisse'=> preg_match('~font-weight:\s*([0-9 ]+)~i', $bloc, $m) ? trim($m[1]) : '400',
            ];
        }
        $sortie[] = ($jeu !== '' ? '/* ' . str_replace('*/', '', $jeu) . " */\n" : '') . $bloc;
    }
    if (! $sortie) {
        return new WP_Error('hn_pg_css', $nom_famille . ' : aucun fichier woff2 latin dans la réponse de Google.');
    }

    $fragment = hn_pg_nom_fragment($param, $display);
    $entete   = '/* ' . $nom_famille . ' (' . str_replace('*/', '', $url) . '), copie du ' . gmdate('Y-m-d') . " */\n";
    if (! hn_pg_ecrire($base['dir'] . '/familles/' . $fragment, $entete . implode("\n", $sortie) . "\n")) {
        return new WP_Error('hn_pg_ecriture', $nom_famille . ' : écriture impossible dans ' . $base['dir']);
    }

    $carte = get_option('hn_polices_gsap_familles', []);
    $carte = is_array($carte) ? $carte : [];
    $carte[$fragment] = [
        'famille'  => $nom_famille,
        'param'    => $param,
        'jeux'     => $latin ? 'latin' : 'tous',
        'date'     => time(),
        'fichiers' => $infos,
    ];
    update_option('hn_polices_gsap_familles', $carte, false);
    return $nom_famille;
}

/**
 * Copie un fichier woff2 de fonts.gstatic.com (une seule fois par fichier).
 *
 * @return string|WP_Error Chemin relatif au dossier polices/ (fichiers/<famille>/<fichier>).
 */
function hn_pg_copier_woff2(string $url, string $dir) {
    $morceaux = explode('/', (string) wp_parse_url($url, PHP_URL_PATH));
    // /s/<famille>/<version>/<fichier>.woff2
    $famille = sanitize_key($morceaux[2] ?? '');
    $fichier = sanitize_file_name(end($morceaux));
    if ($famille === '' || ! preg_match('~^[A-Za-z0-9_.-]+\.woff2$~', $fichier)) {
        return new WP_Error('hn_pg_woff2', 'fichier de police inattendu (' . $url . ').');
    }
    $relatif = 'fichiers/' . $famille . '/' . $fichier;
    if (is_file($dir . '/' . $relatif) && filesize($dir . '/' . $relatif) > 0) {
        return $relatif;
    }
    $corps = hn_pg_telecharger($url, ['fonts.gstatic.com'], 5 * MB_IN_BYTES);
    if (is_wp_error($corps)) {
        return $corps;
    }
    if (strncmp($corps, 'wOF2', 4) !== 0) {
        return new WP_Error('hn_pg_woff2', 'le fichier reçu n\'est pas un woff2 (' . $url . ').');
    }
    if (! hn_pg_ecrire($dir . '/' . $relatif, $corps)) {
        return new WP_Error('hn_pg_ecriture', 'écriture impossible dans ' . $dir);
    }
    return $relatif;
}

// ─── GSAP ──────────────────────────────────────────────────────────────────

/**
 * Version et fichier d'une adresse unpkg de GSAP, ou null.
 *
 * @return array{0: string, 1: string}|null
 */
function hn_pg_gsap_version(string $url) {
    if (preg_match('~^https://unpkg\.com/gsap@(\d{1,3}\.\d{1,3}\.\d{1,3})/dist/([A-Za-z0-9_-]+\.min\.js)$~', $url, $m)) {
        return [$m[1], $m[2]];
    }
    return null;
}

/**
 * URL de la copie locale d'un fichier GSAP, ou '' s'il n'est pas copié.
 */
function hn_pg_gsap_local(string $version, string $fichier): string {
    $base = hn_pg_base('gsap/' . $version);
    return is_file($base['dir'] . '/' . $fichier) && filesize($base['dir'] . '/' . $fichier) > 0 ? $base['url'] . '/' . $fichier : '';
}

/**
 * Adresses de GSAP que Breakdance utiliserait, sans le filtre du module.
 *
 * @return string[]
 */
function hn_pg_urls_gsap_brutes(): array {
    if (! function_exists('Breakdance\AvailableDependencyFiles\getReusableDependenciesUrls')) {
        return [];
    }
    $avait = has_filter('breakdance_reusable_dependencies_urls', 'hn_pg_filtre_gsap');
    if ($avait !== false) {
        remove_filter('breakdance_reusable_dependencies_urls', 'hn_pg_filtre_gsap', 20);
    }
    $urls = \Breakdance\AvailableDependencyFiles\getReusableDependenciesUrls();
    if ($avait !== false) {
        add_filter('breakdance_reusable_dependencies_urls', 'hn_pg_filtre_gsap', 20);
    }
    return array_values(array_filter(is_array($urls) ? $urls : [], 'is_string'));
}

/**
 * Filtre Breakdance : GSAP et ScrollTrigger servis depuis le site, tous ou
 * aucun (jamais un GSAP local avec un ScrollTrigger distant). Une version pas
 * encore copiée reste sur unpkg et la copie est planifiée.
 *
 * @param  mixed $urls
 * @return mixed
 */
function hn_pg_filtre_gsap($urls) {
    if (! is_array($urls)) {
        return $urls;
    }
    $locales   = [];
    $manquants = [];
    foreach ($urls as $cle => $url) {
        $v = is_string($url) ? hn_pg_gsap_version($url) : null;
        if (! $v) {
            continue;
        }
        $local = hn_pg_gsap_local($v[0], $v[1]);
        if ($local === '') {
            $manquants[$v[0] . '/' . $v[1]] = $url;
        } else {
            $locales[$cle] = $local;
        }
    }
    if ($manquants) {
        hn_pg_mettre_en_attente('gsap', $manquants);
        return $urls;
    }
    return array_merge($urls, $locales);
}

/**
 * Copie un fichier GSAP : servi en local seulement si unpkg et jsDelivr
 * renvoient exactement le même fichier.
 *
 * @return string|WP_Error Libellé du fichier copié.
 */
function hn_pg_preparer_gsap(string $url) {
    $v = hn_pg_gsap_version($url);
    if (! $v) {
        return new WP_Error('hn_pg_gsap', 'Adresse GSAP inattendue : ' . $url);
    }
    list($version, $fichier) = $v;
    if (hn_pg_gsap_local($version, $fichier) !== '') {
        return 'GSAP ' . $version . ' ' . $fichier;
    }
    $a = hn_pg_telecharger($url, ['unpkg.com'], 2 * MB_IN_BYTES);
    if (is_wp_error($a)) {
        return $a;
    }
    $b = hn_pg_telecharger('https://cdn.jsdelivr.net/npm/gsap@' . $version . '/dist/' . $fichier, ['cdn.jsdelivr.net'], 2 * MB_IN_BYTES);
    if (is_wp_error($b)) {
        return $b;
    }
    if (! hash_equals(hash('sha256', $a), hash('sha256', $b)) || stripos(substr($a, 0, 600), 'greensock') === false) {
        return new WP_Error('hn_pg_gsap', 'GSAP ' . $version . ' ' . $fichier . ' : unpkg et jsDelivr ne donnent pas le même fichier, copie refusée.');
    }
    $base = hn_pg_base('gsap/' . $version);
    if (! hn_pg_ecrire($base['dir'] . '/' . $fichier, $a)) {
        return new WP_Error('hn_pg_ecriture', 'Écriture impossible dans ' . $base['dir']);
    }
    return 'GSAP ' . $version . ' ' . $fichier;
}

/**
 * Le cache CSS de Breakdance suit-il l'état de la partie GSAP ? Sinon, le vider
 * une fois (activation du module, case cochée ou décochée).
 */
add_action('init', function () {
    $etat = hn_pg_actif('gsap') ? 'actif' : 'inactif';
    if (get_option('hn_polices_gsap_bd', 'inactif') !== $etat) {
        update_option('hn_polices_gsap_bd', $etat, true);
        hn_pg_vider_cache_breakdance();
    }
}, 20);

// Module coupé depuis le tableau de bord : remettre les adresses unpkg dans le cache Breakdance.
add_action('update_option_hn_module_polices_gsap', function ($ancien, $nouveau) {
    if (! $nouveau && get_option('hn_polices_gsap_bd', 'inactif') === 'actif') {
        update_option('hn_polices_gsap_bd', 'inactif', true);
        hn_pg_vider_cache_breakdance();
    }
}, 10, 2);

// ─── Branchements ──────────────────────────────────────────────────────────

if (hn_pg_actif('polices')) {
    add_filter('breakdance_google_fonts_url', 'hn_pg_filtre_polices', 20);
}
if (hn_pg_actif('gsap')) {
    add_filter('breakdance_reusable_dependencies_urls', 'hn_pg_filtre_gsap', 20);
}

// Préchargement : le href est exactement l'adresse résolue depuis la feuille
// locale (sans paramètre), sinon le navigateur télécharge la police deux fois.
add_action('wp_head', function () {
    $r = hn_pg_reglages();
    if (empty($r['polices']) || empty($r['precharger']) || hn_pg_autre_filtre('breakdance_google_fonts_url', 'hn_pg_filtre_polices')) {
        // Un ancien code sert les polices : précharger nos fichiers les ferait télécharger en plus.
        return;
    }
    $base = hn_pg_base('polices');
    foreach ($r['precharger'] as $chemin) {
        if (is_file($base['dir'] . '/' . $chemin)) {
            printf("<link rel=\"preload\" href=\"%s\" as=\"font\" type=\"font/woff2\" crossorigin>\n", esc_url($base['url'] . '/' . $chemin));
        }
    }
}, 1);

add_filter('wp_resource_hints', function ($urls, $type) {
    if (! is_array($urls)) {
        return $urls;
    }
    $retirer = [];
    if (hn_pg_actif('polices')) {
        $retirer[] = 'fonts.googleapis.com';
        $retirer[] = 'fonts.gstatic.com';
    }
    if (hn_pg_actif('gsap')) {
        $retirer[] = 'unpkg.com';
    }
    if ($retirer) {
        $urls = array_values(array_filter($urls, function ($u) use ($retirer) {
            $href = is_array($u) ? ($u['href'] ?? '') : $u;
            return ! in_array((string) wp_parse_url((string) $href, PHP_URL_HOST), $retirer, true);
        }));
    }
    if ($type === 'preconnect') {
        $r = hn_pg_reglages();
        foreach ($r['origines'] as $o) {
            $urls[] = ['href' => $o];
        }
    }
    return $urls;
}, 20, 2);

// ─── Doublons (affichage) ──────────────────────────────────────────────────

/**
 * Une autre fonction que la nôtre est-elle branchée sur ce filtre ?
 */
function hn_pg_autre_filtre(string $hook, string $nous): bool {
    if (! isset($GLOBALS['wp_filter'][$hook])) {
        return false;
    }
    foreach ($GLOBALS['wp_filter'][$hook]->callbacks as $rappels) {
        foreach ($rappels as $rappel) {
            if ($rappel['function'] !== $nous) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Ancien code qui fait déjà le travail d'une partie : fichiers connus du parc
 * (fichier + chaîne, pour les fichiers qui font aussi autre chose) et autres
 * fonctions branchées sur le même filtre.
 *
 * @param  string $partie polices|gsap|origines
 * @return string[] Sources, pour les afficher.
 */
function hn_pg_doublons(string $partie): array {
    $fichiers = [
        'polices'  => [
            'nook-selfhost.php' => 'breakdance_google_fonts_url',
            'e4b-site.php'      => 'breakdance_google_fonts_url',
        ],
        'gsap'     => [
            'hn-gsap-local.php' => 'breakdance_reusable_dependencies_urls',
            'hn-perf-hints.php' => 'breakdance_reusable_dependencies_urls',
            'nook-selfhost.php' => 'breakdance_reusable_dependencies_urls',
            'e4b-site.php'      => 'unpkg.com/gsap',
        ],
        'origines' => [
            'hn-perf-hints.php' => 'wp_resource_hints',
        ],
    ];
    $filtres = [
        'polices' => ['breakdance_google_fonts_url', 'hn_pg_filtre_polices'],
        'gsap'    => ['breakdance_reusable_dependencies_urls', 'hn_pg_filtre_gsap'],
    ];

    $trouves = [];
    if (isset($fichiers[$partie]) && defined('WPMU_PLUGIN_DIR')) {
        foreach ($fichiers[$partie] as $fichier => $aiguille) {
            $chemin = WPMU_PLUGIN_DIR . '/' . $fichier;
            if (is_file($chemin) && strpos((string) file_get_contents($chemin), $aiguille) !== false) {
                $trouves[] = 'wp-content/mu-plugins/' . $fichier;
            }
        }
    }
    if (isset($filtres[$partie]) && isset($GLOBALS['wp_filter'][$filtres[$partie][0]])) {
        foreach ($GLOBALS['wp_filter'][$filtres[$partie][0]]->callbacks as $rappels) {
            foreach ($rappels as $rappel) {
                if ($rappel['function'] === $filtres[$partie][1]) {
                    continue;
                }
                $trouves[] = hn_pg_source_rappel($rappel['function']);
            }
        }
    }
    return array_values(array_unique($trouves));
}

/**
 * Fichier qui déclare une fonction branchée sur un filtre (chemin relatif).
 *
 * @param mixed $rappel
 */
function hn_pg_source_rappel($rappel): string {
    try {
        if (is_string($rappel) && strpos($rappel, '::') !== false) {
            $rappel = explode('::', $rappel, 2);
        }
        if (is_array($rappel)) {
            $ref = new ReflectionMethod($rappel[0], (string) $rappel[1]);
        } elseif (is_string($rappel) || $rappel instanceof Closure) {
            $ref = new ReflectionFunction($rappel);
        } else {
            return 'code inconnu';
        }
        $fichier = (string) $ref->getFileName();
    } catch (ReflectionException $e) {
        return 'code inconnu';
    }
    if ($fichier === '') {
        return 'code inconnu';
    }
    if (strpos($fichier, 'fluent-snippet') !== false || strpos($fichier, "eval()'d") !== false) {
        return 'un snippet (FluentSnippets ou Code Snippets)';
    }
    return ltrim(str_replace(wp_normalize_path(ABSPATH), '', wp_normalize_path($fichier)), '/');
}

// ─── WP-CLI ────────────────────────────────────────────────────────────────

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('hn-toolkit polices preparer', function () {
        $res = hn_pg_tout_preparer();
        foreach ($res['faits'] as $f) {
            WP_CLI::log('Copié : ' . $f);
        }
        foreach ($res['erreurs'] as $e) {
            WP_CLI::warning($e);
        }
        if ($res['erreurs']) {
            WP_CLI::halt(1);
        }
        WP_CLI::success($res['faits'] ? 'Copies locales prêtes.' : 'Rien à copier : tout est déjà en local.');
    });
}

// ─── Onglet de réglages ────────────────────────────────────────────────────

add_action('admin_init', function () {
    register_setting('hn_toolkit_polices_gsap', 'hn_polices_gsap', ['sanitize_callback' => 'hn_pg_nettoyer_formulaire']);
});

/**
 * Nettoyage du formulaire : une case décochée n'est pas envoyée.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_pg_nettoyer_formulaire($v): array {
    $v = is_array($v) ? $v : [];
    foreach (['polices', 'latin', 'gsap'] as $cle) {
        $v[$cle] = ! empty($v[$cle]);
    }
    if (! isset($v['precharger'])) {
        $v['precharger'] = [];
    }
    return hn_pg_nettoyer($v);
}

// Après l'enregistrement : préparer ce qui manque en tâche de fond.
add_action('update_option_hn_polices_gsap', function () {
    if (! wp_next_scheduled(HN_PG_CRON)) {
        wp_schedule_single_event(time(), HN_PG_CRON);
    }
}, 20);

add_action('admin_post_hn_polices_gsap_preparer', function () {
    if (! current_user_can('manage_options')) {
        wp_die(esc_html('Accès refusé.'), 403);
    }
    check_admin_referer('hn_polices_gsap_preparer', '_hn_nonce');
    $res = hn_pg_tout_preparer();
    if ($res['erreurs']) {
        add_settings_error('hn_toolkit_config', 'hn_pg', 'Copie incomplète : ' . implode(' ', $res['erreurs']), 'error');
    } else {
        add_settings_error('hn_toolkit_config', 'hn_pg', $res['faits'] ? 'Copié en local : ' . implode(', ', $res['faits']) . '.' : 'Rien à copier : tout est déjà en local.', 'success');
    }
    set_transient('settings_errors', get_settings_errors('hn_toolkit_config'), 30);
    wp_safe_redirect(hn_toolkit_page_url('polices_gsap'));
    exit;
});

add_action('admin_post_hn_polices_gsap_vider', function () {
    if (! current_user_can('manage_options')) {
        wp_die(esc_html('Accès refusé.'), 403);
    }
    check_admin_referer('hn_polices_gsap_vider', '_hn_nonce');
    $dir = hn_pg_base('polices')['dir'];
    if (is_dir($dir)) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (WP_Filesystem(false, false, true)) {
            global $wp_filesystem;
            $wp_filesystem->rmdir($dir, true);
        }
    }
    delete_option('hn_polices_gsap_familles');
    $r = hn_pg_reglages();
    $r['precharger'] = [];
    update_option('hn_polices_gsap', $r);
    hn_pg_purger_caches();
    add_settings_error('hn_toolkit_config', 'hn_pg', 'Copies locales des polices supprimées. Elles seront refaites à la prochaine visite ou avec « Préparer maintenant ».', 'success');
    set_transient('settings_errors', get_settings_errors('hn_toolkit_config'), 30);
    wp_safe_redirect(hn_toolkit_page_url('polices_gsap'));
    exit;
});

add_filter('hn_toolkit_tabs', function (array $tabs): array {
    $tabs['polices_gsap'] = ['label' => 'Polices et GSAP', 'render' => 'hn_pg_render_settings'];
    return $tabs;
});

/**
 * Avertissement « ancien code présent » sous une option.
 */
function hn_pg_render_doublons(string $partie): void {
    $sources = hn_pg_doublons($partie);
    if (! $sources) {
        return;
    }
    printf(
        '<p class="description" style="color:#b32d2e"><strong>Ancien code présent : %s.</strong> Il passe avant le module, qui ne touche qu\'aux adresses encore tournées vers un tiers : pas de conflit. Pour passer sur le module, retirez cet ancien code (ou seulement la partie concernée si le fichier fait autre chose), puis cliquez sur « Préparer maintenant ».</p>',
        esc_html(implode(', ', $sources))
    );
}

/**
 * Taille lisible d'un ensemble de fichiers de police.
 *
 * @param array<int, array<string, string>> $fichiers
 */
function hn_pg_taille(array $fichiers): string {
    $dir = hn_pg_base('polices')['dir'];
    $o   = 0;
    foreach ($fichiers as $f) {
        $o += is_file($dir . '/' . $f['chemin']) ? (int) filesize($dir . '/' . $f['chemin']) : 0;
    }
    return size_format($o, 0);
}

/**
 * Onglet Polices et GSAP.
 */
function hn_pg_render_settings(): void {
    $r        = hn_pg_reglages();
    $nom      = 'hn_polices_gsap';
    $carte    = get_option('hn_polices_gsap_familles', []);
    $carte    = is_array($carte) ? $carte : [];
    // Seulement les copies du réglage courant (latin seul ou tous les jeux) encore présentes.
    $dossier  = hn_pg_base('polices')['dir'] . '/familles/';
    $carte    = array_filter($carte, function ($f, $fragment) use ($r, $dossier) {
        return is_file($dossier . $fragment) && (($f['jeux'] ?? 'latin') === ($r['latin'] ? 'latin' : 'tous'));
    }, ARRAY_FILTER_USE_BOTH);
    $attente  = get_option('hn_polices_gsap_attente', []);
    $attente  = is_array($attente) ? $attente : [];
    $erreurs  = get_option('hn_polices_gsap_erreurs', []);
    $breakdance = function_exists('Breakdance\GoogleFontsPlugin\buildGoogleFontUrl');

    $gsap_urls = hn_pg_urls_gsap_brutes();
    $gsap_vers = [];
    $gsap_ok   = true;
    foreach ($gsap_urls as $u) {
        $v = hn_pg_gsap_version($u);
        if ($v) {
            $gsap_vers[$v[0]] = true;
            $gsap_ok = $gsap_ok && hn_pg_gsap_local($v[0], $v[1]) !== '';
        }
    }
    ?>
    <p style="max-width:760px">Sert depuis le site les polices Google et GSAP que Breakdance va chercher chez Google Fonts et unpkg : plus aucune requête vers ces tiers (l'adresse IP du visiteur ne leur est plus envoyée), une origine de moins pour le rendu. Les fichiers sont copiés dans <code>wp-content/uploads/hn-toolkit/</code> en tâche de fond, jamais pendant la visite d'un internaute.</p>
    <?php if (! $breakdance): ?>
        <div class="notice notice-warning inline"><p>Breakdance n'est pas actif sur ce site : ce module n'a aucun effet.</p></div>
    <?php endif; ?>

    <?php if (! empty($attente['familles']) || ! empty($attente['gsap'])): ?>
        <div class="notice notice-warning inline"><p><strong>En attente de copie :</strong>
            <?php
            $liste = [];
            foreach (array_keys((array) ($attente['familles'] ?? [])) as $p) {
                $liste[] = hn_pg_nom_famille((string) $p);
            }
            foreach (array_keys((array) ($attente['gsap'] ?? [])) as $g) {
                $liste[] = 'GSAP ' . $g;
            }
            echo esc_html(implode(', ', $liste));
            ?>. Ces fichiers viennent encore du tiers jusqu'à la copie.</p></div>
    <?php endif; ?>
    <?php if (! empty($erreurs['erreurs'])): ?>
        <div class="notice notice-error inline"><p><strong>Dernière copie en erreur</strong> (<?php echo esc_html(wp_date('d/m/Y H:i', (int) $erreurs['date'])); ?>) : <?php echo esc_html(implode(' ', (array) $erreurs['erreurs'])); ?></p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields('hn_toolkit_polices_gsap'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Polices Google</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[polices]" value="1" <?php checked($r['polices']); ?>> Servir depuis le site les polices Google choisies dans Breakdance</label>
                    <p class="description">La feuille de Google est gardée telle quelle (graisses, axes, <code>font-display</code>, découpage par jeu de caractères) : seule l'adresse des fichiers change, le rendu est identique. Une police utilisée pour la première fois reste chez Google le temps de sa copie (quelques secondes à la visite suivante). Les polices Google Fonts sont sous licence libre (OFL, Apache) : les héberger sur le site est permis. Polices personnalisées de Breakdance : déjà servies par le site, non concernées.</p>
                    <p style="margin-top:8px"><label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[latin]" value="1" <?php checked($r['latin']); ?>> Seulement les jeux latin et latin étendu (recommandé)</label></p>
                    <p class="description">Couvre le français, le néerlandais, l'allemand, l'anglais et les autres langues d'Europe de l'Ouest et centrale. Décocher pour un site en grec, cyrillique ou vietnamien.</p>
                    <?php hn_pg_render_doublons('polices'); ?>
                    <?php if ($carte): ?>
                        <table class="widefat striped" style="max-width:760px;margin-top:12px">
                            <thead><tr><th>Famille copiée</th><th>Graisses</th><th>Fichiers</th><th>Copie</th></tr></thead>
                            <tbody>
                            <?php foreach ($carte as $f):
                                $graisses = array_values(array_unique(array_map(function ($x) { return str_replace(' ', ' à ', $x['graisse']); }, (array) $f['fichiers'])));
                                sort($graisses);
                                $variable = (bool) array_filter($graisses, function ($g) { return strpos($g, ' à ') !== false; });
                                ?>
                                <tr>
                                    <td><?php echo esc_html($f['famille']); ?></td>
                                    <td>
                                        <?php echo esc_html($variable ? implode(', ', $graisses) . ' (variable)' : implode(', ', $graisses)); ?>
                                        <?php if (! $variable && count($graisses) === 1): ?>
                                            <br><span class="description">Une seule graisse : au-delà, le navigateur fabrique un faux gras (comme avec Google).</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo (int) count((array) $f['fichiers']); ?> (<?php echo esc_html(hn_pg_taille((array) $f['fichiers'])); ?>)</td>
                                    <td><?php echo esc_html(wp_date('d/m/Y', (int) $f['date'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="description">Aucune police copiée pour l'instant.</p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Préchargement</th>
                <td>
                    <?php
                    $choix = [];
                    foreach ($carte as $f) {
                        foreach ((array) $f['fichiers'] as $x) {
                            if ($x['jeu'] === 'latin' || $x['jeu'] === '') {
                                $choix[$x['chemin']] = sprintf('%s %s %s', $f['famille'], str_replace(' ', ' à ', $x['graisse']), $x['style'] === 'italic' ? 'italique' : '');
                            }
                        }
                    }
                    ?>
                    <?php if ($choix): ?>
                        <fieldset style="max-height:220px;overflow:auto;max-width:760px">
                            <legend class="screen-reader-text">Fichiers à précharger</legend>
                            <?php foreach ($choix as $chemin => $libelle): ?>
                                <label style="display:block"><input type="checkbox" name="<?php echo esc_attr($nom); ?>[precharger][]" value="<?php echo esc_attr($chemin); ?>" <?php checked(in_array($chemin, $r['precharger'], true)); ?>> <?php echo esc_html(trim($libelle)); ?> (latin)</label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php else: ?>
                        <p class="description">Les fichiers à précharger apparaîtront ici une fois les polices copiées.</p>
                    <?php endif; ?>
                    <p class="description">À réserver à une ou deux polices visibles dès l'ouverture (titre principal, texte courant) : chaque préchargement est téléchargé sur toutes les pages, même s'il n'y sert pas. Six au maximum.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">GSAP</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[gsap]" value="1" <?php checked($r['gsap']); ?>> Servir GSAP et ScrollTrigger (animations Breakdance) depuis le site</label>
                    <p class="description">Même version que celle demandée par Breakdance, copiée seulement si unpkg et jsDelivr donnent exactement le même fichier. Tant qu'une version n'est pas copiée, elle reste chargée depuis unpkg : une animation ne se retrouve jamais sans son script. Le cache CSS de Breakdance est vidé quand cette case change, il se reconstruit à la visite.</p>
                    <?php if ($gsap_vers): ?>
                        <p class="description">Version demandée par Breakdance : <strong><?php echo esc_html(implode(', ', array_keys($gsap_vers))); ?></strong>, <?php echo $gsap_ok ? 'copiée sur le site.' : 'pas encore copiée.'; ?></p>
                    <?php elseif ($breakdance): ?>
                        <p class="description">Breakdance ne charge pas GSAP depuis unpkg (déjà remplacé par un ancien code, ou version de Breakdance différente).</p>
                    <?php endif; ?>
                    <?php hn_pg_render_doublons('gsap'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hn-pg-origines">Origines à ouvrir tôt</label></th>
                <td>
                    <textarea id="hn-pg-origines" name="<?php echo esc_attr($nom); ?>[origines]" rows="3" cols="50" class="code" placeholder="https://www.termsfeed.com"><?php echo esc_textarea(implode("\n", $r['origines'])); ?></textarea>
                    <p class="description">Une origine par ligne (préconnexion). Seulement les tiers chargés sur toutes les pages et tôt dans le rendu, par exemple le bandeau cookies. Dix au maximum. Les indications vers Google Fonts et unpkg sont retirées quand la partie correspondante est active.</p>
                    <?php hn_pg_render_doublons('origines'); ?>
                </td>
            </tr>
        </table>
        <?php submit_button(); ?>
    </form>

    <h2>Copies locales</h2>
    <p style="max-width:760px">« Préparer maintenant » copie tout de suite les polices des réglages globaux et des contenus Breakdance, et la version de GSAP de Breakdance. Même chose en ligne de commande : <code>wp hn-toolkit polices preparer</code>.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px">
        <input type="hidden" name="action" value="hn_polices_gsap_preparer">
        <?php wp_nonce_field('hn_polices_gsap_preparer', '_hn_nonce'); ?>
        <?php submit_button('Préparer maintenant', 'secondary', 'submit', false); ?>
    </form>
    <?php if ($carte): ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block" onsubmit="return confirm('Supprimer les copies locales des polices ? Elles seront refaites automatiquement.');">
            <input type="hidden" name="action" value="hn_polices_gsap_vider">
            <?php wp_nonce_field('hn_polices_gsap_vider', '_hn_nonce'); ?>
            <?php submit_button('Supprimer les copies des polices', 'delete', 'submit', false); ?>
        </form>
    <?php endif; ?>
    <?php
}
