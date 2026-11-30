<?php
/**
 * Module « Schéma entreprise locale ».
 *
 * Sort le balisage LocalBusiness (JSON-LD) du site sans dépendre de Rank Math :
 *  - Slim SEO actif : le nœud remplace l'Organization de son graphe (filtre
 *    `slim_seo_schema_graph`), même @id, donc un seul graphe et aucune
 *    référence cassée. Si le schéma de Slim SEO est désactivé dans ses
 *    réglages, le filtre ne passe pas : script autonome en pied de page ;
 *  - Rank Math actif : rien n'est sorti (Rank Math gère déjà le schéma) ;
 *  - sans plugin SEO : script autonome dans wp_head.
 *
 * Réglages : Réglages > HN Toolkit > Schéma entreprise locale (option
 * hn_schema_local). Fonctions de données : includes/schema-local.php.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

// ─── Sortie front ──────────────────────────────────────────────────────────

/** Vrai une fois le nœud sorti sur la page courante (évite tout doublon). */
$GLOBALS['hn_schema_local_done'] = false;

/**
 * Le nœud doit-il être sorti sur cette requête ?
 */
function hn_schema_local_should_output(): bool {
    if (is_admin() || is_feed() || is_404() || ! empty($GLOBALS['hn_schema_local_done'])) {
        return false;
    }
    /**
     * Permet de couper la sortie (ex. autre plugin SEO qui sort déjà une Organization).
     *
     * @param bool   $output
     * @param string $seo_plugin 'rankmath', 'slimseo' ou ''.
     */
    return (bool) apply_filters('hn_toolkit_schema_output', hn_schema_local_seo_plugin() !== 'rankmath', hn_schema_local_seo_plugin());
}

// Slim SEO : remplacer l'Organization de son graphe (clé « organization »).
add_filter('slim_seo_schema_graph', function ($graph) {
    if (! is_array($graph) || ! hn_schema_local_should_output()) {
        return $graph;
    }
    $node = hn_schema_local_node();

    if (isset($node['logo'])) {
        unset($graph['logo']); // Notre logo porte le même @id : un seul nœud.
    } elseif (isset($graph['logo'])) {
        $node['logo']  = ['@id' => $graph['logo']['@id'] ?? hn_schema_local_id('logo')];
        $node['image'] = $node['logo'];
    }

    $graph['organization']            = $node;
    $GLOBALS['hn_schema_local_done'] = true;
    return $graph;
}, 20);

// Sans plugin SEO : script autonome dans l'en-tête.
add_action('wp_head', function () {
    if (hn_schema_local_seo_plugin() !== '' || ! hn_schema_local_should_output()) {
        return;
    }
    echo hn_schema_local_script(hn_schema_local_node()); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON encodé avec JSON_HEX_TAG.
    $GLOBALS['hn_schema_local_done'] = true;
}, 5);

// Slim SEO avec son schéma désactivé : son filtre n'a pas tourné (il sort en wp_footer, priorité 10).
add_action('wp_footer', function () {
    if (hn_schema_local_seo_plugin() !== 'slimseo' || ! hn_schema_local_should_output()) {
        return;
    }
    echo hn_schema_local_script(hn_schema_local_node()); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON encodé avec JSON_HEX_TAG.
    $GLOBALS['hn_schema_local_done'] = true;
}, 99);

// ─── Page d'options ────────────────────────────────────────────────────────

add_filter('hn_toolkit_tabs', function (array $tabs): array {
    $tabs['schema'] = ['label' => 'Schéma entreprise locale', 'render' => 'hn_schema_local_render'];
    return $tabs;
});

add_action('admin_init', function () {
    register_setting('hn_toolkit_schema', 'hn_schema_local', [
        'type'              => 'array',
        'sanitize_callback' => 'hn_schema_local_sanitize',
        'default'           => hn_schema_local_defaults(),
    ]);

    $page     = 'hn-toolkit-schema';
    $sections = [
        'identite' => 'Identité',
        'adresse'  => 'Adresse',
        'contact'  => 'Contact',
        'zones'    => 'Zones desservies et profils',
        'horaires' => 'Horaires d\'ouverture',
    ];
    foreach ($sections as $id => $title) {
        add_settings_section('hn_schema_' . $id, $title, '__return_false', $page);
    }

    $fields = [
        // id => [libellé, section, type, aide]
        'type'        => ['Type d\'entreprise', 'identite', 'type', 'Type schema.org le plus précis possible.'],
        'name'        => ['Nom commercial', 'identite', 'text', 'Vide : nom du site.'],
        'legal_name'  => ['Raison sociale', 'identite', 'text', 'Ex. DELISELEC SRL.'],
        'vat_id'      => ['Numéro de TVA', 'identite', 'text', 'Ex. BE0733731655.'],
        'logo_id'     => ['Logo', 'identite', 'logo', ''],
        'price_range' => ['Prix indicatif', 'identite', 'text', 'Facultatif. Ex. €€ ou 50-500 €.'],
        'street'      => ['Rue et numéro', 'adresse', 'text', ''],
        'postal_code' => ['Code postal', 'adresse', 'text', ''],
        'locality'    => ['Localité', 'adresse', 'text', ''],
        'region'      => ['Région ou province', 'adresse', 'text', ''],
        'country'     => ['Pays', 'adresse', 'text', 'Code à deux lettres de préférence (BE, FR, LU).'],
        'latitude'    => ['Latitude', 'adresse', 'text', 'Facultatif. Ex. 50.3236. Ignoré sans la longitude.'],
        'longitude'   => ['Longitude', 'adresse', 'text', 'Facultatif. Ex. 4.9512. Ignoré sans la latitude.'],
        'telephone'   => ['Téléphone', 'contact', 'text', 'Format international : +32 493 52 06 96.'],
        'email'       => ['E-mail', 'contact', 'email', ''],
        'url'         => ['Site web', 'contact', 'url', 'Vide : adresse du site.'],
        'area_served' => ['Zones desservies', 'zones', 'lines', 'Une localité ou région par ligne.'],
        'same_as'     => ['Profils sociaux', 'zones', 'lines', 'Une URL par ligne (Facebook, Instagram, LinkedIn, fiche Google…).'],
        'hours'       => ['Plages horaires', 'horaires', 'hours', 'Facultatif. Sans plage complète, aucun horaire n\'est publié. Pour ajouter des plages, enregistrez : deux lignes vides réapparaissent.'],
    ];
    foreach ($fields as $id => $f) {
        add_settings_field(
            'hn_schema_' . $id,
            $f[0],
            'hn_schema_local_field',
            $page,
            'hn_schema_' . $f[1],
            ['id' => $id, 'type' => $f[2], 'help' => $f[3], 'label_for' => in_array($f[2], ['hours', 'logo'], true) ? '' : 'hn_schema_' . $id]
        );
    }
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'settings_page_hn-toolkit-config' || ! isset($_GET['tab']) || sanitize_key(wp_unslash($_GET['tab'])) !== 'schema') {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script('hn-toolkit-schema-local', plugin_dir_url(HN_TOOLKIT_FILE) . 'assets/schema-local.js', ['jquery'], HN_TOOLKIT_VERSION, true);
});

/**
 * Rendu d'un champ de la page d'options.
 *
 * @param array{id: string, type: string, help: string} $args
 */
function hn_schema_local_field(array $args): void {
    static $s = null;
    if ($s === null) {
        $s = hn_schema_local_get();
    }
    $id    = $args['id'];
    $name  = 'hn_schema_local[' . $id . ']';
    $value = $s[$id] ?? '';

    switch ($args['type']) {
        case 'type':
            $types = hn_schema_local_types();
            if (! isset($types[$value])) {
                $types = [$value => $value . ' (type personnalisé)'] + $types; // Type importé hors liste : conservé.
            }
            printf('<select name="%s" id="hn_schema_%s">', esc_attr($name), esc_attr($id));
            foreach ($types as $type => $label) {
                printf('<option value="%s" %s>%s</option>', esc_attr($type), selected($value, $type, false), esc_html($label . ' · ' . $type));
            }
            echo '</select>';
            break;

        case 'logo':
            $src = $value ? wp_get_attachment_image_url((int) $value, 'thumbnail') : '';
            ?>
            <div class="hn-schema-logo">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) (int) $value); ?>" class="hn-schema-logo-id">
                <img src="<?php echo esc_url($src ?: ''); ?>" alt="" class="hn-schema-logo-preview" style="max-width:120px;max-height:120px;display:<?php echo $src ? 'block' : 'none'; ?>;margin-bottom:8px">
                <button type="button" class="button hn-schema-logo-pick">Choisir dans la médiathèque</button>
                <button type="button" class="button-link hn-schema-logo-remove" <?php echo $src ? '' : 'hidden'; ?>>Retirer</button>
            </div>
            <?php
            break;

        case 'lines':
            printf(
                '<textarea name="%s" id="hn_schema_%s" rows="5" class="large-text code">%s</textarea>',
                esc_attr($name),
                esc_attr($id),
                esc_textarea(implode("\n", (array) $value))
            );
            break;

        case 'hours':
            hn_schema_local_hours_field((array) $value);
            break;

        default:
            printf(
                '<input type="%s" name="%s" id="hn_schema_%s" value="%s" class="regular-text">',
                esc_attr($args['type']),
                esc_attr($name),
                esc_attr($id),
                esc_attr((string) $value)
            );
    }
    if ($args['help'] !== '') {
        printf('<p class="description">%s</p>', esc_html($args['help']));
    }
}

/**
 * Plages horaires : les plages enregistrées puis deux lignes vides.
 *
 * @param array<int, array{days: string[], opens: string, closes: string}> $hours
 */
function hn_schema_local_hours_field(array $hours): void {
    $hours[] = ['days' => [], 'opens' => '', 'closes' => ''];
    $hours[] = ['days' => [], 'opens' => '', 'closes' => ''];
    ?>
    <table class="widefat striped" style="max-width:820px">
        <thead><tr><th scope="col">Jours</th><th scope="col">Ouverture</th><th scope="col">Fermeture</th></tr></thead>
        <tbody>
        <?php foreach ($hours as $i => $row):
            $base = 'hn_schema_local[hours][' . (int) $i . ']';
            ?>
            <tr>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">Jours de la plage <?php echo (int) $i + 1; ?></legend>
                        <?php foreach (hn_schema_local_days() as $day => $label): ?>
                            <label style="margin-right:8px;white-space:nowrap">
                                <input type="checkbox" name="<?php echo esc_attr($base); ?>[days][]" value="<?php echo esc_attr($day); ?>" <?php checked(in_array($day, $row['days'], true)); ?>>
                                <?php echo esc_html($label); ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                </td>
                <td><input type="time" name="<?php echo esc_attr($base); ?>[opens]" value="<?php echo esc_attr($row['opens']); ?>" aria-label="Ouverture, plage <?php echo (int) $i + 1; ?>"></td>
                <td><input type="time" name="<?php echo esc_attr($base); ?>[closes]" value="<?php echo esc_attr($row['closes']); ?>" aria-label="Fermeture, plage <?php echo (int) $i + 1; ?>"></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

/**
 * Onglet « Schéma entreprise locale ».
 */
function hn_schema_local_render(): void {
    $seo = hn_schema_local_seo_plugin();
    if ($seo === 'rankmath') {
        echo '<div class="notice notice-warning inline"><p><strong>Rank Math gère déjà le schéma.</strong> Tant que Rank Math est actif, ce module ne publie rien. Vous pouvez préparer les champs (ou les importer depuis Rank Math) avant de le désactiver.</p></div>';
    } elseif ($seo === 'slimseo') {
        echo '<div class="notice notice-info inline"><p>Slim SEO détecté : l\'entreprise remplace l\'Organization de son graphe de schéma (même @id).</p></div>';
    } else {
        echo '<div class="notice notice-info inline"><p>Aucun plugin SEO détecté : le schéma est publié seul dans l\'en-tête des pages.</p></div>';
    }
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php
        settings_fields('hn_toolkit_schema');
        do_settings_sections('hn-toolkit-schema');
        submit_button();
        ?>
    </form>

    <?php if (is_array(get_option('rank-math-options-titles'))): ?>
        <hr>
        <h2>Importer depuis Rank Math</h2>
        <p>Préremplit les champs à partir des réglages Rank Math de ce site (SEO local, graphe de connaissances, profils sociaux). Les champs que Rank Math ne renseigne pas sont conservés. Les zones desservies ne sont pas dans Rank Math.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="hn_schema_import_rankmath">
            <?php wp_nonce_field('hn_schema_import_rankmath', '_hn_nonce'); ?>
            <?php submit_button('Importer depuis Rank Math', 'secondary', 'submit', false); ?>
        </form>
    <?php endif; ?>

    <hr>
    <h2>Aperçu du JSON-LD</h2>
    <p class="description">Nœud publié avec les réglages enregistrés (les champs vides sont omis).</p>
    <pre style="max-width:820px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:12px"><?php
        echo esc_html((string) wp_json_encode(hn_schema_local_node(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    ?></pre>
    <?php
}

add_action('admin_post_hn_schema_import_rankmath', function () {
    if (! current_user_can('manage_options')) {
        wp_die('Accès refusé.', 403);
    }
    if (! wp_verify_nonce(isset($_POST['_hn_nonce']) ? sanitize_text_field(wp_unslash($_POST['_hn_nonce'])) : '', 'hn_schema_import_rankmath')) {
        wp_die('Nonce invalide, rechargez la page.', 403);
    }
    $result = hn_schema_local_import_rankmath();
    if (is_wp_error($result)) {
        add_settings_error('hn_toolkit_config', 'schema_import', $result->get_error_message(), 'error');
    } elseif (! $result['fields']) {
        add_settings_error('hn_toolkit_config', 'schema_import', 'Rank Math ne contient aucune donnée à importer.', 'warning');
    } else {
        $message = sprintf('%d champ(s) importé(s) depuis Rank Math : %s.', count($result['fields']), implode(', ', $result['fields']));
        if ($result['skipped_hours']) {
            $message .= sprintf(' %d horaire(s) illisible(s) ignoré(s), à vérifier.', $result['skipped_hours']);
        }
        add_settings_error('hn_toolkit_config', 'schema_import', $message, 'success');
    }
    set_transient('settings_errors', get_settings_errors('hn_toolkit_config'), 30);
    wp_safe_redirect(hn_toolkit_page_url('schema'));
    exit;
});
