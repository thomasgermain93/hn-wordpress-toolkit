<?php
/**
 * Commandes WP-CLI du schéma entreprise locale : `wp hn-toolkit schema …`.
 *
 * Chargées dès que WP-CLI tourne, même si le module est inactif, pour pouvoir
 * préparer et activer le schéma sur tout le parc par script.
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

/**
 * Gère le schéma entreprise locale (LocalBusiness) du HN Toolkit.
 *
 * ## EXAMPLES
 *
 *     wp hn-toolkit schema import-rankmath --dry-run
 *     wp hn-toolkit schema set telephone "+32 493 52 06 96"
 *     wp hn-toolkit schema set area_served '["Namur","Dinant"]'
 *     wp hn-toolkit schema set --data='{"type":"Electrician","price_range":"€€"}'
 *     wp hn-toolkit schema enable
 *     wp hn-toolkit schema preview
 */
class HN_Toolkit_Schema_CLI {

    /**
     * Affiche les réglages (tous, ou un champ).
     *
     * ## OPTIONS
     *
     * [<field>]
     * : Champ à afficher (type, name, legal_name, vat_id, street, postal_code, locality, region, country, telephone, email, url, logo_id, latitude, longitude, area_served, same_as, hours, price_range).
     *
     * [--format=<format>]
     * : Format de sortie.
     * ---
     * default: json
     * options:
     *   - json
     *   - yaml
     * ---
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc
     */
    public function get($args, $assoc) {
        $settings = hn_schema_local_get();
        $format   = $assoc['format'] ?? 'json';
        if (! empty($args[0])) {
            if (! array_key_exists($args[0], $settings)) {
                WP_CLI::error(sprintf('Champ inconnu : %s.', $args[0]));
            }
            $value = $settings[$args[0]];
            WP_CLI::line(is_array($value) ? (string) wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $value);
            return;
        }
        if ($format === 'yaml') {
            WP_CLI::print_value($settings, ['format' => 'yaml']);
            return;
        }
        WP_CLI::line((string) wp_json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Modifie un champ, ou plusieurs à la fois en JSON. Les autres champs sont conservés.
     *
     * ## OPTIONS
     *
     * [<field>]
     * : Champ à modifier.
     *
     * [<value>]
     * : Nouvelle valeur. Pour area_served et same_as : tableau JSON ou une valeur par ligne. Pour hours : tableau JSON [{"days":["Monday"],"opens":"09:00","closes":"17:00"}]. Valeur vide : efface le champ.
     *
     * [--data=<json>]
     * : Objet JSON de champs à fusionner (WP-CLI réserve --json), à la place de <field> <value>.
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc
     */
    public function set($args, $assoc) {
        $defaults = hn_schema_local_defaults();
        if (isset($assoc['data'])) {
            $changes = json_decode((string) $assoc['data'], true);
            if (! is_array($changes)) {
                WP_CLI::error('--data doit être un objet JSON valide.');
            }
        } else {
            if (count($args) < 1) {
                WP_CLI::error('Indiquez <field> <value> ou --data.');
            }
            $value = $args[1] ?? '';
            if (in_array($args[0], ['area_served', 'same_as', 'hours'], true)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                } elseif ($args[0] === 'hours' && trim($value) !== '') {
                    WP_CLI::error('hours attend un tableau JSON.');
                }
            }
            $changes = [$args[0] => $value];
        }

        $unknown = array_diff(array_keys($changes), array_keys($defaults));
        if ($unknown) {
            WP_CLI::error(sprintf('Champ(s) inconnu(s) : %s.', implode(', ', $unknown)));
        }

        $new = hn_schema_local_sanitize(array_merge(hn_schema_local_get(), $changes));
        update_option('hn_schema_local', $new);

        foreach (array_keys($changes) as $key) {
            $given = $changes[$key];
            $empty = $given === '' || $given === '0' || $given === 0 || $given === [] || $given === null;
            if (! $empty && $new[$key] === $defaults[$key] && $key !== 'type') {
                WP_CLI::warning(sprintf('%s : valeur invalide, champ vidé.', $key));
            }
        }
        WP_CLI::success(sprintf('Enregistré : %s.', implode(', ', array_keys($changes))));
    }

    /**
     * Préremplit les champs depuis les options de Rank Math (rank-math-options-titles), même si Rank Math est désactivé.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Affiche ce qui serait importé, sans rien enregistrer.
     *
     * @subcommand import-rankmath
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc
     */
    public function import_rankmath($args, $assoc) {
        $dry    = ! empty($assoc['dry-run']);
        $result = hn_schema_local_import_rankmath($dry);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        if (! $result['fields']) {
            WP_CLI::warning('Rank Math ne contient aucune donnée à importer.');
            return;
        }
        WP_CLI::line((string) wp_json_encode($result['values'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($result['skipped_hours']) {
            WP_CLI::warning(sprintf('%d horaire(s) Rank Math illisible(s), ignoré(s).', $result['skipped_hours']));
        }
        WP_CLI::success(sprintf('%s %d champ(s) : %s.', $dry ? 'À importer :' : 'Importé :', count($result['fields']), implode(', ', $result['fields'])));
    }

    /**
     * Affiche le nœud JSON-LD généré avec les réglages actuels.
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc
     */
    public function preview($args, $assoc) {
        WP_CLI::line((string) wp_json_encode(hn_schema_local_node(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Active le module « Schéma entreprise locale ».
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc
     */
    public function enable($args, $assoc) {
        update_option('hn_module_schema_local', true);
        WP_CLI::success('Module activé.' . (hn_schema_local_seo_plugin() === 'rankmath' ? ' Rank Math est actif : rien ne sera publié tant qu\'il le reste.' : ''));
    }

    /**
     * Désactive le module « Schéma entreprise locale » (les réglages sont conservés).
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc
     */
    public function disable($args, $assoc) {
        update_option('hn_module_schema_local', false);
        WP_CLI::success('Module désactivé.');
    }
}

WP_CLI::add_command('hn-toolkit schema', 'HN_Toolkit_Schema_CLI');
