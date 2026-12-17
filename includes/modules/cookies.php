<?php
/**
 * Module « Cookies et Consent Mode v2 ».
 *
 * Reprend dans le Toolkit la bannière cookies HN posée à la main sur le parc
 * (snippets « HN Consent Default », « HN Cookie Banner », « HN Cookie Policy
 * Shortcode », gates Google Maps et Mailchimp, custom code Breakdance). Chaque
 * partie s'active séparément dans Réglages > HN Toolkit > Cookies (option
 * hn_cookies) :
 *
 *  - defaut    : Google Consent Mode v2 « tout refusé » en wp_head priorité 0,
 *                avant tout tag, puis rejeu immédiat du choix mémorisé (cookie
 *                cookie_consent_level de TermsFeed, lu en JS : compatible avec
 *                les caches de page) ;
 *  - banniere  : bannière TermsFeed 4.2.0 (langue, nom du site, lien de la
 *                politique, couleurs, police), listener cc_userConsentSaved
 *                (accord ET refus vers Consent Mode, Clarity, pixel Meta),
 *                effacement des cookies Google Analytics au refus, lien
 *                « Gérer les cookies » (#open_preferences_center ou classe
 *                .hn-cookie-reopen, openPreferencesCenter) ;
 *  - iframes   : Google Maps, YouTube et Mailchimp bloqués avant accord. Le
 *                HTML est réécrit côté serveur (src déplacé dans data-hn-src,
 *                script #mcjs en type text/plain), un script posé dans le head
 *                neutralise avant insertion les iframes créées en JS (src,
 *                setAttribute, insertion de nœud, innerHTML), un
 *                MutationObserver rattrape le reste, un encart
 *                « Gérer mes cookies » remplace le contenu bloqué, qui se
 *                charge dès l'accord (sans recharger la page) ;
 *  - politique : shortcode [hn_cookie_policy] (texte standard ou contenu
 *                propre au site) ; le shortcode [hn_gerer_cookies] (lien de
 *                réouverture) est toujours fourni.
 *
 * Doublons : la détection est statique (le module sort en priorité 0, avant
 * tout snippet, rien ne serait visible à l'exécution). Sources lues :
 * snippets FluentSnippets publiés, snippets Code Snippets actifs, custom code
 * Breakdance (en-tête et pied de page), mu-plugins, extensions de bannière
 * (CookieYes, Complianz…). Une partie déjà faite par un ancien code reste
 * inactive et l'onglet l'indique : jamais de double default Consent Mode. Le
 * résultat est mémorisé avec une signature des sources (fichiers, dates,
 * tailles, options) : retirer l'ancien code est vu à la requête suivante.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

const HN_CK_TERMSFEED = 'https://www.termsfeed.com/public/cookie-consent/4.2.0/cookie-consent.js';
const HN_CK_DETECTION = 4; // version de la logique de détection (invalide la mémoire)

// ─── Réglages ──────────────────────────────────────────────────────────────

/**
 * Valeurs par défaut à l'activation du module.
 *
 * @return array<string, mixed>
 */
function hn_ck_defauts(): array {
    return [
        'defaut'            => true,
        'banniere'          => true,
        'langue'            => 'auto',
        'nom'               => '',
        'politique_url'     => '',
        'couleur'           => '#131313',
        'couleur2'          => '',
        'couleur_texte'     => '#ffffff',
        'police'            => '',
        'css'               => '',
        'iframes'           => true,
        'maps'              => true,
        'youtube'           => true,
        'mailchimp'         => true,
        'politique'         => true,
        'politique_contenu' => '',
        'politique_cookies' => '',
    ];
}

/**
 * Langues de TermsFeed 4.2.0 proposées dans l'onglet (code => libellé).
 *
 * @return array<string, string>
 */
function hn_ck_langues(): array {
    return [
        'auto' => 'Automatique (langue de la page)',
        'fr'   => 'Français',
        'nl'   => 'Néerlandais',
        'en'   => 'Anglais',
        'de'   => 'Allemand',
        'es'   => 'Espagnol',
        'it'   => 'Italien',
        'pt'   => 'Portugais',
    ];
}

/**
 * Toutes les langues connues de TermsFeed 4.2.0 (mode automatique).
 *
 * @return string[]
 */
function hn_ck_langues_termsfeed(): array {
    return ['ar', 'bg', 'cs', 'cy', 'da', 'de', 'el', 'en', 'en_gb', 'es', 'et', 'fi', 'fr', 'he', 'hr', 'hu', 'it', 'ja', 'lt', 'lv', 'mk', 'nl', 'no', 'oc', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sr', 'sv', 'tr', 'uk'];
}

/**
 * Nettoie le tableau de réglages.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_ck_nettoyer($v): array {
    $v   = is_array($v) ? $v : [];
    $def = hn_ck_defauts();
    $out = [];
    foreach (['defaut', 'banniere', 'iframes', 'maps', 'youtube', 'mailchimp', 'politique'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? (bool) $v[$cle] : $def[$cle];
    }

    $langue        = isset($v['langue']) ? (string) $v['langue'] : $def['langue'];
    $out['langue'] = isset(hn_ck_langues()[$langue]) ? $langue : 'auto';

    $out['nom']           = isset($v['nom']) ? sanitize_text_field((string) $v['nom']) : '';
    $out['politique_url'] = isset($v['politique_url']) ? esc_url_raw(trim((string) $v['politique_url'])) : '';

    foreach (['couleur', 'couleur2', 'couleur_texte'] as $cle) {
        $c         = isset($v[$cle]) ? sanitize_hex_color(trim((string) $v[$cle])) : null;
        $out[$cle] = $c ? $c : ($cle === 'couleur2' ? '' : $def[$cle]);
    }

    $police        = isset($v['police']) ? trim((string) $v['police']) : '';
    $out['police'] = preg_match('/^[A-Za-z0-9 ,\'"_-]{0,120}$/', $police) ? $police : '';

    // CSS libre, imprimé dans un <style> : aucune balise, aucun « < ».
    $out['css'] = isset($v['css']) ? trim(str_replace('<', '', wp_strip_all_tags((string) $v['css']))) : '';

    $out['politique_contenu'] = isset($v['politique_contenu']) ? trim(wp_kses_post((string) $v['politique_contenu'])) : '';
    $out['politique_cookies'] = isset($v['politique_cookies']) ? trim(sanitize_textarea_field((string) $v['politique_cookies'])) : '';

    return $out;
}

/**
 * Réglages courants (mémorisés pour la requête, invalidés à l'enregistrement).
 *
 * @return array<string, mixed>
 */
function hn_ck_reglages(): array {
    if (! isset($GLOBALS['hn_ck_reglages'])) {
        $GLOBALS['hn_ck_reglages'] = hn_ck_nettoyer(get_option('hn_cookies', hn_ck_defauts()));
    }
    return $GLOBALS['hn_ck_reglages'];
}

$hn_ck_vider_cache = function () {
    unset($GLOBALS['hn_ck_reglages']);
};
add_action('add_option_hn_cookies', $hn_ck_vider_cache);
add_action('update_option_hn_cookies', $hn_ck_vider_cache, 1);
add_action('delete_option_hn_cookies', $hn_ck_vider_cache);
unset($hn_ck_vider_cache);

/**
 * La partie est-elle cochée, sans ancien code ni extension qui fait le même travail ?
 *
 * @param string $partie defaut|banniere|iframes
 */
function hn_ck_actif(string $partie): bool {
    $r = hn_ck_reglages();
    if (empty($r[$partie])) {
        return false;
    }
    $d = hn_ck_detection();
    return empty($d['extensions']) && empty($d[$partie]);
}

// ─── Détection des doublons ────────────────────────────────────────────────

/**
 * Extensions de bannière cookies connues (fichier principal => nom).
 *
 * @return array<string, string>
 */
function hn_ck_extensions_bannieres(): array {
    return [
        'cookie-law-info/cookie-law-info.php'                      => 'CookieYes',
        'complianz-gdpr/complianz-gpdr.php'                        => 'Complianz',
        'complianz-gdpr-premium/complianz-gpdr-premium.php'        => 'Complianz Premium',
        'cookiebot/cookiebot.php'                                  => 'Cookiebot',
        'cookie-notice/cookie-notice.php'                          => 'Cookie Notice',
        'real-cookie-banner/index.php'                             => 'Real Cookie Banner',
        'gdpr-cookie-compliance/moove-gdpr.php'                    => 'GDPR Cookie Compliance',
        'iubenda-cookie-law-solution/iubenda_cookie_solution.php' => 'iubenda',
        'uk-cookie-consent/uk-cookie-consent.php'                  => 'Termly',
        'cookieadmin/cookieadmin.php'                              => 'CookieAdmin',
        'borlabs-cookie/borlabs-cookie.php'                        => 'Borlabs Cookie',
    ];
}

/**
 * Extensions actives (site et réseau).
 *
 * @return string[]
 */
function hn_ck_extensions_actives(): array {
    $actives = (array) get_option('active_plugins', []);
    if (is_multisite()) {
        $actives = array_merge($actives, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }
    return array_values(array_unique(array_map('strval', $actives)));
}

/**
 * Fichiers des snippets FluentSnippets (seulement si l'extension est active).
 *
 * @return string[]
 */
function hn_ck_fichiers_fluent(): array {
    if (! in_array('easy-code-manager/easy-code-manager.php', hn_ck_extensions_actives(), true)) {
        return [];
    }
    $fichiers = glob(WP_CONTENT_DIR . '/fluent-snippet-storage/*.php');
    $fichiers = is_array($fichiers) ? $fichiers : [];
    return array_values(array_filter($fichiers, function ($f) {
        return basename($f) !== 'index.php';
    }));
}

/**
 * Fichiers PHP du dossier mu-plugins (premier niveau, comme WordPress).
 *
 * @return string[]
 */
function hn_ck_fichiers_mu(): array {
    if (! defined('WPMU_PLUGIN_DIR') || ! is_dir(WPMU_PLUGIN_DIR)) {
        return [];
    }
    $fichiers = glob(WPMU_PLUGIN_DIR . '/*.php');
    return is_array($fichiers) ? $fichiers : [];
}

/**
 * Table de Code Snippets, si l'extension est active et la table présente.
 */
function hn_ck_table_code_snippets(): string {
    if (! in_array('code-snippets/code-snippets.php', hn_ck_extensions_actives(), true)) {
        return '';
    }
    global $wpdb;
    $table = $wpdb->prefix . 'snippets';
    $existe = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    return $existe === $table ? $table : '';
}

/**
 * Custom code Breakdance (en-tête, pied de page).
 *
 * @return array<string, string> libellé => code
 */
function hn_ck_code_breakdance(): array {
    if (! function_exists('Breakdance\Data\get_global_option')) {
        return [];
    }
    return [
        'custom code Breakdance (en-tête)'      => (string) \Breakdance\Data\get_global_option('breakdance_settings_tracking_code_header'),
        'custom code Breakdance (pied de page)' => (string) \Breakdance\Data\get_global_option('breakdance_settings_tracking_code_footer'),
    ];
}

/**
 * Signature des sources : change dès qu'un fichier, une option ou un snippet change.
 */
function hn_ck_signature(): string {
    $parts = [HN_CK_DETECTION, hn_ck_extensions_actives()];
    foreach (array_merge(hn_ck_fichiers_fluent(), hn_ck_fichiers_mu()) as $f) {
        $parts[] = $f . ':' . (int) @filemtime($f) . ':' . (int) @filesize($f);
    }
    foreach (hn_ck_code_breakdance() as $code) {
        $parts[] = md5($code);
    }
    $table = hn_ck_table_code_snippets();
    if ($table !== '') {
        global $wpdb;
        $parts[] = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(CRC32(code)) AS s FROM `{$table}` WHERE active = 1", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL
    }
    return md5((string) wp_json_encode($parts));
}

/**
 * Codes à examiner : libellé => code.
 *
 * @return array<string, string>
 */
function hn_ck_sources(): array {
    $sources = [];

    foreach (hn_ck_fichiers_fluent() as $f) {
        $code   = (string) @file_get_contents($f);
        $entete = substr($code, 0, 2048);
        if (strpos($entete, '@status: published') === false) {
            continue;
        }
        $nom = preg_match('/@name:\s*(.+)/', $entete, $m) ? trim($m[1]) : basename($f);
        $sources['snippet FluentSnippets « ' . $nom . ' »'] = $code;
    }

    $table = hn_ck_table_code_snippets();
    if ($table !== '') {
        global $wpdb;
        $lignes = $wpdb->get_results("SELECT name, code FROM `{$table}` WHERE active = 1", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL
        foreach (is_array($lignes) ? $lignes : [] as $l) {
            $sources['snippet Code Snippets « ' . $l['name'] . ' »'] = (string) $l['code'];
        }
    }

    foreach (hn_ck_code_breakdance() as $libelle => $code) {
        if ($code !== '') {
            $sources[$libelle] = $code;
        }
    }

    foreach (hn_ck_fichiers_mu() as $f) {
        $sources['wp-content/mu-plugins/' . basename($f)] = (string) @file_get_contents($f);
    }

    return $sources;
}

/**
 * Motifs qui trahissent un ancien code, par partie.
 *
 * @return array<string, string>
 */
function hn_ck_motifs(): array {
    return [
        'defaut'   => '/[\'"]consent[\'"]\s*,\s*[\'"]default[\'"]/i',
        'banniere' => '~termsfeed\.com/public/cookie-consent|cookieconsent\.run\s*\(~i',
        'iframes'  => '~data-hn-(?:map-)?src|hn-map-gate|data-cookie-consent=\\\\?["\'][a-z-]+\\\\?["\']\s+id=\\\\?["\']mcjs~i',
        // Bannière tierce chargée par un snippet (CookieYes encore posé ainsi sur quelques sites) : met tout en pause.
        'tiers'    => '~cdn-cookieyes\.com/|consent\.cookiebot\.com/|cdn\.iubenda\.com/cs/|app\.termly\.io/(?:embed|resource-blocker)|cdn\.cookie-script\.com/~i',
    ];
}

/**
 * Ancien code ou extension qui fait déjà le travail.
 *
 * @param  bool $forcer Recalculer même si la signature n'a pas changé.
 * @return array{defaut: string[], banniere: string[], iframes: string[], extensions: string[]}
 */
function hn_ck_detection(bool $forcer = false): array {
    static $memo = null;
    if ($memo !== null && ! $forcer) {
        return $memo;
    }

    $sig     = hn_ck_signature();
    $stockee = get_option('hn_cookies_detection');
    if (! $forcer && is_array($stockee) && isset($stockee['sig'], $stockee['res']) && $stockee['sig'] === $sig && is_array($stockee['res'])) {
        $memo = $stockee['res'];
        return $memo;
    }

    $res = ['defaut' => [], 'banniere' => [], 'iframes' => [], 'extensions' => []];
    foreach (hn_ck_sources() as $libelle => $code) {
        foreach (hn_ck_motifs() as $partie => $motif) {
            if (preg_match($motif, $code)) {
                if ($partie === 'tiers') {
                    $res['extensions'][] = 'bannière tierce chargée par ' . $libelle;
                } else {
                    $res[$partie][] = $libelle;
                }
            }
        }
    }
    $actives = hn_ck_extensions_actives();
    foreach (hn_ck_extensions_bannieres() as $fichier => $nom) {
        if (in_array($fichier, $actives, true)) {
            $res['extensions'][] = 'extension ' . $nom;
        }
    }

    update_option('hn_cookies_detection', ['sig' => $sig, 'res' => $res, 'date' => time()], true);
    $memo = $res;
    return $memo;
}

// ─── Contexte, langue, liens ───────────────────────────────────────────────

/**
 * Page publique servie à un visiteur (pas l'admin, l'éditeur Breakdance, un flux, l'API).
 */
function hn_ck_contexte_public(): bool {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return false;
    }
    if (isset($_GET['breakdance']) || isset($_GET['breakdance_iframe'])) { // phpcs:ignore WordPress.Security.NonceVerification
        return false;
    }
    if (function_exists('is_feed') && (is_feed() || is_embed() || is_robots() || is_trackback())) {
        return false;
    }
    return true;
}

/**
 * Code langue TermsFeed de la page.
 */
function hn_ck_langue(): string {
    $r = hn_ck_reglages();
    if ($r['langue'] !== 'auto') {
        return $r['langue'];
    }
    $locale = strtolower((string) (function_exists('trp_get_locale') ? trp_get_locale() : determine_locale()));
    if (strpos($locale, 'en_gb') === 0) {
        return 'en_gb';
    }
    $code = substr($locale, 0, 2);
    if ($code === 'nb' || $code === 'nn') {
        $code = 'no';
    }
    return in_array($code, hn_ck_langues_termsfeed(), true) ? $code : 'fr';
}

/**
 * Adresse de la politique de confidentialité : réglage, page WordPress, page
 * « politique-de-confidentialite », sinon ''.
 */
function hn_ck_url_politique(): string {
    $r = hn_ck_reglages();
    if ($r['politique_url'] !== '') {
        return $r['politique_url'];
    }
    $url = get_privacy_policy_url();
    if ($url) {
        return $url;
    }
    $page = get_page_by_path('politique-de-confidentialite');
    return ($page && $page->post_status === 'publish') ? (string) get_permalink($page) : '';
}

/**
 * Textes visibles des visiteurs, dans la langue de la page (filtre hn_cookies_textes).
 *
 * @return array<string, string>
 */
function hn_ck_textes(): array {
    $textes = [
        'fr' => [
            'bloque'        => 'Ce contenu (%1$s) s’affiche si vous acceptez les cookies « %2$s ».',
            'bouton'        => 'Gérer mes cookies',
            'functionality' => 'Fonctionnalité',
            'tracking'      => 'Suivi et performance',
            'targeting'     => 'Ciblage et publicité',
            'gerer'         => 'Gérer les cookies',
        ],
        'nl' => [
            'bloque'        => 'Deze inhoud (%1$s) wordt getoond als u de cookies „%2$s” aanvaardt.',
            'bouton'        => 'Mijn cookies beheren',
            'functionality' => 'Functionaliteit',
            'tracking'      => 'Tracking en prestaties',
            'targeting'     => 'Targeting en advertenties',
            'gerer'         => 'Cookies beheren',
        ],
        'en' => [
            'bloque'        => 'This content (%1$s) is shown if you accept “%2$s” cookies.',
            'bouton'        => 'Manage my cookies',
            'functionality' => 'Functionality',
            'tracking'      => 'Tracking and performance',
            'targeting'     => 'Targeting and advertising',
            'gerer'         => 'Manage cookies',
        ],
        'de' => [
            'bloque'        => 'Dieser Inhalt (%1$s) wird angezeigt, wenn Sie die Cookies „%2$s“ akzeptieren.',
            'bouton'        => 'Cookies verwalten',
            'functionality' => 'Funktionalität',
            'tracking'      => 'Tracking und Leistung',
            'targeting'     => 'Targeting und Werbung',
            'gerer'         => 'Cookies verwalten',
        ],
    ];
    $langue = substr(hn_ck_langue(), 0, 2);
    $t      = isset($textes[$langue]) ? $textes[$langue] : $textes['fr'];
    return (array) apply_filters('hn_cookies_textes', $t, $langue);
}

/**
 * Contenus tiers bloqués avant accord (filtre hn_cookies_services).
 *
 * Motif : expression régulière sans délimiteur, sans « # » ni « / » final,
 * valable en PHP et en JS, testée sur l'adresse de l'iframe.
 *
 * @return array<string, array{nom: string, categorie: string, motif: string}>
 */
function hn_ck_services(): array {
    $r        = hn_ck_reglages();
    $services = [];
    if ($r['maps']) {
        $services['maps'] = [
            'nom'       => 'Google Maps',
            'categorie' => 'functionality',
            'motif'     => '^(?:https?:)?//(?:(?:www|maps)\.)?google\.[a-z.]{2,6}/maps|^(?:https?:)?//maps\.google(?:apis)?\.[a-z.]{2,6}/',
        ];
    }
    if ($r['youtube']) {
        $services['youtube'] = [
            'nom'       => 'YouTube',
            'categorie' => 'functionality',
            'motif'     => '^(?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/',
        ];
    }
    if ($r['mailchimp']) {
        $services['mailchimp'] = [
            'nom'       => 'Mailchimp',
            'categorie' => 'targeting',
            'motif'     => '^(?:https?:)?//(?:[a-z0-9-]+\.)*(?:list-manage\.com|mailchi\.mp|mailchimp\.com)/',
        ];
    }
    $services = (array) apply_filters('hn_cookies_services', $services);
    return array_filter($services, function ($s) {
        return is_array($s) && isset($s['nom'], $s['categorie'], $s['motif']) && strpos((string) $s['motif'], '#') === false;
    });
}

// ─── Sortie : head ─────────────────────────────────────────────────────────

/**
 * Attributs qui tiennent le script à l'écart des optimiseurs (LiteSpeed,
 * WP Rocket, Cloudflare Rocket Loader).
 */
function hn_ck_attr_script(): string {
    return ' data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket';
}

add_action('wp_head', 'hn_ck_head', 0);

/**
 * Consent Mode v2 par défaut + rejeu du choix mémorisé, puis garde des iframes.
 */
function hn_ck_head(): void {
    if (! hn_ck_contexte_public()) {
        return;
    }
    $defaut  = hn_ck_actif('defaut');
    $iframes = hn_ck_actif('iframes') && hn_ck_services();
    if (! $defaut && ! $iframes) {
        return;
    }
    echo "<!--noptimize-->\n";
    if ($defaut) {
        ?>
<script id="hn-consent-default"<?php echo hn_ck_attr_script(); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
window.dataLayer = window.dataLayer || [];
function gtag(){ dataLayer.push(arguments); }
gtag('consent', 'default', {
  ad_storage: 'denied',
  analytics_storage: 'denied',
  functionality_storage: 'denied',
  personalization_storage: 'denied',
  security_storage: 'granted',
  ad_user_data: 'denied',
  ad_personalization: 'denied'
});
(function () {
  if (!/(?:^|;\s*)cookie_consent_user_accepted=true/.test(document.cookie)) return;
  var m = document.cookie.match(/(?:^|;\s*)cookie_consent_level=([^;]+)/), l = {};
  try { l = m ? (JSON.parse(decodeURIComponent(m[1])) || {}) : {}; } catch (e) { l = {}; }
  var a = l.tracking === true ? 'granted' : 'denied', p = l.targeting === true ? 'granted' : 'denied', f = l.functionality === true ? 'granted' : 'denied';
  gtag('consent', 'update', {
    analytics_storage: a, ad_storage: p, ad_user_data: p, ad_personalization: p,
    functionality_storage: f, personalization_storage: f
  });
  window.hnConsentRejoue = true;
})();
</script>
        <?php
    }
    if ($iframes) {
        hn_ck_head_iframes();
    }
    echo "<!--/noptimize-->\n";
}

/**
 * Garde des iframes : MutationObserver posé avant que le corps de la page soit lu.
 */
function hn_ck_head_iframes(): void {
    $r      = hn_ck_reglages();
    $textes = hn_ck_textes();
    $conf   = ['s' => [], 't' => ['bloque' => $textes['bloque'], 'bouton' => $textes['bouton']]];
    foreach (hn_ck_services() as $id => $s) {
        $conf['s'][$id] = [
            'n' => $s['nom'],
            'c' => $s['categorie'],
            'm' => $s['motif'],
            'l' => isset($textes[$s['categorie']]) ? $textes[$s['categorie']] : $s['categorie'],
        ];
    }
    $fond  = $r['couleur2'] ? sprintf('linear-gradient(90deg,%s 0%%,%s 100%%)', $r['couleur'], $r['couleur2']) : $r['couleur'];
    ?>
<style id="hn-cookies-gate-css">
iframe[data-hn-src]{display:none!important}
.hn-ck-gate{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;box-sizing:border-box;width:100%;height:100%;min-height:260px;padding:24px;text-align:center;background:#f4f4f6;color:#131313;font:inherit;border-radius:inherit}
.hn-ck-gate p{margin:0;max-width:420px}
.hn-ck-gate .hn-ck-gate-btn{display:inline-block;padding:12px 22px;border-radius:9999px;background:<?php echo esc_html($fond); ?>;color:<?php echo esc_html($r['couleur_texte']); ?>;text-decoration:none;cursor:pointer}
</style>
<script id="hn-cookies-gate"<?php echo hn_ck_attr_script(); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
(function (w, d) {
  var C = <?php echo wp_json_encode($conf); ?>, S = [], L = niveaux();
  for (var id in C.s) { if (C.s.hasOwnProperty(id)) { S.push({ id: id, re: new RegExp(C.s[id].m, 'i'), s: C.s[id] }); } }
  function niveaux() {
    var m = d.cookie.match(/(?:^|;\s*)cookie_consent_level=([^;]+)/);
    if (!m) { return {}; }
    try { return JSON.parse(decodeURIComponent(m[1])) || {}; } catch (e) { return {}; }
  }
  function service(src) {
    for (var i = 0; i < S.length; i++) { if (S[i].re.test(src)) { return S[i]; } }
    return null;
  }
  function permis(x) { return L[x.s.c] === true; }

  // Iframes créées en JS : le navigateur lance la requête dès l'insertion, avant que le
  // MutationObserver ne passe. On neutralise donc l'adresse avant : propriété src,
  // setAttribute, insertion d'un nœud, chaînes HTML (innerHTML, insertAdjacentHTML).
  var EP = w.Element.prototype, NP = w.Node.prototype, IP = w.HTMLIFrameElement ? w.HTMLIFrameElement.prototype : null;
  var sa = EP.setAttribute, ga = EP.getAttribute, ra = EP.removeAttribute;
  function bloque(src) {
    var x = src ? service(String(src)) : null;
    return (x && !permis(x)) ? x : null;
  }
  function deplacer(f, src, x) {
    sa.call(f, 'data-hn-src', String(src));
    sa.call(f, 'data-hn-service', x.id);
    ra.call(f, 'src');
  }
  function neutreNoeud(n) {
    if (!n || (n.nodeType !== 1 && n.nodeType !== 11)) { return; }
    var fs = n.tagName === 'IFRAME' ? [n] : (n.querySelectorAll ? n.querySelectorAll('iframe[src]') : []);
    for (var i = 0; i < fs.length; i++) {
      var src = ga.call(fs[i], 'src'), x = bloque(src);
      if (x) { deplacer(fs[i], src, x); }
    }
  }
  function html(s) {
    if (typeof s !== 'string' || !/<iframe/i.test(s)) { return s; }
    return s.replace(/<iframe\b[^>]*>/gi, function (t) {
      if (/data-hn-src/i.test(t)) { return t; }
      return t.replace(/(\s)src\s*=\s*(["'])(.*?)\2/i, function (m, a, q, u) {
        var x = bloque(u.replace(/&amp;/g, '&'));
        return x ? a + 'data-hn-src=' + q + u + q + ' data-hn-service="' + x.id + '"' : m;
      });
    });
  }
  if (S.length) {
    var ds = IP ? Object.getOwnPropertyDescriptor(IP, 'src') : null;
    if (ds && ds.set && ds.configurable) {
      Object.defineProperty(IP, 'src', { configurable: true, enumerable: ds.enumerable, get: ds.get, set: function (v) {
        var x = bloque(v);
        if (x) { deplacer(this, v, x); } else { ds.set.call(this, v); }
      } });
    }
    EP.setAttribute = function (n, v) {
      if (this.tagName === 'IFRAME' && String(n).toLowerCase() === 'src') {
        var x = bloque(v);
        if (x) { deplacer(this, v, x); return; }
      }
      return sa.apply(this, arguments);
    };
    ['appendChild', 'insertBefore', 'replaceChild'].forEach(function (k) {
      var o = NP[k];
      if (o) { NP[k] = function (n) { neutreNoeud(n); return o.apply(this, arguments); }; }
    });
    ['append', 'prepend', 'before', 'after', 'replaceWith', 'replaceChildren', 'insertAdjacentElement'].forEach(function (k) {
      var o = EP[k];
      if (o) { EP[k] = function () { for (var i = 0; i < arguments.length; i++) { neutreNoeud(arguments[i]); } return o.apply(this, arguments); }; }
    });
    ['innerHTML', 'outerHTML'].forEach(function (k) {
      var o = Object.getOwnPropertyDescriptor(EP, k);
      if (o && o.set && o.configurable) {
        Object.defineProperty(EP, k, { configurable: true, enumerable: o.enumerable, get: o.get, set: function (v) { o.set.call(this, html(v)); } });
      }
    });
    var iah = EP.insertAdjacentHTML;
    if (iah) { EP.insertAdjacentHTML = function (p, s) { return iah.call(this, p, html(s)); }; }
  }

  function encart(f, x) {
    var g = f.previousElementSibling;
    if (g && g.className === 'hn-ck-gate') { return; }
    if (!f.parentNode) { return; }
    g = d.createElement('div');
    g.className = 'hn-ck-gate';
    var p = d.createElement('p');
    p.textContent = C.t.bloque.replace('%1$s', x.s.n).replace('%2$s', x.s.l);
    var a = d.createElement('a');
    a.href = '#';
    a.className = 'hn-cookie-reopen hn-ck-gate-btn';
    a.setAttribute('role', 'button');
    a.textContent = C.t.bouton;
    g.appendChild(p);
    g.appendChild(a);
    f.parentNode.insertBefore(g, f);
  }
  function retirerEncart(f) {
    var g = f.previousElementSibling;
    if (g && g.className === 'hn-ck-gate') { g.parentNode.removeChild(g); }
  }
  function traiter(f, avecEncart) {
    var src = f.getAttribute('src'), x;
    if (src) {
      x = service(src);
      if (x && !permis(x)) {
        deplacer(f, src, x);
      } else {
        return;
      }
    }
    src = f.getAttribute('data-hn-src');
    if (!src) { return; }
    x = service(src);
    if (!x) { return; }
    if (permis(x)) {
      f.setAttribute('src', src);
      f.removeAttribute('data-hn-src');
      f.removeAttribute('hidden');
      f.setAttribute('data-hn-charge', x.id);
      retirerEncart(f);
    } else if (avecEncart) {
      encart(f, x);
    }
  }
  function tout() {
    var fs = d.getElementsByTagName('iframe');
    for (var i = 0; i < fs.length; i++) {
      var f = fs[i], ch = f.getAttribute('data-hn-charge');
      if (ch && C.s[ch] && L[C.s[ch].c] !== true) {
        // Accord retiré : on décharge le contenu.
        sa.call(f, 'data-hn-src', ga.call(f, 'src') || '');
        ra.call(f, 'src');
        ra.call(f, 'data-hn-charge');
      }
      traiter(f, true);
    }
  }
  new MutationObserver(function (ms) {
    for (var i = 0; i < ms.length; i++) {
      var m = ms[i];
      if (m.type === 'attributes') {
        if (m.target.tagName === 'IFRAME') { traiter(m.target, d.readyState !== 'loading'); }
        continue;
      }
      for (var j = 0; j < m.addedNodes.length; j++) {
        var n = m.addedNodes[j];
        if (n.nodeType !== 1) { continue; }
        if (n.tagName === 'IFRAME') { traiter(n, d.readyState !== 'loading'); }
        else if (n.getElementsByTagName) {
          var fs = n.getElementsByTagName('iframe');
          for (var k = 0; k < fs.length; k++) { traiter(fs[k], d.readyState !== 'loading'); }
        }
      }
    }
  }).observe(d.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['src'] });
  if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', tout); } else { tout(); }
  d.addEventListener('cc_userConsentSaved', function (e) {
    L = (e && e.details && typeof e.details === 'object') ? e.details : niveaux();
    tout();
  });
})(window, document);
</script>
    <?php
}

// ─── Sortie : réécriture des contenus tiers ────────────────────────────────

add_action('template_redirect', function () {
    if (! hn_ck_contexte_public() || ! hn_ck_actif('iframes') || ! hn_ck_services()) {
        return;
    }
    ob_start('hn_ck_reecrire');
}, 1);

/**
 * Neutralise dans le HTML les iframes des services bloqués et le script #mcjs.
 * Le résultat ne dépend pas du visiteur : compatible avec les caches de page.
 * En cas d'erreur PCRE, la page est rendue telle quelle.
 *
 * @param  mixed $html
 * @return mixed
 */
function hn_ck_reecrire($html) {
    if (! is_string($html) || $html === '') {
        return $html;
    }
    $services = hn_ck_services();

    if (stripos($html, '<iframe') !== false) {
        $out = preg_replace_callback('#<iframe\b[^>]*>#i', function ($m) use ($services) {
            $tag = $m[0];
            if (stripos($tag, 'data-hn-src') !== false) {
                return $tag;
            }
            if (! preg_match('#(?<![\w-])src\s*=\s*(["\'])(.*?)\1#is', $tag, $s, PREG_OFFSET_CAPTURE)) {
                return $tag;
            }
            $src = html_entity_decode($s[2][0], ENT_QUOTES);
            foreach ($services as $id => $service) {
                if (preg_match('#' . $service['motif'] . '#i', $src)) {
                    // Même guillemet que l'attribut d'origine : une iframe écrite dans une chaîne JS reste valide.
                    $attr = sprintf('data-hn-src=%1$s%2$s%1$s data-hn-service=%1$s%3$s%1$s hidden', $s[1][0], $s[2][0], esc_attr($id));
                    return substr_replace($tag, $attr, $s[0][1], strlen($s[0][0]));
                }
            }
            return $tag;
        }, $html);
        if (is_string($out)) {
            $html = $out;
        }
    }

    if (isset($services['mailchimp']) && stripos($html, 'mcjs') !== false) {
        $out = preg_replace_callback('#<script\b[^>]*\bid\s*=\s*(["\'])mcjs\1[^>]*>#i', function ($m) {
            $tag = $m[0];
            if (stripos($tag, 'data-cookie-consent') !== false) {
                return $tag;
            }
            $tag = preg_replace('#\s+type\s*=\s*(["\'])[^"\']*\1#i', '', $tag);
            return preg_replace('#^<script\b#i', '<script type="text/plain" data-cookie-consent="targeting"', (string) $tag);
        }, $html);
        if (is_string($out)) {
            $html = $out;
        }
    }

    return $html;
}

// ─── Sortie : bannière ─────────────────────────────────────────────────────

add_action('wp_footer', 'hn_ck_banniere', 20);

/**
 * Bannière TermsFeed, listener de consentement, lien de réouverture, style.
 */
function hn_ck_banniere(): void {
    if (! hn_ck_contexte_public() || ! hn_ck_actif('banniere')) {
        return;
    }
    $r      = hn_ck_reglages();
    $config = [
        'notice_banner_type'                  => 'simple',
        'consent_type'                        => 'express',
        'palette'                             => 'light',
        'language'                            => hn_ck_langue(),
        'page_load_consent_levels'            => ['strictly-necessary'],
        'notice_banner_reject_button_hide'    => false,
        'preferences_center_close_button_hide' => false,
        'page_refresh_confirmation_buttons'   => false,
        'website_name'                        => $r['nom'] !== '' ? $r['nom'] : wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
        'website_privacy_policy_url'          => hn_ck_url_politique(),
        'callbacks_force'                     => true,
    ];
    $config = (array) apply_filters('hn_cookies_termsfeed', $config);

    $police = $r['police'] !== '' ? $r['police'] . ', system-ui, sans-serif' : 'inherit';
    $fond   = $r['couleur2'] ? sprintf('linear-gradient(90deg, %s 0%%, %s 100%%)', $r['couleur'], $r['couleur2']) : $r['couleur'];
    $trait  = $r['couleur2'] ? $r['couleur2'] : $r['couleur'];
    ?>
<!--noptimize-->
<script type="text/javascript" src="<?php echo esc_url(HN_CK_TERMSFEED); ?>" charset="UTF-8"<?php echo hn_ck_attr_script(); // phpcs:ignore WordPress.Security.EscapeOutput ?>></script>
<script type="text/javascript" charset="UTF-8" id="hn-cookie-banner"<?php echo hn_ck_attr_script(); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
(function () {
  window.dataLayer = window.dataLayer || [];
  if (typeof window.gtag !== 'function') { window.gtag = function () { window.dataLayer.push(arguments); }; }

  function hnLevels() {
    var m = document.cookie.match(/(?:^|;\s*)cookie_consent_level=([^;]+)/);
    if (!m) return {};
    try { return JSON.parse(decodeURIComponent(m[1])) || {}; } catch (err) { return {}; }
  }
  // Retrait d'accord : efface les cookies Google Analytics déjà posés.
  function hnClearGa() {
    var host = location.hostname, parts = host.split('.'), doms = ['', host, '.' + host];
    if (parts.length > 2) doms.push('.' + parts.slice(-2).join('.'));
    document.cookie.split(';').forEach(function (c) {
      var n = c.split('=')[0].replace(/^\s+/, '');
      if (!/^(_ga|_gid|_gat)/.test(n)) return;
      doms.forEach(function (dm) {
        document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (dm ? '; domain=' + dm : '');
      });
    });
  }
  // Consentement complet (accordé ET refusé) vers Consent Mode, Clarity et le pixel Meta.
  function hnApplyConsent(l) {
    l = l || {};
    var analytics = l.tracking === true ? 'granted' : 'denied';
    var ads = l.targeting === true ? 'granted' : 'denied';
    var func = l.functionality === true ? 'granted' : 'denied';
    window.gtag('consent', 'update', {
      analytics_storage: analytics, ad_storage: ads, ad_user_data: ads, ad_personalization: ads,
      functionality_storage: func, personalization_storage: func
    });
    if (typeof window.clarity === 'function') {
      window.clarity('consentv2', { ad_Storage: ads, analytics_Storage: analytics });
    }
    if (typeof window.fbq === 'function') {
      window.fbq('consent', ads === 'granted' ? 'grant' : 'revoke');
    }
    if (analytics === 'denied') hnClearGa();
  }
  // Visiteur qui a déjà choisi : choix rejoué à chaque page (déjà fait dans le head si le default vient du module).
  if (!window.hnConsentRejoue && /(?:^|;\s*)cookie_consent_user_accepted=true/.test(document.cookie)) {
    hnApplyConsent(hnLevels());
  }
  document.addEventListener('cc_userConsentSaved', function (e) {
    if (e && e.reason === 'choice') hnApplyConsent(e.details || hnLevels());
  });

  // Lien « Gérer les cookies » : id #open_preferences_center ou classe .hn-cookie-reopen.
  document.addEventListener('click', function (e) {
    var t = e.target && e.target.closest ? e.target.closest('#open_preferences_center, .hn-cookie-reopen') : null;
    if (!t) return;
    e.preventDefault();
    if (window.cookieconsent && typeof window.cookieconsent.openPreferencesCenter === 'function') {
      window.cookieconsent.openPreferencesCenter();
    }
  });

  var hnConfig = <?php echo wp_json_encode($config); ?>;
  // Un différeur de JS peut charger TermsFeed après ce script, ou après DOMContentLoaded.
  function hnRun() {
    var n = 0;
    (function essai() {
      if (window.cookieconsent && typeof window.cookieconsent.run === 'function') { window.cookieconsent.run(hnConfig); }
      else if (n++ < 100) { setTimeout(essai, 50); }
    })();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hnRun);
  else hnRun();
})();
</script>
<!--/noptimize-->
<style id="hn-cookie-banner-css">
  .cc-nb-main-container {
    background:#FFFFFF !important; border:none !important; border-radius:20px !important;
    box-shadow:0 10px 40px rgba(0,0,0,.15) !important; font-family:<?php echo $police; // phpcs:ignore WordPress.Security.EscapeOutput -- lettres, chiffres, espaces, virgules, guillemets et tirets seulement (hn_ck_nettoyer) ?> !important;
  }
  .cc-nb-title { color:#131313 !important; font-weight:600 !important; }
  .cc-nb-text, .cc-nb-text-purposes, .cc-nb-text-purposes-item { color:#646464 !important; }
  .cc-nb-text a, .cc-nb-text-urls-privacy a { color:<?php echo esc_html($trait); ?> !important; text-decoration:underline !important; }
  .cc-nb-okagree {
    background:<?php echo esc_html($fond); ?> !important;
    border:none !important; color:<?php echo esc_html($r['couleur_texte']); ?> !important; border-radius:9999px !important;
    font-weight:500 !important; padding:14px 24px !important;
  }
  .cc-nb-okagree:hover { filter:brightness(1.05); }
  .cc-nb-reject, .cc-nb-changep {
    background:#FFFFFF !important; border:1px solid <?php echo esc_html($trait); ?> !important; color:<?php echo esc_html($trait); ?> !important;
    border-radius:9999px !important; font-weight:500 !important; padding:14px 24px !important;
  }
  .cc-nb-reject:hover, .cc-nb-changep:hover { background:#F1F1F9 !important; }
  #termsfeed-com---preferences-center, .cc-pc-container {
    font-family:<?php echo $police; // phpcs:ignore WordPress.Security.EscapeOutput -- lettres, chiffres, espaces, virgules, guillemets et tirets seulement (hn_ck_nettoyer) ?> !important; border-radius:20px !important;
  }
  .cc-pc-head-title-headline { color:#131313 !important; }
  .cc-cp-foot-save {
    background:<?php echo esc_html($fond); ?> !important;
    border:none !important; color:<?php echo esc_html($r['couleur_texte']); ?> !important; border-radius:9999px !important;
  }
<?php echo $r['css'] !== '' ? $r['css'] . "\n" : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- nettoyé à l'enregistrement, sans « < » ?>
</style>
    <?php
}

// ─── Shortcodes ────────────────────────────────────────────────────────────

/**
 * Ancien shortcode [hn_cookie_policy] déjà enregistré (snippet propre au site) ?
 * Renseigné à wp_loaded, avant que le module enregistre le sien.
 */
function hn_ck_politique_doublon(): bool {
    return ! empty($GLOBALS['hn_ck_politique_doublon']);
}

// wp_loaded : après tous les snippets, quel que soit le moment où ils enregistrent leur shortcode.
add_action('wp_loaded', function () {
    if (shortcode_exists('hn_cookie_policy')) {
        $GLOBALS['hn_ck_politique_doublon'] = true;
    } elseif (! empty(hn_ck_reglages()['politique'])) {
        add_shortcode('hn_cookie_policy', 'hn_ck_shortcode_politique');
    }
    if (! shortcode_exists('hn_gerer_cookies')) {
        add_shortcode('hn_gerer_cookies', 'hn_ck_shortcode_gerer');
    }
});

/**
 * [hn_gerer_cookies texte="Gérer les cookies"] : lien qui rouvre le centre de préférences.
 *
 * @param mixed $atts
 */
function hn_ck_shortcode_gerer($atts): string {
    $atts = shortcode_atts(['texte' => hn_ck_textes()['gerer']], is_array($atts) ? $atts : [], 'hn_gerer_cookies');
    return sprintf('<a href="#" class="hn-cookie-reopen" role="button">%s</a>', esc_html($atts['texte']));
}

/**
 * Lignes du tableau des cookies : ceux de la bannière, puis ceux du réglage
 * (« nom | fournisseur | finalité | durée | catégorie »).
 *
 * @return array<int, string[]>
 */
function hn_ck_lignes_cookies(): array {
    $site   = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $lignes = [
        ['cookie_consent_user_accepted, cookie_consent_level, cookie_consent_user_consent_token', $site . ' (bannière TermsFeed)', 'Mémoriser votre choix en matière de cookies', '1 an', 'Strictement nécessaire'],
    ];
    foreach (preg_split('/\r\n|\r|\n/', (string) hn_ck_reglages()['politique_cookies']) as $l) {
        $cols = array_map('trim', explode('|', $l));
        if ($cols[0] === '') {
            continue;
        }
        $lignes[] = array_slice(array_pad($cols, 5, ''), 0, 5);
    }
    return $lignes;
}

/**
 * [hn_cookie_policy] : contenu propre au site s'il est renseigné, sinon texte standard.
 */
function hn_ck_shortcode_politique(): string {
    $r = hn_ck_reglages();
    if ($r['politique_contenu'] !== '') {
        return '<div class="hn-document cookie-statement">' . wp_kses_post($r['politique_contenu']) . '</div>';
    }

    $nom     = $r['nom'] !== '' ? $r['nom'] : wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $url     = home_url('/');
    $privacy = hn_ck_url_politique();
    $gerer   = '<a href="#" class="hn-cookie-reopen" role="button">gérer mes préférences cookies</a>';

    ob_start();
    ?>
<div class="hn-document cookie-statement">
<h2>1. Qu’est-ce qu’un cookie ?</h2>
<p>Un cookie est un petit fichier texte déposé par un site internet dans le navigateur de votre ordinateur, tablette ou smartphone. Il permet de mémoriser des informations sur votre visite, par exemple vos préférences. D’autres technologies (stockage local, pixels, scripts) fonctionnent de la même façon : nous les appelons toutes « cookies » dans cette page.</p>
<h2>2. Les cookies utilisés sur <?php echo esc_html($nom); ?></h2>
<p>Le site <a href="<?php echo esc_url($url); ?>"><?php echo esc_html(untrailingslashit(preg_replace('#^https?://#', '', $url))); ?></a> classe les cookies en quatre catégories :</p>
<ul>
<li><strong>Strictement nécessaires</strong> : indispensables au fonctionnement du site et à la mémorisation de votre choix. Ils ne demandent pas votre accord.</li>
<li><strong>Fonctionnalité</strong> : contenus intégrés de tiers, comme une carte Google Maps ou une vidéo YouTube. Ces contenus ne se chargent qu’avec votre accord.</li>
<li><strong>Suivi et performance</strong> : mesure d’audience anonyme, pour comprendre comment le site est utilisé et l’améliorer.</li>
<li><strong>Ciblage et publicité</strong> : mesure de l’efficacité de nos campagnes et publicités personnalisées.</li>
</ul>
<p>Seuls les cookies strictement nécessaires sont déposés tant que vous n’avez pas fait de choix.</p>
<table class="hn-cookie-table">
<thead><tr><th>Cookie</th><th>Fournisseur</th><th>Finalité</th><th>Durée</th><th>Catégorie</th></tr></thead>
<tbody>
<?php foreach (hn_ck_lignes_cookies() as $l): ?>
<tr><td><?php echo esc_html($l[0]); ?></td><td><?php echo esc_html($l[1]); ?></td><td><?php echo esc_html($l[2]); ?></td><td><?php echo esc_html($l[3]); ?></td><td><?php echo esc_html($l[4]); ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
<h2>3. Votre consentement</h2>
<p>Lors de votre première visite, une bannière vous permet d’accepter tous les cookies, de les refuser ou de choisir catégorie par catégorie. Votre choix est conservé un an, puis la question vous est posée à nouveau. Vous pouvez le modifier ou retirer votre accord à tout moment : <?php echo $gerer; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML fixe ?>.</p>
<h2>4. Paramétrer votre navigateur</h2>
<p>Vous pouvez aussi supprimer les cookies déjà déposés ou les bloquer depuis les réglages de votre navigateur. Certaines parties du site risquent alors de ne plus fonctionner correctement.</p>
<h2>5. Vos données personnelles</h2>
<p>Pour en savoir plus sur le traitement de vos données personnelles et sur vos droits (accès, rectification, effacement, opposition, réclamation auprès de l’Autorité de protection des données)<?php echo $privacy !== '' ? ', consultez notre <a href="' . esc_url($privacy) . '">politique de confidentialité</a>' : ', contactez-nous'; ?>.</p>
</div>
    <?php
    return (string) ob_get_clean();
}

// ─── WP-CLI ────────────────────────────────────────────────────────────────

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('hn-toolkit cookies etat', function () {
        $d = hn_ck_detection(true);
        $r = hn_ck_reglages();
        foreach (['defaut' => 'Consent Mode par défaut', 'banniere' => 'Bannière', 'iframes' => 'Contenus tiers bloqués'] as $partie => $libelle) {
            $etat = hn_ck_actif($partie) ? 'actif' : (empty($r[$partie]) ? 'décoché' : 'en pause');
            $src  = array_merge($d['extensions'], $d[$partie]);
            WP_CLI::log(sprintf('%s : %s%s', $libelle, $etat, $src ? ', déjà fait par ' . implode(', ', $src) : ''));
        }
        WP_CLI::log(sprintf('%s : %s', 'Politique cookies', hn_ck_politique_doublon() ? 'en pause, [hn_cookie_policy] déjà fourni par un ancien code' : (empty($r['politique']) ? 'décoché' : 'actif')));
    });
}

// ─── Onglet de réglages ────────────────────────────────────────────────────

add_action('admin_init', function () {
    register_setting('hn_toolkit_cookies', 'hn_cookies', ['sanitize_callback' => 'hn_ck_nettoyer_formulaire']);
});

/**
 * Nettoyage du formulaire : une case décochée n'est pas envoyée.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_ck_nettoyer_formulaire($v): array {
    $v = is_array($v) ? $v : [];
    foreach (['defaut', 'banniere', 'iframes', 'maps', 'youtube', 'mailchimp', 'politique'] as $cle) {
        $v[$cle] = ! empty($v[$cle]);
    }
    return hn_ck_nettoyer($v);
}

/**
 * Vide les caches de page connus.
 */
function hn_ck_purger_caches(): void {
    do_action('litespeed_purge_all');
    if (function_exists('hn_cache_demander_purge')) {
        hn_cache_demander_purge();
    }
    do_action('hn_toolkit_cookies_purge');
}

add_action('update_option_hn_cookies', 'hn_ck_purger_caches', 20);
add_action('add_option_hn_cookies', 'hn_ck_purger_caches', 20);

add_filter('hn_toolkit_tabs', function (array $tabs): array {
    $tabs['cookies'] = ['label' => 'Cookies', 'render' => 'hn_ck_render_settings'];
    return $tabs;
});

/**
 * État d'une partie, pour l'onglet.
 */
function hn_ck_render_etat(string $partie): void {
    $r = hn_ck_reglages();
    $d = hn_ck_detection();
    $sources = array_merge($d['extensions'], $d[$partie]);
    if (empty($r[$partie])) {
        echo '<p class="description">Partie décochée : rien n\'est ajouté au site.</p>';
    } elseif ($sources) {
        printf(
            '<p class="description" style="color:#b32d2e"><strong>En pause : déjà fait par %s.</strong> Le module n\'ajoute rien tant que cet ancien code est là, pour ne jamais rien poser en double. Retirez-le (ou seulement la partie concernée), videz le cache de page : le module prend le relais dès la page suivante.</p>',
            esc_html(implode(', ', $sources))
        );
    } else {
        echo '<p class="description" style="color:#007017"><strong>Actif sur le site.</strong></p>';
    }
}

/**
 * Onglet Cookies.
 */
function hn_ck_render_settings(): void {
    hn_ck_detection(true);
    $r       = hn_ck_reglages();
    $nom     = 'hn_cookies';
    $actives = hn_ck_extensions_actives();
    $privacy = hn_ck_url_politique();
    $kit     = get_option('googlesitekit_consent_mode');
    $rm      = get_option('rank_math_google_analytic_options');
    ?>
    <p style="max-width:760px">Bannière cookies HN (TermsFeed) et Google Consent Mode v2 : tout est refusé par défaut, avant le moindre tag, et le choix du visiteur (accord comme refus) est transmis à Google, Clarity et au pixel Meta. Les cartes, vidéos et formulaires de tiers attendent l'accord. Chaque partie se coupe séparément ; une partie déjà faite par un ancien code (snippet, custom code Breakdance, mu-plugin, extension) reste en pause.</p>

    <?php if (is_array($kit) && ! empty($kit['enabled'])): ?>
        <div class="notice notice-info inline"><p><strong>Site Kit pose aussi un Consent Mode par défaut</strong>, limité à certaines régions (Europe). Celui du module couvre tous les visiteurs : les deux cohabitent sans conflit, la règle régionale prime pour l'Europe. Depuis un serveur hors Europe, les tests peuvent voir des cookies Google avant tout choix : vérifier avec un navigateur belge.</p></div>
    <?php endif; ?>
    <?php if (in_array('pixelyoursite/facebook-pixel-master.php', $actives, true) || in_array('pixelyoursite-pro/pixelyoursite-pro.php', $actives, true)): ?>
        <div class="notice notice-warning inline"><p><strong>PixelYourSite est actif.</strong> Il utilise son propre <code>dataLayerPYS</code> et peut redonner l'accord statistiques à chaque page : le Consent Mode du module ne s'applique pas à ses balises. Le brancher sur le cookie de la bannière (filtres <code>pys_*_mode</code>).</p></div>
    <?php endif; ?>
    <?php if (is_array($rm) && ! empty($rm['install_code'])): ?>
        <div class="notice notice-warning inline"><p><strong>Rank Math insère son propre tag Google Analytics</strong> (Rank Math, Analytics, « Installer le code »). Il passe après le Consent Mode du module, mais fait doublon avec un tag déjà posé ailleurs : n'en garder qu'un.</p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields('hn_toolkit_cookies'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Consent Mode v2</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[defaut]" value="1" <?php checked($r['defaut']); ?>> Tout refuser par défaut, avant tout tag Google</label>
                    <p class="description">Posé en tête de page (<code>wp_head</code>, priorité 0), avant GA4, Google Tag Manager, Site Kit ou Rank Math, et tenu à l'écart des optimiseurs de JS. Le choix déjà fait par le visiteur est rejoué juste après, avant le premier tag.</p>
                    <?php hn_ck_render_etat('defaut'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Bannière</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[banniere]" value="1" <?php checked($r['banniere']); ?>> Afficher la bannière TermsFeed</label>
                    <p class="description">Boutons « J'accepte », « Je refuse » et centre de préférences. Un refus ou un retrait d'accord fait plus tard est transmis aussi (et efface les cookies Google Analytics déjà posés).</p>
                    <?php hn_ck_render_etat('banniere'); ?>
                    <table class="form-table" role="presentation" style="margin-top:0">
                        <tr>
                            <th scope="row"><label for="hn-ck-langue">Langue</label></th>
                            <td>
                                <select id="hn-ck-langue" name="<?php echo esc_attr($nom); ?>[langue]">
                                    <?php foreach (hn_ck_langues() as $code => $libelle): ?>
                                        <option value="<?php echo esc_attr($code); ?>" <?php selected($r['langue'], $code); ?>><?php echo esc_html($libelle); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">En automatique, la bannière suit la langue de la page (TranslatePress, WPML, Polylang).</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="hn-ck-nom">Nom du site</label></th>
                            <td><input type="text" id="hn-ck-nom" class="regular-text" name="<?php echo esc_attr($nom); ?>[nom]" value="<?php echo esc_attr($r['nom']); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="hn-ck-url">Politique de confidentialité</label></th>
                            <td>
                                <input type="url" id="hn-ck-url" class="regular-text" name="<?php echo esc_attr($nom); ?>[politique_url]" value="<?php echo esc_attr($r['politique_url']); ?>" placeholder="https://">
                                <p class="description">Vide : la page choisie dans Réglages, Confidentialité, sinon la page <code>politique-de-confidentialite</code>.
                                    <?php if ($privacy !== ''): ?>
                                        Lien actuel : <a href="<?php echo esc_url($privacy); ?>" target="_blank" rel="noopener"><?php echo esc_html($privacy); ?></a>
                                    <?php else: ?>
                                        <strong style="color:#b32d2e">Aucune page trouvée : renseignez l'adresse.</strong>
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Couleurs</th>
                            <td>
                                <label style="display:inline-block;margin:0 12px 6px 0">Bouton principal <input type="text" class="small-text" style="width:7em" name="<?php echo esc_attr($nom); ?>[couleur]" value="<?php echo esc_attr($r['couleur']); ?>" placeholder="#131313"></label>
                                <label style="display:inline-block;margin:0 12px 6px 0">Fin du dégradé <input type="text" class="small-text" style="width:7em" name="<?php echo esc_attr($nom); ?>[couleur2]" value="<?php echo esc_attr($r['couleur2']); ?>" placeholder="facultatif"></label>
                                <label style="display:inline-block;margin:0 12px 6px 0">Texte du bouton <input type="text" class="small-text" style="width:7em" name="<?php echo esc_attr($nom); ?>[couleur_texte]" value="<?php echo esc_attr($r['couleur_texte']); ?>" placeholder="#ffffff"></label>
                                <p class="description">Codes hexadécimaux. Reprendre les boutons d'appel à l'action du site. Avec une fin de dégradé, le bouton principal passe en dégradé et les autres boutons prennent cette seconde couleur pour leur contour.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="hn-ck-police">Police</label></th>
                            <td>
                                <input type="text" id="hn-ck-police" class="regular-text" name="<?php echo esc_attr($nom); ?>[police]" value="<?php echo esc_attr($r['police']); ?>" placeholder="'Plus Jakarta Sans'">
                                <p class="description">Vide : la police du site.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="hn-ck-css">CSS supplémentaire</label></th>
                            <td>
                                <textarea id="hn-ck-css" name="<?php echo esc_attr($nom); ?>[css]" rows="4" cols="60" class="code"><?php echo esc_textarea($r['css']); ?></textarea>
                                <p class="description">Ajouté après le style de base. Site sombre : restyler aussi l'enveloppe <code>.termsfeed-com---nb.termsfeed-com---palette-light</code>, qui garde sinon un fond clair autour du bloc.</p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <th scope="row">Lien « Gérer les cookies »</th>
                <td>
                    <p>Tout lien qui porte l'identifiant <code>open_preferences_center</code> ou la classe <code>hn-cookie-reopen</code> rouvre le centre de préférences. Pour un élément de menu : champ « Classes CSS » de l'élément (à afficher via Options de l'écran), puis vérifier que ce menu est bien placé dans le pied de page. Ailleurs : shortcode <code>[hn_gerer_cookies]</code> (texte modifiable : <code>[hn_gerer_cookies texte="Préférences cookies"]</code>).</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Contenus tiers</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[iframes]" value="1" <?php checked($r['iframes']); ?>> Bloquer les contenus intégrés de tiers avant l'accord</label>
                    <p class="description">Le contenu est remplacé par un encart « Gérer mes cookies » et se charge dès l'accord, sans recharger la page. Aucune requête ne part vers le tiers avant. Le HTML est préparé côté serveur, identique pour tous les visiteurs : compatible avec les caches de page.</p>
                    <fieldset style="margin-top:8px">
                        <label style="display:block"><input type="checkbox" name="<?php echo esc_attr($nom); ?>[maps]" value="1" <?php checked($r['maps']); ?>> Google Maps (catégorie Fonctionnalité)</label>
                        <label style="display:block"><input type="checkbox" name="<?php echo esc_attr($nom); ?>[youtube]" value="1" <?php checked($r['youtube']); ?>> YouTube, y compris youtube-nocookie (catégorie Fonctionnalité)</label>
                        <label style="display:block"><input type="checkbox" name="<?php echo esc_attr($nom); ?>[mailchimp]" value="1" <?php checked($r['mailchimp']); ?>> Mailchimp : formulaires intégrés et script de suivi <code>mcjs</code> (catégorie Ciblage et publicité)</label>
                    </fieldset>
                    <?php hn_ck_render_etat('iframes'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Politique cookies</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[politique]" value="1" <?php checked($r['politique']); ?>> Fournir le shortcode <code>[hn_cookie_policy]</code></label>
                    <?php if (hn_ck_politique_doublon()): ?>
                        <p class="description" style="color:#b32d2e"><strong>En pause : le shortcode <code>[hn_cookie_policy]</code> est déjà fourni par un ancien code</strong> (texte propre au site). Pour passer sur le module, copiez ce texte dans « Contenu propre au site » ci-dessous, puis retirez l'ancien code.</p>
                    <?php endif; ?>
                    <p class="description">À placer sur la page de politique cookies. Sans contenu propre au site, un texte standard en français est affiché : catégories, tableau des cookies, consentement, lien « gérer mes préférences ». À relire pour chaque client.</p>
                    <p style="margin-top:10px"><label for="hn-ck-cookies"><strong>Cookies du site</strong> (un par ligne : nom | fournisseur | finalité | durée | catégorie)</label></p>
                    <textarea id="hn-ck-cookies" name="<?php echo esc_attr($nom); ?>[politique_cookies]" rows="4" cols="80" class="code" placeholder="_ga, _ga_* | Google Analytics | Mesure d'audience | 13 mois | Suivi et performance"><?php echo esc_textarea($r['politique_cookies']); ?></textarea>
                    <p class="description">Les cookies de la bannière sont toujours listés.</p>
                    <p style="margin-top:10px"><label for="hn-ck-contenu"><strong>Contenu propre au site</strong> (HTML, remplace le texte standard)</label></p>
                    <textarea id="hn-ck-contenu" name="<?php echo esc_attr($nom); ?>[politique_contenu]" rows="6" cols="80" class="code"><?php echo esc_textarea($r['politique_contenu']); ?></textarea>
                </td>
            </tr>
        </table>
        <?php submit_button(); ?>
    </form>
    <p class="description" style="max-width:760px">Le cache de page est vidé à l'enregistrement (LiteSpeed, cache nginx HN). Un autre cache (WP-Optimize, Cache Enabler, Autoptimize, Cloudflare) se vide à la main. En ligne de commande : <code>wp hn-toolkit cookies etat</code>.</p>
    <?php
}
