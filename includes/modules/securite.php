<?php
/**
 * Module « Sécurité ».
 *
 * Reprend dans le Toolkit le durcissement posé à la main sur le parc depuis la
 * campagne de botnet « mot de passe oublié » du 26/08/2026 (le bot lit
 * /wp-json/wp/v2/users pour récolter les identifiants, puis les rejoue sur
 * wp-login.php?action=lostpassword). Chaque partie s'active séparément dans
 * Réglages > HN Toolkit > Sécurité (option hn_securite) :
 *
 *  - users     : /wp/v2/users fermé aux visiteurs anonymes, ?author=N en 404,
 *                auteurs retirés du sitemap natif (ex hn-hardening-users.php) ;
 *  - reset     : pas de mail de réinitialisation pour les administrateurs,
 *                réponse identique à une demande normale (ex snippet
 *                « Bloquer réinitialisation mot de passe (admins) ») ;
 *  - limite    : 3 demandes de réinitialisation par heure, par IP et par
 *                compte (ex hn-limit-reset.php) ;
 *  - verrou    : droits d'installer, mettre à jour, supprimer et éditer
 *                plugins, thèmes et WordPress retirés aux comptes hors liste
 *                blanche agence (ex hn-lock-file-mods.php) ;
 *  - deuxfa    : code de connexion à usage unique envoyé par e-mail aux
 *                administrateurs ;
 *  - alerte    : e-mail quand un compte administrateur est créé ou promu
 *                (ex hn-alertes-securite.php, sans l'alerte de connexion).
 *
 * Doublons : si le mu-plugin ou le snippet équivalent est encore présent, la
 * partie correspondante du module reste inactive et la page de réglages
 * l'indique (hn_securite_doublon()). On retire l'ancien code, puis la partie
 * du module prend le relais d'elle-même.
 *
 * WP-CLI et le cron ne sont jamais bridés.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

// ─── Réglages ──────────────────────────────────────────────────────────────

/**
 * Valeurs par défaut. Les deux protections contre le botnet sont actives dès
 * l'activation du module ; le verrou, la 2FA et l'alerte se cochent à la main
 * (le verrou demande de vérifier la liste blanche avant, sinon on se l'applique).
 *
 * @return array<string, mixed>
 */
function hn_securite_defauts(): array {
    return [
        'users'        => true,
        'reset'        => true,
        'limite'       => true,
        'verrou'       => false,
        'domaine'      => 'hungrynuggets.com',
        'identifiants' => [],
        'deuxfa'       => false,
        'alerte'       => false,
        'alerte_email' => '',
    ];
}

/**
 * Nettoie le tableau de réglages.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_securite_nettoyer($v): array {
    $v   = is_array($v) ? $v : [];
    $def = hn_securite_defauts();
    $out = [];
    foreach (['users', 'reset', 'limite', 'verrou', 'deuxfa', 'alerte'] as $cle) {
        $out[$cle] = isset($v[$cle]) ? (bool) $v[$cle] : $def[$cle];
    }

    $domaine        = isset($v['domaine']) ? strtolower(trim((string) $v['domaine'])) : $def['domaine'];
    $domaine        = ltrim($domaine, '@');
    $out['domaine'] = preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domaine) ? $domaine : '';

    $ids = isset($v['identifiants']) ? $v['identifiants'] : [];
    if (is_string($ids)) {
        $ids = preg_split('/[\r\n,]+/', $ids);
    }
    $ids                 = array_map('trim', array_map('sanitize_user', array_map('strval', is_array($ids) ? $ids : [])));
    $out['identifiants'] = array_values(array_unique(array_filter($ids, 'strlen')));

    $email               = isset($v['alerte_email']) ? sanitize_email((string) $v['alerte_email']) : '';
    $out['alerte_email'] = is_email($email) ? $email : '';

    return $out;
}

/**
 * Réglages courants (mémorisés pour la requête, invalidés à l'enregistrement).
 *
 * @return array<string, mixed>
 */
function hn_securite_reglages(): array {
    if (! isset($GLOBALS['hn_securite_reglages'])) {
        $GLOBALS['hn_securite_reglages'] = hn_securite_nettoyer(get_option('hn_securite', hn_securite_defauts()));
    }
    return $GLOBALS['hn_securite_reglages'];
}

$hn_securite_vider_cache = function () {
    unset($GLOBALS['hn_securite_reglages']);
};
add_action('add_option_hn_securite', $hn_securite_vider_cache);
add_action('update_option_hn_securite', $hn_securite_vider_cache);
add_action('delete_option_hn_securite', $hn_securite_vider_cache);
unset($hn_securite_vider_cache);

/**
 * Ancien code équivalent encore en place pour une partie, ou '' s'il n'y en a pas.
 *
 * Les mu-plugins se repèrent par leur fichier (deux d'entre eux ne déclarent que
 * des fonctions anonymes). Le snippet FluentSnippets se repère par son fichier
 * dans fluent-snippet-storage, s'il est publié.
 *
 * @param  string $partie users|reset|limite|verrou|deuxfa|alerte
 * @return string Chemin relatif de l'ancien code, pour l'afficher.
 */
function hn_securite_doublon(string $partie): string {
    static $memo = [];
    if (isset($memo[$partie])) {
        return $memo[$partie];
    }

    $mu = [
        'users'  => 'hn-hardening-users.php',
        'limite' => 'hn-limit-reset.php',
        'verrou' => 'hn-lock-file-mods.php',
        'deuxfa' => 'hn-2fa-admins.php',
        'alerte' => 'hn-alertes-securite.php',
    ];

    $trouve = '';
    if (isset($mu[$partie]) && defined('WPMU_PLUGIN_DIR') && file_exists(WPMU_PLUGIN_DIR . '/' . $mu[$partie])) {
        $trouve = 'wp-content/mu-plugins/' . $mu[$partie];
    } elseif ($partie === 'users' && function_exists('hn_hardening_user_may_list_users')) {
        $trouve = 'mu-plugin hn-hardening-users (fonction hn_hardening_user_may_list_users)';
    } elseif ($partie === 'alerte' && function_exists('hn_alertes_securite_send')) {
        $trouve = 'mu-plugin hn-alertes-securite (fonction hn_alertes_securite_send)';
    } elseif ($partie === 'deuxfa' && class_exists('Two_Factor_Core')) {
        $trouve = 'extension Two Factor';
    } elseif ($partie === 'reset') {
        $fichiers = glob(WP_CONTENT_DIR . '/fluent-snippet-storage/*bloquer-reinitialisation*.php');
        foreach (is_array($fichiers) ? $fichiers : [] as $fichier) {
            $entete = (string) file_get_contents($fichier, false, null, 0, 2048);
            if (strpos($entete, '@status: published') !== false) {
                $trouve = 'snippet FluentSnippets « Bloquer réinitialisation mot de passe (admins) » (' . basename($fichier) . ')';
                break;
            }
        }
    }

    $memo[$partie] = $trouve;
    return $trouve;
}

/**
 * La partie est-elle cochée et sans ancien code équivalent ?
 */
function hn_securite_actif(string $partie): bool {
    $r = hn_securite_reglages();
    return ! empty($r[$partie]) && hn_securite_doublon($partie) === '';
}

/**
 * Contexte système (WP-CLI, cron) : jamais bridé.
 */
function hn_securite_contexte_systeme(): bool {
    return (defined('WP_CLI') && WP_CLI) || (defined('DOING_CRON') && DOING_CRON);
}

/**
 * Plages IP officielles de Cloudflare (https://www.cloudflare.com/ips/, relevées
 * le 17/12/2026). Filtre `hn_securite_cloudflare_ips` pour les compléter.
 *
 * @return string[] CIDR IPv4 et IPv6.
 */
function hn_securite_cloudflare_ips(): array {
    return (array) apply_filters('hn_securite_cloudflare_ips', [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ]);
}

/**
 * L'IP appartient-elle à l'une des plages (CIDR IPv4 ou IPv6, ou IP seule) ?
 *
 * @param string   $ip
 * @param string[] $plages
 */
function hn_securite_ip_dans($ip, array $plages): bool {
    $bin = @inet_pton((string) $ip);
    if ($bin === false) {
        return false;
    }
    foreach ($plages as $plage) {
        $parts  = explode('/', (string) $plage, 2);
        $reseau = @inet_pton($parts[0]);
        if ($reseau === false || strlen($reseau) !== strlen($bin)) {
            continue;
        }
        $bits = isset($parts[1]) ? (int) $parts[1] : strlen($bin) * 8;
        $bits = max(0, min($bits, strlen($bin) * 8));
        $octets = intdiv($bits, 8);
        $reste  = $bits % 8;
        if (substr($bin, 0, $octets) !== substr($reseau, 0, $octets)) {
            continue;
        }
        if ($reste === 0) {
            return true;
        }
        $masque = (0xFF << (8 - $reste)) & 0xFF;
        if ((ord($bin[$octets]) & $masque) === (ord($reseau[$octets]) & $masque)) {
            return true;
        }
    }
    return false;
}

/**
 * Valeur d'en-tête nettoyée, ou '' si ce n'est pas une IP valide.
 */
function hn_securite_ip_valide($valeur): string {
    $ip = trim(sanitize_text_field(wp_unslash((string) $valeur)));
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
}

/**
 * IP du visiteur.
 *
 * Par défaut REMOTE_ADDR : les en-têtes X-Forwarded-* se falsifient. Deux
 * exceptions, seulement quand la connexion vient d'un proxy connu :
 *  - proxy de confiance (filtre `hn_securite_trusted_proxies`, CIDR, vide par
 *    défaut ; ex. Traefik des sites de dev) : dernière IP de X-Forwarded-For,
 *    celle que ce proxy a ajoutée ;
 *  - Cloudflare (hn_securite_cloudflare_ips()) : CF-Connecting-IP.
 * Sans cela, derrière Cloudflare, tous les visiteurs partageraient la même
 * limite de demandes.
 */
function hn_securite_ip(): string {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? hn_securite_ip_valide($_SERVER['REMOTE_ADDR']) : '';
    if ($ip === '') {
        return '';
    }

    $proxys = (array) apply_filters('hn_securite_trusted_proxies', []);
    if ($proxys && ! empty($_SERVER['HTTP_X_FORWARDED_FOR']) && hn_securite_ip_dans($ip, $proxys)) {
        $chaine  = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        $derniere = hn_securite_ip_valide(end($chaine));
        if ($derniere !== '') {
            $ip = $derniere;
        }
    }

    if (! empty($_SERVER['HTTP_CF_CONNECTING_IP']) && hn_securite_ip_dans($ip, hn_securite_cloudflare_ips())) {
        $client = hn_securite_ip_valide($_SERVER['HTTP_CF_CONNECTING_IP']);
        if ($client !== '') {
            $ip = $client;
        }
    }
    return $ip;
}

/**
 * Le compte est-il dans la liste blanche agence (domaine e-mail ou identifiant) ?
 *
 * @param WP_User|null $user
 * @param array|null   $reglages Réglages à utiliser (par défaut, les réglages courants).
 */
function hn_securite_compte_agence($user, $reglages = null): bool {
    if (! $user instanceof WP_User || ! $user->ID) {
        return false;
    }
    $r = is_array($reglages) ? $reglages : hn_securite_reglages();

    if (in_array($user->user_login, $r['identifiants'], true)) {
        return true;
    }
    $suffixe = '@' . $r['domaine'];
    $email   = strtolower((string) $user->user_email);
    return $r['domaine'] !== '' && strlen($email) > strlen($suffixe) && substr($email, -strlen($suffixe)) === $suffixe;
}

// ─── 1. Énumération des comptes ────────────────────────────────────────────

/**
 * Peut-on lister les comptes ? edit_posts suffit : le sélecteur d'auteur de
 * l'éditeur de blocs en a besoin pour les rédacteurs et auteurs.
 */
function hn_securite_peut_lister_comptes(): bool {
    if (defined('WP_CLI') && WP_CLI) {
        return true;
    }
    return is_user_logged_in() && (current_user_can('list_users') || current_user_can('edit_posts'));
}

/*
 * On enveloppe le permission_callback des routes GET /wp/v2/users plutôt que de
 * passer par rest_pre_dispatch : ACF / SCF s'y accroche et renvoie NULL sans
 * condition, ce qui efface toute réponse posée avant (site qui paraît protégé
 * et répond 200). /wp/v2/users/me n'expose que le compte de l'appelant : laissé.
 */
add_filter('rest_endpoints', function ($endpoints) {
    if (! is_array($endpoints) || ! hn_securite_actif('users')) {
        return $endpoints;
    }
    foreach ($endpoints as $route => $handlers) {
        if (strpos((string) $route, '/wp/v2/users') !== 0 || $route === '/wp/v2/users/me' || ! is_array($handlers)) {
            continue;
        }
        foreach ($handlers as $index => $handler) {
            if (! is_array($handler) || empty($handler['methods'])) {
                continue;
            }
            $methodes = $handler['methods'];
            if (is_array($methodes)) {
                $methodes = implode(',', array_keys(array_filter($methodes)));
            }
            if (stripos((string) $methodes, 'GET') === false) {
                continue;
            }
            $origine = isset($handler['permission_callback']) ? $handler['permission_callback'] : null;

            $endpoints[$route][$index]['permission_callback'] = function ($request) use ($origine) {
                if (! hn_securite_peut_lister_comptes()) {
                    return new WP_Error(
                        'rest_user_cannot_view',
                        __('Sorry, you are not allowed to list users.'),
                        ['status' => is_user_logged_in() ? 403 : 401]
                    );
                }
                return ($origine && is_callable($origine)) ? call_user_func($origine, $request) : true;
            };
        }
    }
    return $endpoints;
}, 99);

// ?author=<id> : 404 pour les visiteurs anonymes. Pas de 301 vers /author/<slug>/,
// qui donnerait l'identifiant. Les URL /author/<slug>/ restent intactes.
add_action('parse_request', function () {
    if (! hn_securite_actif('users') || is_admin() || (defined('WP_CLI') && WP_CLI)
        || (defined('REST_REQUEST') && REST_REQUEST) || is_user_logged_in() || ! isset($_GET['author'])) {
        return;
    }
    $auteur = is_array($_GET['author']) ? '' : sanitize_text_field(wp_unslash($_GET['author']));
    if ($auteur === '' || ! is_numeric($auteur)) {
        return;
    }
    status_header(404);
    nocache_headers();
    wp_die(esc_html__('Not found.'), esc_html__('Not found.'), ['response' => 404]);
}, 1);

// Sitemap natif de WordPress : pas de wp-sitemap-users-*.xml.
add_filter('wp_sitemaps_add_provider', function ($provider, $nom) {
    return ($nom === 'users' && hn_securite_actif('users')) ? false : $provider;
}, 10, 2);

// ─── 2. Réinitialisation du mot de passe ───────────────────────────────────

/**
 * Comptes dont la réinitialisation par e-mail est coupée.
 *
 * @param mixed $user
 */
function hn_securite_reset_protege($user): bool {
    if (! $user instanceof WP_User) {
        return false;
    }
    $roles = (array) apply_filters('hn_toolkit_securite_roles_reset', ['administrator']);
    return (bool) array_intersect($roles, (array) $user->roles);
}

/*
 * Formulaire natif (et tout ce qui passe par retrieve_password(), dont le
 * formulaire Breakdance) : ce filtre est lu AVANT la création de la clé. En
 * renvoyant false, WordPress répond comme pour une demande normale (« vérifiez
 * vos e-mails ») sans clé ni mail : rien ne trahit un compte administrateur.
 * allow_password_reset n'est volontairement pas utilisé : son message « pas
 * autorisé pour cet utilisateur » confirme que le compte existe.
 */
add_filter('send_retrieve_password_email', function ($envoyer, $login, $user) {
    return (hn_securite_actif('reset') && hn_securite_reset_protege($user)) ? false : $envoyer;
}, 10, 3);

// WooCommerce (Mon compte > mot de passe perdu) : même réponse, mail coupé.
add_filter('woocommerce_email_enabled_customer_reset_password', function ($actif, $user = null) {
    return (hn_securite_actif('reset') && hn_securite_reset_protege($user)) ? false : $actif;
}, 10, 2);

/** Nombre maximal de demandes de réinitialisation par heure, par IP et par compte. */
const HN_SECURITE_RESET_MAX = 3;

// Limite : lu par WordPress et par WooCommerce avant tout envoi.
add_action('lostpassword_post', function ($errors, $user = null) {
    if (! is_wp_error($errors) || ! hn_securite_actif('limite') || hn_securite_contexte_systeme()) {
        return;
    }
    // Lien envoyé depuis la liste des comptes par un administrateur : pas compté.
    if (is_user_logged_in() && current_user_can('edit_users')) {
        return;
    }
    $cles = ['hn_lp_ip_' . md5(hn_securite_ip())];
    if ($user instanceof WP_User) {
        $cles[] = 'hn_lp_u_' . $user->ID;
    }
    foreach ($cles as $cle) {
        if ((int) get_transient($cle) >= HN_SECURITE_RESET_MAX) {
            $errors->add('hn_trop_de_demandes', '<strong>Erreur :</strong> trop de demandes de réinitialisation. Réessayez dans une heure.');
            return;
        }
    }
    foreach ($cles as $cle) {
        set_transient($cle, (int) get_transient($cle) + 1, HOUR_IN_SECONDS);
    }
}, 10, 2);

// ─── 3. Verrou des modifications de fichiers ───────────────────────────────

/**
 * Droits retirés hors liste blanche : la même liste que hn-lock-file-mods.php,
 * pour qu'un site qui retire ce mu-plugin ne perde rien. Un thème téléversé est
 * une porte d'entrée aussi sûre qu'un plugin.
 *
 * @return string[]
 */
function hn_securite_droits_verrouilles(): array {
    return [
        'install_plugins', 'upload_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins',
        'install_themes',  'upload_themes',  'update_themes',  'delete_themes',  'edit_themes',
        'update_core',
    ];
}

/**
 * Le verrou s'applique-t-il à ce compte ?
 *
 * @param mixed $user
 */
function hn_securite_verrou_sur($user): bool {
    return hn_securite_actif('verrou') && ! hn_securite_contexte_systeme()
        && $user instanceof WP_User && $user->ID && ! hn_securite_compte_agence($user);
}

add_filter('user_has_cap', function ($allcaps, $caps, $args, $user) {
    if (! hn_securite_verrou_sur($user)) {
        return $allcaps;
    }
    foreach (hn_securite_droits_verrouilles() as $droit) {
        if (isset($allcaps[$droit])) {
            $allcaps[$droit] = false;
        }
    }
    return $allcaps;
}, 10, 4);

// Le Toolkit ne se désactive pas depuis un compte hors liste blanche quand le verrou est actif.
add_filter('map_meta_cap', function ($caps, $cap, $user_id, $args) {
    if ($cap === 'deactivate_plugin' && isset($args[0]) && $args[0] === plugin_basename(HN_TOOLKIT_FILE)
        && hn_securite_verrou_sur(get_userdata((int) $user_id))) {
        $caps[] = 'do_not_allow';
    }
    return $caps;
}, 10, 4);

/*
 * Quand le verrou est actif, seul un compte de la liste blanche peut changer les
 * réglages du module ou l'éteindre (interrupteur du tableau de bord, import de
 * configuration, options.php) : sinon un administrateur créé par un attaquant
 * se mettrait lui-même en liste blanche.
 */
function hn_securite_garde_modification($nouvelle, $ancienne) {
    if ($nouvelle === $ancienne || ! hn_securite_actif('verrou') || hn_securite_contexte_systeme() || ! is_user_logged_in()) {
        return $nouvelle;
    }
    if (hn_securite_compte_agence(wp_get_current_user())) {
        return $nouvelle;
    }
    add_settings_error('hn_toolkit_config', 'hn_securite_verrou', 'Module Sécurité : le verrou est actif, seul un compte de la liste blanche agence peut modifier ces réglages ou désactiver le module.', 'error');
    return $ancienne;
}
add_filter('pre_update_option_hn_securite', 'hn_securite_garde_modification', 10, 2);
add_filter('pre_update_option_hn_module_securite', 'hn_securite_garde_modification', 10, 2);

// ─── 4a. Code de connexion par e-mail (administrateurs) ────────────────────

/** Durée de validité du code, en secondes. */
const HN_SECURITE_2FA_DUREE = 600;
/** Essais par code avant de devoir se reconnecter. */
const HN_SECURITE_2FA_ESSAIS = 5;
/**
 * Codes envoyés par compte et par heure. Sans ce plafond, quelqu'un qui connaît
 * le mot de passe redemanderait un code à volonté (5 essais chacun) et
 * inonderait la boîte du compte.
 */
const HN_SECURITE_2FA_CODES_HEURE = 5;

/**
 * Le code est-il demandé à ce compte ? Un compte sans e-mail valide en est
 * dispensé : lui imposer un code envoyé par e-mail le bloquerait.
 *
 * @param mixed $user
 */
function hn_securite_2fa_requis($user): bool {
    return hn_securite_actif('deuxfa') && $user instanceof WP_User
        && in_array('administrator', (array) $user->roles, true) && is_email($user->user_email);
}

/** Jeton de session créé par la connexion par mot de passe, à détruire si un code est demandé. */
$GLOBALS['hn_securite_2fa_session'] = '';
add_action('set_logged_in_cookie', function ($cookie, $expire, $expiration, $user_id, $scheme, $token = '') {
    $GLOBALS['hn_securite_2fa_session'] = (string) $token;
}, 10, 6);

/**
 * Empreinte du code, liée au jeton de la demande.
 */
function hn_securite_2fa_empreinte(string $code, string $jeton): string {
    return hash_hmac('sha256', $code . '|' . $jeton, wp_salt('auth'));
}

/*
 * Après une connexion par mot de passe réussie (wp-login.php, Mon compte
 * WooCommerce...) : on annule la session ouverte, on envoie un code et on
 * renvoie vers wp-login.php?action=hn_code. Les mots de passe d'application
 * (REST) et XML-RPC ne passent pas par wp_login : non concernés.
 */
add_action('wp_login', function ($login, $user) {
    if (! hn_securite_2fa_requis($user) || hn_securite_contexte_systeme()
        || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    if ($GLOBALS['hn_securite_2fa_session'] !== '') {
        WP_Session_Tokens::get_instance($user->ID)->destroy($GLOBALS['hn_securite_2fa_session']);
    }
    wp_clear_auth_cookie();
    wp_set_current_user(0);

    $compteur = 'hn_2fa_n_' . $user->ID;
    $envoyes  = (int) get_transient($compteur);
    if ($envoyes >= HN_SECURITE_2FA_CODES_HEURE) {
        wp_safe_redirect(add_query_arg('hn_code', 'limite', wp_login_url()));
        exit;
    }
    set_transient($compteur, $envoyes + 1, HOUR_IN_SECONDS);

    $jeton = wp_generate_password(32, false, false);
    $code  = (string) random_int(100000, 999999);
    $cible = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : '';

    update_user_meta($user->ID, '_hn_securite_2fa', [
        'jeton'    => wp_hash($jeton),
        'code'     => hn_securite_2fa_empreinte($code, $jeton),
        'expire'   => time() + HN_SECURITE_2FA_DUREE,
        'essais'   => 0,
        'memoriser'=> ! empty($_POST['rememberme']),
        'cible'    => $cible,
    ]);

    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    wp_mail(
        $user->user_email,
        sprintf('[%s] Code de connexion : %s', $site, $code),
        sprintf(
            "Bonjour,\n\nVoici votre code de connexion à %s : %s\n\nIl est valable %d minutes. Si vous n'êtes pas à l'origine de cette connexion, votre mot de passe est connu d'un tiers : changez-le et prévenez Hungry Nuggets.\n\nIP : %s",
            home_url('/'),
            $code,
            (int) (HN_SECURITE_2FA_DUREE / 60),
            hn_securite_ip() !== '' ? hn_securite_ip() : 'inconnue'
        )
    );

    wp_safe_redirect(add_query_arg(['action' => 'hn_code', 'u' => $user->ID, 't' => $jeton], wp_login_url()));
    exit;
}, PHP_INT_MAX, 2);

/**
 * Demande en cours pour ce compte et ce jeton, ou null.
 *
 * @return array<string, mixed>|null
 */
function hn_securite_2fa_demande(int $user_id, string $jeton) {
    $d = get_user_meta($user_id, '_hn_securite_2fa', true);
    if (! is_array($d) || empty($d['jeton']) || ! hash_equals((string) $d['jeton'], wp_hash($jeton))) {
        return null;
    }
    if ((int) $d['expire'] < time()) {
        delete_user_meta($user_id, '_hn_securite_2fa');
        return null;
    }
    return $d;
}

// Écran de saisie du code (wp-login.php?action=hn_code).
add_action('login_form_hn_code', function () {
    $user_id = isset($_REQUEST['u']) ? absint($_REQUEST['u']) : 0;
    $jeton   = isset($_REQUEST['t']) ? preg_replace('/[^A-Za-z0-9]/', '', (string) wp_unslash($_REQUEST['t'])) : '';
    $demande = ($user_id && $jeton !== '') ? hn_securite_2fa_demande($user_id, $jeton) : null;

    if (! $demande) {
        wp_safe_redirect(add_query_arg('hn_code', 'expire', wp_login_url()));
        exit;
    }

    $erreurs = new WP_Error();
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $nonce = isset($_POST['_hn_nonce']) ? sanitize_text_field(wp_unslash($_POST['_hn_nonce'])) : '';
        $code  = isset($_POST['hn_code']) ? preg_replace('/\D/', '', (string) wp_unslash($_POST['hn_code'])) : '';

        if (! wp_verify_nonce($nonce, 'hn_code_' . $user_id)) {
            $erreurs->add('nonce', '<strong>Erreur :</strong> la page a expiré, saisissez le code à nouveau.');
        } elseif ($code !== '' && hash_equals((string) $demande['code'], hn_securite_2fa_empreinte($code, $jeton))) {
            delete_user_meta($user_id, '_hn_securite_2fa');
            wp_set_auth_cookie($user_id, ! empty($demande['memoriser']));
            $user  = get_userdata($user_id);
            $cible = (string) apply_filters('login_redirect', wp_validate_redirect((string) $demande['cible'], admin_url()), (string) $demande['cible'], $user);
            wp_safe_redirect($cible !== '' ? $cible : admin_url());
            exit;
        } else {
            $demande['essais'] = (int) $demande['essais'] + 1;
            if ($demande['essais'] >= HN_SECURITE_2FA_ESSAIS) {
                delete_user_meta($user_id, '_hn_securite_2fa');
                wp_safe_redirect(add_query_arg('hn_code', 'essais', wp_login_url()));
                exit;
            }
            update_user_meta($user_id, '_hn_securite_2fa', $demande);
            $erreurs->add('code', sprintf('<strong>Erreur :</strong> code incorrect. Il reste %d essai(s).', HN_SECURITE_2FA_ESSAIS - $demande['essais']));
        }
    }

    login_header('Code de connexion', '<p class="message">Un code à 6 chiffres vient d\'être envoyé à l\'adresse e-mail de votre compte. Il est valable 10 minutes.</p>', $erreurs);
    ?>
    <form name="hn_code_form" id="loginform" action="<?php echo esc_url(add_query_arg(['action' => 'hn_code', 'u' => $user_id, 't' => $jeton], wp_login_url())); ?>" method="post">
        <p>
            <label for="hn_code">Code reçu par e-mail</label>
            <input type="text" name="hn_code" id="hn_code" class="input" value="" size="20" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" required autofocus>
        </p>
        <?php wp_nonce_field('hn_code_' . $user_id, '_hn_nonce', false); ?>
        <p class="submit">
            <input type="submit" class="button button-primary button-large" value="Se connecter">
        </p>
    </form>
    <p id="nav"><a href="<?php echo esc_url(wp_login_url()); ?>">Recommencer la connexion</a></p>
    <?php
    login_footer('hn_code');
    exit;
});

// Message sur l'écran de connexion après un code expiré ou trop d'essais.
add_filter('wp_login_errors', function ($errors) {
    $etat = isset($_GET['hn_code']) ? sanitize_key(wp_unslash($_GET['hn_code'])) : '';
    if ($etat === 'expire') {
        $errors->add('hn_code', 'Le code de connexion a expiré ou n\'est plus valable. Reconnectez-vous pour en recevoir un nouveau.', 'message');
    } elseif ($etat === 'essais') {
        $errors->add('hn_code', '<strong>Erreur :</strong> trop de codes incorrects. Reconnectez-vous pour en recevoir un nouveau.');
    } elseif ($etat === 'limite') {
        $errors->add('hn_code', '<strong>Erreur :</strong> trop de codes de connexion demandés pour ce compte. Réessayez dans une heure.');
    }
    return $errors;
});

// ─── 4b. Alerte de création ou de promotion d'un administrateur ────────────

/**
 * Destinataire de l'alerte : l'adresse réglée, sinon l'e-mail d'administration du site.
 */
function hn_securite_alerte_destinataire(): string {
    $r = hn_securite_reglages();
    return $r['alerte_email'] !== '' ? $r['alerte_email'] : (string) get_option('admin_email');
}

/**
 * Une ligne de texte sans balise ni saut de ligne.
 *
 * @param mixed $v
 */
function hn_securite_ligne($v): string {
    return trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $v)));
}

/**
 * Envoie l'alerte, une seule fois par compte et par requête.
 */
function hn_securite_alerte_admin(int $user_id): void {
    static $fait = [];
    if (! hn_securite_actif('alerte') || $user_id < 1 || isset($fait[$user_id])) {
        return;
    }
    $user = get_userdata($user_id);
    $dest = hn_securite_alerte_destinataire();
    if (! $user || ! is_email($dest)) {
        return;
    }
    $fait[$user_id] = true;

    $auteur = wp_get_current_user();
    if ($auteur && $auteur->ID) {
        $par = hn_securite_ligne($auteur->user_login . ' (ID ' . $auteur->ID . ')');
    } elseif (defined('WP_CLI') && WP_CLI) {
        $par = 'ligne de commande du serveur (WP-CLI)';
    } else {
        $par = 'aucun utilisateur connecté (système ou requête anonyme)';
    }
    $ip   = hn_securite_ip();
    $site = hn_securite_ligne(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));

    $corps = implode("\n", [
        'Un compte administrateur vient d\'être créé, ou un compte existant vient de recevoir le rôle administrateur.',
        '',
        'Compte : ' . hn_securite_ligne($user->user_login),
        'E-mail : ' . hn_securite_ligne($user->user_email),
        'Par : ' . $par,
        'IP : ' . ($ip !== '' ? $ip : 'n/a'),
        'Site : ' . esc_url_raw(home_url('/')),
        'Date : ' . gmdate('Y-m-d H:i:s') . ' UTC',
        '',
        'Si vous ne reconnaissez pas cette action, prévenez Hungry Nuggets sans attendre.',
    ]);

    if (! wp_mail($dest, '[' . $site . '] Alerte sécurité : nouvel administrateur', $corps)) {
        error_log('HN Toolkit sécurité : échec de l\'envoi de l\'alerte nouvel administrateur.'); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    }
}

add_action('user_register', function ($user_id) {
    $user = get_userdata((int) $user_id);
    if ($user && in_array('administrator', (array) $user->roles, true)) {
        hn_securite_alerte_admin((int) $user_id);
    }
}, 30);

add_action('set_user_role', function ($user_id, $role, $anciens = []) {
    if ($role === 'administrator' && ! in_array('administrator', (array) $anciens, true)) {
        hn_securite_alerte_admin((int) $user_id);
    }
}, 30, 3);

add_action('add_user_role', function ($user_id, $role) {
    if ($role === 'administrator') {
        hn_securite_alerte_admin((int) $user_id);
    }
}, 30, 2);

// ─── Onglet de réglages ────────────────────────────────────────────────────

add_action('admin_init', function () {
    register_setting('hn_toolkit_securite', 'hn_securite', ['sanitize_callback' => 'hn_securite_nettoyer_formulaire']);
});

/**
 * Nettoyage du formulaire, avec un garde-fou : on refuse d'activer le verrou si
 * le compte qui enregistre n'est pas lui-même dans la liste blanche (il se
 * retirerait ses propres droits sans pouvoir revenir en arrière).
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_securite_nettoyer_formulaire($v): array {
    $v = is_array($v) ? $v : [];
    // Une case décochée n'est pas envoyée : on la remet à false.
    foreach (['users', 'reset', 'limite', 'verrou', 'deuxfa', 'alerte'] as $cle) {
        $v[$cle] = ! empty($v[$cle]);
    }
    $propre = hn_securite_nettoyer($v);

    if ($propre['verrou'] && is_user_logged_in() && ! hn_securite_contexte_systeme()
        && ! hn_securite_compte_agence(wp_get_current_user(), $propre)) {
        $propre['verrou'] = false;
        add_settings_error('hn_securite', 'verrou_soi', 'Verrou non activé : votre propre compte n\'est pas dans la liste blanche (domaine e-mail ou identifiant). Ajoutez-le d\'abord, sinon vous perdriez vous-même ces droits.', 'error');
    }
    return $propre;
}

add_filter('hn_toolkit_tabs', function (array $tabs): array {
    $tabs['securite'] = ['label' => 'Sécurité', 'render' => 'hn_securite_render_settings'];
    return $tabs;
});

/**
 * Avertissement « ancien code présent » sous une option.
 */
function hn_securite_render_doublon(string $partie): void {
    $ancien = hn_securite_doublon($partie);
    if ($ancien === '') {
        return;
    }
    printf(
        '<p class="description" style="color:#b32d2e"><strong>Inactive ici : %s fait déjà ce travail.</strong> Pour passer sur le module, cochez l\'option puis retirez l\'ancien code (fichier supprimé sous l\'utilisateur du site, ou snippet désactivé dans FluentSnippets). Le module prend le relais à la requête suivante.</p>',
        esc_html($ancien)
    );
}

/**
 * Onglet Sécurité.
 */
function hn_securite_render_settings(): void {
    $r       = hn_securite_reglages();
    $moi     = wp_get_current_user();
    $agence  = hn_securite_compte_agence($moi);
    $fluent  = is_plugin_active('easy-code-manager/easy-code-manager.php');
    $nom     = 'hn_securite';
    settings_errors('hn_securite');
    ?>
    <p style="max-width:760px">Chaque protection s'active séparément. WP-CLI et les tâches planifiées ne sont jamais bridés. Si un ancien mu-plugin ou snippet fait déjà le même travail, la protection correspondante reste inactive pour ne pas doubler.</p>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields('hn_toolkit_securite'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Liste des comptes</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[users]" value="1" <?php checked($r['users']); ?>> Fermer la liste des comptes aux visiteurs anonymes</label>
                    <p class="description">L'API <code>/wp-json/wp/v2/users</code> répond 401 sans connexion (elle reste ouverte aux comptes qui peuvent rédiger, pour le choix de l'auteur dans l'éditeur). <code>?author=N</code> renvoie une 404 et les auteurs sortent du sitemap natif de WordPress.</p>
                    <?php hn_securite_render_doublon('users'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Mot de passe oublié</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[reset]" value="1" <?php checked($r['reset']); ?>> Ne jamais envoyer de lien de réinitialisation aux administrateurs</label>
                    <p class="description">La demande reçoit la réponse habituelle (« vérifiez vos e-mails ») mais aucun mail ne part. Un administrateur qui a perdu son mot de passe le change depuis le profil d'un autre administrateur ou en WP-CLI.</p>
                    <?php hn_securite_render_doublon('reset'); ?>
                    <p style="margin-top:12px"><label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[limite]" value="1" <?php checked($r['limite']); ?>> Limiter les demandes à <?php echo (int) HN_SECURITE_RESET_MAX; ?> par heure, par adresse IP et par compte</label></p>
                    <p class="description">Formulaire de WordPress, de WooCommerce et de Breakdance. Derrière Cloudflare, l'IP du visiteur est lue dans l'en-tête CF-Connecting-IP (seulement si la connexion vient bien d'une IP Cloudflare). Derrière un autre proxy, il faut le déclarer avec le filtre hn_securite_trusted_proxies, sinon tous les visiteurs partagent la même limite.</p>
                    <?php hn_securite_render_doublon('limite'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Verrou des fichiers</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[verrou]" value="1" <?php checked($r['verrou']); ?>> Retirer l'installation, la mise à jour, la suppression et l'édition des plugins et thèmes aux comptes hors liste blanche</label>
                    <p class="description">Un administrateur créé par un attaquant ne peut plus installer de plugin ni de thème. Les mises à jour automatiques et WP-CLI continuent. Quand le verrou est actif, seul un compte de la liste blanche peut modifier ces réglages, désactiver le module ou désactiver le Toolkit.</p>
                    <?php if ($fluent): ?>
                        <p class="description" style="color:#b32d2e"><strong>FluentSnippets est actif sur ce site :</strong> son menu exige le droit d'installer des plugins. Avec le verrou, il disparaît pour les comptes hors liste blanche (les comptes agence le gardent).</p>
                    <?php endif; ?>
                    <?php hn_securite_render_doublon('verrou'); ?>
                    <p style="margin-top:12px">
                        <label for="hn_securite_domaine">Domaine e-mail agence</label><br>
                        @<input type="text" id="hn_securite_domaine" name="<?php echo esc_attr($nom); ?>[domaine]" value="<?php echo esc_attr($r['domaine']); ?>" class="regular-text" placeholder="hungrynuggets.com">
                    </p>
                    <p>
                        <label for="hn_securite_identifiants">Identifiants autorisés en plus (un par ligne)</label><br>
                        <textarea id="hn_securite_identifiants" name="<?php echo esc_attr($nom); ?>[identifiants]" rows="3" class="regular-text"><?php echo esc_textarea(implode("\n", $r['identifiants'])); ?></textarea>
                    </p>
                    <p class="description">
                        Votre compte (<code><?php echo esc_html($moi->user_login); ?></code>) est
                        <?php echo $agence ? '<strong>dans la liste blanche</strong>.' : '<strong style="color:#b32d2e">hors liste blanche</strong> : le verrou ne s\'activera pas tant que vous n\'y êtes pas.'; ?>
                        Attention : un administrateur peut changer l'e-mail d'un autre compte. Pour une protection plus stricte, laissez le domaine vide et listez les identifiants.
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">Code de connexion</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[deuxfa]" value="1" <?php checked($r['deuxfa']); ?>> Demander aux administrateurs un code envoyé par e-mail après le mot de passe</label>
                    <p class="description">Code à 6 chiffres, valable 10 minutes, <?php echo (int) HN_SECURITE_2FA_ESSAIS; ?> essais, <?php echo (int) HN_SECURITE_2FA_CODES_HEURE; ?> codes par heure au plus. Les comptes sans e-mail valide en sont dispensés. Vérifiez que le site envoie bien ses mails avant d'activer. En cas de blocage : <code>wp option patch update hn_securite deuxfa 0</code>.</p>
                    <?php hn_securite_render_doublon('deuxfa'); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Alerte nouvel administrateur</th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($nom); ?>[alerte]" value="1" <?php checked($r['alerte']); ?>> Envoyer un e-mail quand un compte administrateur est créé ou qu'un compte devient administrateur</label>
                    <p>
                        <label for="hn_securite_alerte_email">Adresse de l'alerte</label><br>
                        <input type="email" id="hn_securite_alerte_email" name="<?php echo esc_attr($nom); ?>[alerte_email]" value="<?php echo esc_attr($r['alerte_email']); ?>" class="regular-text" placeholder="<?php echo esc_attr((string) get_option('admin_email')); ?>">
                    </p>
                    <p class="description">Vide : l'adresse e-mail d'administration du site.</p>
                    <?php hn_securite_render_doublon('alerte'); ?>
                </td>
            </tr>
        </table>
        <?php submit_button(); ?>
    </form>
    <?php
}
