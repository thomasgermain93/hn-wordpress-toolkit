<?php
/**
 * Schéma « entreprise locale » : données, nettoyage, construction du JSON-LD
 * et import depuis Rank Math.
 *
 * Ce fichier ne définit que des fonctions (aucun hook) : il est chargé en
 * permanence parce que les commandes WP-CLI en
 * ont besoin même quand le module est inactif. Les hooks (sortie front, page
 * d'options) sont dans includes/modules/schema-local.php.
 *
 * Données : une seule option, `hn_schema_local` (tableau, voir
 * hn_schema_local_defaults()).
 *
 * Compatible PHP 7.3+ (pas de fonctions fléchées ni de propriétés typées).
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

/**
 * Valeurs par défaut (et liste des champs reconnus) de l'option hn_schema_local.
 *
 * @return array<string, mixed>
 */
function hn_schema_local_defaults(): array {
    return [
        'type'        => 'LocalBusiness',
        'name'        => '',
        'legal_name'  => '',
        'vat_id'      => '',
        'street'      => '',
        'postal_code' => '',
        'locality'    => '',
        'region'      => '',
        'country'     => '',
        'telephone'   => '',
        'email'       => '',
        'url'         => '',
        'logo_id'     => 0,
        'latitude'    => '',
        'longitude'   => '',
        'area_served' => [],
        'same_as'     => [],
        'hours'       => [],
        'price_range' => '',
    ];
}

/**
 * Types proposés dans la liste (type schema.org => libellé).
 *
 * Un type absent de la liste mais valide (ex. « Electrician », importé de Rank
 * Math) reste accepté : voir hn_schema_local_sanitize_type().
 *
 * @return array<string, string>
 */
function hn_schema_local_types(): array {
    $types = [
        'Organization'                 => 'Organisation (sans adresse locale)',
        'LocalBusiness'                => 'Entreprise locale (générique)',
        'HomeAndConstructionBusiness'  => 'Construction et rénovation',
        'GeneralContractor'            => '— Entrepreneur général',
        'Electrician'                  => '— Électricien',
        'Plumber'                      => '— Plombier',
        'HousePainter'                 => '— Peintre en bâtiment',
        'RoofingContractor'            => '— Couvreur',
        'HVACBusiness'                 => '— Chauffage et climatisation',
        'Locksmith'                    => '— Serrurier',
        'MovingCompany'                => '— Déménageur',
        'ProfessionalService'          => 'Service professionnel',
        'AccountingService'            => 'Comptabilité',
        'LegalService'                 => 'Service juridique',
        'Attorney'                     => '— Avocat',
        'Notary'                       => '— Notaire',
        'RealEstateAgent'              => 'Agence immobilière',
        'InsuranceAgency'              => 'Agence d\'assurances',
        'MedicalBusiness'              => 'Santé',
        'MedicalClinic'                => '— Clinique, cabinet médical',
        'Dentist'                      => '— Dentiste',
        'Physician'                    => '— Médecin',
        'Optician'                     => '— Opticien',
        'Pharmacy'                     => '— Pharmacie',
        'HealthAndBeautyBusiness'      => 'Beauté et bien-être',
        'BeautySalon'                  => '— Salon de beauté',
        'HairSalon'                    => '— Coiffeur',
        'DaySpa'                       => '— Spa',
        'SportsActivityLocation'       => 'Sport',
        'ExerciseGym'                  => '— Salle de sport',
        'FoodEstablishment'            => 'Restauration',
        'Restaurant'                   => '— Restaurant',
        'Bakery'                       => '— Boulangerie',
        'CafeOrCoffeeShop'             => '— Café',
        'BarOrPub'                     => '— Bar',
        'Store'                        => 'Magasin',
        'FurnitureStore'               => '— Magasin de meubles',
        'HomeGoodsStore'               => '— Équipement de la maison',
        'ClothingStore'                => '— Vêtements',
        'GardenStore'                  => '— Jardinerie',
        'AutoDealer'                   => '— Concession automobile',
        'AutomotiveBusiness'           => 'Automobile',
        'AutoRepair'                   => '— Garage',
        'LodgingBusiness'              => 'Hébergement',
        'Hotel'                        => '— Hôtel',
        'BedAndBreakfast'              => '— Chambre d\'hôtes',
        'Campground'                   => '— Camping',
        'ChildCare'                    => 'Garde d\'enfants',
        'EducationalOrganization'      => 'Établissement d\'enseignement',
        'EntertainmentBusiness'        => 'Loisirs',
        'TravelAgency'                 => 'Agence de voyages',
        'FinancialService'             => 'Service financier',
        'EmploymentAgency'             => 'Agence d\'emploi',
        'AnimalShelter'                => 'Refuge pour animaux',
        'NGO'                          => 'ONG, association',
    ];
    /**
     * Filtre la liste des types proposés dans la page d'options.
     *
     * @param array<string, string> $types type schema.org => libellé.
     */
    return (array) apply_filters('hn_toolkit_schema_types', $types);
}

/**
 * Jours de la semaine (valeur schema.org => libellé).
 *
 * @return array<string, string>
 */
function hn_schema_local_days(): array {
    return [
        'Monday'    => 'Lundi',
        'Tuesday'   => 'Mardi',
        'Wednesday' => 'Mercredi',
        'Thursday'  => 'Jeudi',
        'Friday'    => 'Vendredi',
        'Saturday'  => 'Samedi',
        'Sunday'    => 'Dimanche',
    ];
}

/**
 * Type schema.org valide : un nom en CamelCase, sans espace.
 *
 * @param mixed $v
 */
function hn_schema_local_sanitize_type($v): string {
    $v = is_string($v) ? trim($v) : '';
    return preg_match('/^[A-Z][A-Za-z]{1,60}$/', $v) ? $v : 'LocalBusiness';
}

/**
 * Texte d'une ligne, sans balise.
 *
 * @param mixed $v
 */
function hn_schema_local_text($v): string {
    return is_scalar($v) ? trim(sanitize_text_field((string) $v)) : '';
}

/**
 * Liste de lignes : accepte un tableau ou un texte (une valeur par ligne).
 *
 * @param  mixed    $v
 * @return string[]
 */
function hn_schema_local_lines($v): array {
    if (is_string($v)) {
        $v = preg_split('/\r\n|\r|\n/', $v);
    }
    if (! is_array($v)) {
        return [];
    }
    $out = [];
    foreach ($v as $line) {
        $line = hn_schema_local_text($line);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return array_values(array_unique($out));
}

/**
 * Heure HH:MM (accepte 9:00, 09h00, 9h, 0900) ou '' si invalide.
 *
 * @param mixed $v
 */
function hn_schema_local_time($v): string {
    $v = is_scalar($v) ? trim((string) $v) : '';
    if (! preg_match('/^(\d{1,2})(?:\s*[:hH.]\s*(\d{2})?)?$/', $v, $m)
        && ! preg_match('/^(\d{2})(\d{2})$/', $v, $m)) {
        return '';
    }
    $h   = (int) $m[1];
    $min = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
    if ($h === 24 && $min === 0) {
        return '23:59';
    }
    if ($h > 23 || $min > 59) {
        return '';
    }
    return sprintf('%02d:%02d', $h, $min);
}

/**
 * Plages horaires : [['days' => string[], 'opens' => 'HH:MM', 'closes' => 'HH:MM'], ...].
 * Une plage sans jour ou sans heure valide est retirée.
 *
 * @param  mixed $v
 * @return array<int, array{days: string[], opens: string, closes: string}>
 */
function hn_schema_local_sanitize_hours($v): array {
    if (! is_array($v)) {
        return [];
    }
    $valid = array_keys(hn_schema_local_days());
    $out   = [];
    foreach ($v as $row) {
        if (! is_array($row)) {
            continue;
        }
        $days = isset($row['days']) && is_array($row['days']) ? $row['days'] : [];
        $days = array_values(array_intersect($valid, array_map('strval', $days))); // Ordre de la semaine.
        $opens  = hn_schema_local_time($row['opens'] ?? '');
        $closes = hn_schema_local_time($row['closes'] ?? '');
        if (! $days || $opens === '' || $closes === '') {
            continue;
        }
        $out[] = ['days' => $days, 'opens' => $opens, 'closes' => $closes];
    }
    return $out;
}

/**
 * Coordonnée (latitude ou longitude) ou '' si invalide.
 *
 * @param mixed $v
 */
function hn_schema_local_coord($v, float $max): string {
    $v = is_scalar($v) ? str_replace(',', '.', trim((string) $v)) : '';
    if ($v === '' || ! is_numeric($v) || abs((float) $v) > $max) {
        return '';
    }
    return (string) round((float) $v, 7);
}

/**
 * Nettoyage de l'option hn_schema_local. Idempotent : WordPress l'appelle deux
 * fois lors du premier add_option, et les commandes WP-CLI l'appellent aussi.
 *
 * @param  mixed $v
 * @return array<string, mixed>
 */
function hn_schema_local_sanitize($v): array {
    $v   = is_array($v) ? $v : [];
    $out = hn_schema_local_defaults();

    $out['type'] = hn_schema_local_sanitize_type($v['type'] ?? 'LocalBusiness');
    foreach (['name', 'legal_name', 'street', 'locality', 'region', 'telephone', 'price_range'] as $key) {
        $out[$key] = hn_schema_local_text($v[$key] ?? '');
    }
    $out['vat_id']      = strtoupper(preg_replace('/[\s.]+/', '', hn_schema_local_text($v['vat_id'] ?? '')));
    $out['postal_code'] = hn_schema_local_text($v['postal_code'] ?? '');
    $country            = hn_schema_local_text($v['country'] ?? '');
    $out['country']     = preg_match('/^[a-zA-Z]{2}$/', $country) ? strtoupper($country) : $country;

    $email        = sanitize_email(is_scalar($v['email'] ?? '') ? (string) ($v['email'] ?? '') : '');
    $out['email'] = is_email($email) ? $email : '';

    $url        = esc_url_raw(is_scalar($v['url'] ?? '') ? trim((string) ($v['url'] ?? '')) : '', ['http', 'https']);
    $out['url'] = $url;

    $out['logo_id'] = max(0, (int) ($v['logo_id'] ?? 0));

    $lat = hn_schema_local_coord($v['latitude'] ?? '', 90.0);
    $lng = hn_schema_local_coord($v['longitude'] ?? '', 180.0);
    if ($lat !== '' && $lng !== '') { // Les deux ou aucune.
        $out['latitude']  = $lat;
        $out['longitude'] = $lng;
    }

    $out['area_served'] = hn_schema_local_lines($v['area_served'] ?? []);

    $same_as = [];
    foreach (hn_schema_local_lines($v['same_as'] ?? []) as $link) {
        if (! preg_match('#^https?://[^\s/]+\.[^\s/]+#i', $link)) {
            continue; // esc_url_raw() transformerait « pas une url » en http://pasuneurl.
        }
        $link = esc_url_raw($link, ['http', 'https']);
        if ($link !== '') {
            $same_as[] = $link;
        }
    }
    $out['same_as'] = array_values(array_unique($same_as));

    $out['hours'] = hn_schema_local_sanitize_hours($v['hours'] ?? []);

    if (function_exists('mb_substr')) {
        $out['price_range'] = mb_substr($out['price_range'], 0, 100);
    }
    return $out;
}

/**
 * Réglages enregistrés, nettoyés.
 *
 * @return array<string, mixed>
 */
function hn_schema_local_get(): array {
    return hn_schema_local_sanitize(get_option('hn_schema_local', []));
}

/**
 * @id stable de l'organisation : identique à celui de Rank Math et de Slim SEO,
 * pour que leurs références (publisher, about…) restent valables.
 */
function hn_schema_local_id(string $fragment = 'organization'): string {
    return trailingslashit(home_url('/')) . '#' . $fragment;
}

/**
 * Retire récursivement les valeurs vides ('' , null, []) d'un tableau.
 *
 * @param  array<mixed> $data
 * @return array<mixed>
 */
function hn_schema_local_prune(array $data): array {
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $value = hn_schema_local_prune($value);
        }
        // Un objet réduit à son @type n'a plus de sens.
        if (is_array($value) && array_keys($value) === ['@type']) {
            $value = [];
        }
        if ($value === '' || $value === null || $value === []) {
            unset($data[$key]);
            continue;
        }
        $data[$key] = $value;
    }
    // Garder des listes JSON (pas d'objet {"0":…, "2":…}) après suppression.
    $is_list = true;
    foreach (array_keys($data) as $k) {
        if (! is_int($k)) {
            $is_list = false;
            break;
        }
    }
    return $is_list ? array_values($data) : $data;
}

/**
 * Nom du site en texte brut (blogname est stocké encodé : &#039;, &amp;).
 */
function hn_schema_local_site_name(): string {
    return html_entity_decode(wp_strip_all_tags(get_bloginfo('name')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Objet ImageObject du logo, ou [] sans logo.
 *
 * @param  array<string, mixed> $s Réglages.
 * @return array<string, mixed>
 */
function hn_schema_local_logo(array $s): array {
    if (empty($s['logo_id'])) {
        return [];
    }
    $src = wp_get_attachment_image_src((int) $s['logo_id'], 'full');
    if (! $src || empty($src[0])) {
        return [];
    }
    return [
        '@type'      => 'ImageObject',
        '@id'        => hn_schema_local_id('logo'),
        'url'        => $src[0],
        'contentUrl' => $src[0],
        'caption'    => $s['name'] !== '' ? $s['name'] : hn_schema_local_site_name(),
        'width'      => ! empty($src[1]) ? (int) $src[1] : '',
        'height'     => ! empty($src[2]) ? (int) $src[2] : '',
    ];
}

/**
 * Nœud JSON-LD de l'entreprise, sans aucune propriété vide.
 *
 * @param  array<string, mixed>|null $s Réglages (null : option enregistrée).
 * @return array<string, mixed>
 */
function hn_schema_local_node(?array $s = null): array {
    $s = $s === null ? hn_schema_local_get() : hn_schema_local_sanitize($s);

    $hours = [];
    foreach ($s['hours'] as $row) {
        $hours[] = [
            '@type'     => 'OpeningHoursSpecification',
            'dayOfWeek' => $row['days'],
            'opens'     => $row['opens'],
            'closes'    => $row['closes'],
        ];
    }

    $areas = [];
    foreach ($s['area_served'] as $area) {
        $areas[] = ['@type' => 'City', 'name' => $area];
    }

    $geo = [];
    if ($s['latitude'] !== '' && $s['longitude'] !== '') {
        $geo = [
            '@type'     => 'GeoCoordinates',
            'latitude'  => (float) $s['latitude'],
            'longitude' => (float) $s['longitude'],
        ];
    }

    $logo = hn_schema_local_logo($s);

    $node = [
        '@type'                     => $s['type'],
        '@id'                       => hn_schema_local_id(),
        'name'                      => $s['name'] !== '' ? $s['name'] : hn_schema_local_site_name(),
        'legalName'                 => $s['legal_name'],
        'vatID'                     => $s['vat_id'],
        'url'                       => $s['url'] !== '' ? $s['url'] : home_url('/'),
        'email'                     => $s['email'],
        'telephone'                 => $s['telephone'],
        'logo'                      => $logo,
        'image'                     => $logo ? ['@id' => $logo['@id']] : [],
        'address'                   => [
            '@type'           => 'PostalAddress',
            'streetAddress'   => $s['street'],
            'postalCode'      => $s['postal_code'],
            'addressLocality' => $s['locality'],
            'addressRegion'   => $s['region'],
            'addressCountry'  => $s['country'],
        ],
        'geo'                       => $geo,
        'areaServed'                => $areas,
        'sameAs'                    => $s['same_as'],
        'openingHoursSpecification' => $hours,
        'priceRange'                => $s['price_range'],
    ];

    // Propriétés propres à LocalBusiness : pas sur une simple Organization.
    if ($s['type'] === 'Organization') {
        unset($node['geo'], $node['openingHoursSpecification'], $node['priceRange']);
    }

    /**
     * Filtre le nœud LocalBusiness avant le retrait des valeurs vides.
     *
     * @param array<string, mixed> $node
     * @param array<string, mixed> $s    Réglages nettoyés.
     */
    $node = (array) apply_filters('hn_toolkit_schema_node', $node, $s);
    return hn_schema_local_prune($node);
}

/**
 * Plugin SEO qui pilote le schéma : 'rankmath', 'slimseo' ou ''.
 * À appeler au plus tôt sur plugins_loaded (les plugins SEO se chargent
 * après le Toolkit).
 */
function hn_schema_local_seo_plugin(): string {
    if (defined('RANK_MATH_VERSION') || class_exists('RankMath', false)) {
        return 'rankmath';
    }
    if (defined('SLIM_SEO_VER')) {
        return 'slimseo';
    }
    return '';
}

/**
 * Script JSON-LD autonome (cas sans plugin SEO ou schéma Slim SEO désactivé).
 * JSON_HEX_TAG encode < et > : aucune valeur ne peut fermer la balise script.
 */
function hn_schema_local_script(array $node): string {
    $data = array_merge(['@context' => 'https://schema.org'], $node);
    $json = wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    if (! $json) {
        return '';
    }
    return '<script type="application/ld+json" id="hn-toolkit-schema">' . $json . '</script>' . "\n";
}

// ─── Import Rank Math ──────────────────────────────────────────────────────

/**
 * Lit les options de Rank Math (même désactivé) et les convertit en champs
 * hn_schema_local. Seuls les champs que Rank Math renseigne sont renvoyés.
 *
 * @return array{fields: array<string, mixed>, skipped_hours: int}|null null si Rank Math n'a jamais été configuré.
 */
function hn_schema_local_from_rankmath(): ?array {
    $rm = get_option('rank-math-options-titles');
    if (! is_array($rm) || ! $rm) {
        return null;
    }
    $get = function ($key) use ($rm) {
        return isset($rm[$key]) ? $rm[$key] : '';
    };
    $f = [];

    // Type : le type métier seulement si le graphe est celui d'une entreprise.
    if ($get('knowledgegraph_type') === 'company') {
        $type      = $get('local_business_type');
        $f['type'] = is_string($type) && $type !== '' ? $type : 'Organization';
    }

    $name = $get('knowledgegraph_name') ?: $get('website_name');
    if ($name) {
        $f['name'] = $name;
    }

    $address = $get('local_address');
    if (is_array($address)) {
        $map = [
            'streetAddress'   => 'street',
            'postalCode'      => 'postal_code',
            'addressLocality' => 'locality',
            'addressRegion'   => 'region',
            'addressCountry'  => 'country',
        ];
        foreach ($map as $rm_key => $key) {
            if (! empty($address[$rm_key])) {
                $f[$key] = $address[$rm_key];
            }
        }
    }

    // Téléphone : premier numéro de la liste, sinon l'ancien champ unique.
    $phones = $get('phone_numbers');
    if (is_array($phones)) {
        foreach ($phones as $phone) {
            if (is_array($phone) && ! empty($phone['number'])) {
                $f['telephone'] = $phone['number'];
                break;
            }
        }
    }
    if (empty($f['telephone']) && $get('phone')) {
        $f['telephone'] = $get('phone');
    }

    foreach (['email' => 'email', 'url' => 'url', 'price_range' => 'price_range'] as $rm_key => $key) {
        if ($get($rm_key)) {
            $f[$key] = $get($rm_key);
        }
    }

    // Logo : par ID si la pièce jointe existe, sinon depuis l'URL.
    $logo_id = (int) $get('knowledgegraph_logo_id');
    if ($logo_id && ! wp_attachment_is_image($logo_id)) {
        $logo_id = 0;
    }
    if (! $logo_id && $get('knowledgegraph_logo')) {
        $logo_id = (int) attachment_url_to_postid((string) $get('knowledgegraph_logo'));
    }
    if ($logo_id) {
        $f['logo_id'] = $logo_id;
    }

    // Géolocalisation : « lat, long ».
    $geo = $get('geo');
    if (is_string($geo) && strpos($geo, ',') !== false) {
        $parts = array_map('trim', explode(',', $geo));
        if (count($parts) >= 2) {
            $f['latitude']  = $parts[0];
            $f['longitude'] = $parts[1];
        }
    }

    // Informations complémentaires : legalName, vatID.
    $info = $get('additional_info');
    if (is_array($info)) {
        foreach ($info as $prop) {
            if (! is_array($prop) || empty($prop['value'])) {
                continue;
            }
            $prop_type = $prop['type'] ?? 'legalName';
            if ($prop_type === 'legalName') {
                $f['legal_name'] = $prop['value'];
            } elseif ($prop_type === 'vatID') {
                $f['vat_id'] = $prop['value'];
            }
        }
    }

    // Profils sociaux, comme Rank Math les construit.
    $profiles = [];
    if ($get('social_url_facebook')) {
        $profiles[] = $get('social_url_facebook');
    }
    $twitter = $get('twitter_author_names');
    if (is_string($twitter) && $twitter !== '') {
        $profiles[] = preg_match('#^https?://#', $twitter) ? $twitter : 'https://twitter.com/' . ltrim($twitter, '@');
    }
    $more = $get('social_additional_profiles');
    if (is_string($more) && $more !== '') {
        $profiles = array_merge($profiles, preg_split('/\r\n|\r|\n/', $more));
    }
    if ($profiles) {
        $f['same_as'] = $profiles;
    }

    // Horaires : [{day: 'Monday', time: '09:00-17:00'}, …], regroupés par plage.
    $skipped = 0;
    $hours   = $get('opening_hours');
    if (is_array($hours)) {
        $by_time = [];
        foreach ($hours as $row) {
            if (! is_array($row) || empty($row['time'])) {
                continue;
            }
            $parts = preg_split('/\s*(?:-|–|—|à|to)\s*/u', trim((string) $row['time']));
            $opens  = hn_schema_local_time($parts[0] ?? '');
            $closes = hn_schema_local_time($parts[1] ?? '');
            $day    = ! empty($row['day']) ? (string) $row['day'] : 'Monday';
            if ($opens === '' || $closes === '' || ! isset(hn_schema_local_days()[$day])) {
                $skipped++;
                continue;
            }
            $by_time[$opens . '-' . $closes]['opens']  = $opens;
            $by_time[$opens . '-' . $closes]['closes'] = $closes;
            $by_time[$opens . '-' . $closes]['days'][] = $day;
        }
        if ($by_time) {
            $f['hours'] = array_values($by_time);
        }
    }

    // Ne garder que ce qui survit au nettoyage.
    $clean = hn_schema_local_sanitize($f);
    $defs  = hn_schema_local_defaults();
    $out   = [];
    foreach (array_keys($f) as $key) {
        if (isset($clean[$key]) && $clean[$key] !== $defs[$key]) {
            $out[$key] = $clean[$key];
        }
    }
    if (isset($f['type'])) {
        $out['type'] = $clean['type'];
    }
    return ['fields' => $out, 'skipped_hours' => $skipped];
}

/**
 * Applique l'import Rank Math : les champs renseignés par Rank Math remplacent
 * les valeurs actuelles, les autres sont conservés.
 *
 * @return array{fields: string[], skipped_hours: int, values: array<string, mixed>}|WP_Error
 */
function hn_schema_local_import_rankmath(bool $dry_run = false) {
    $import = hn_schema_local_from_rankmath();
    if ($import === null) {
        return new WP_Error('no_rankmath', 'Aucune option Rank Math (rank-math-options-titles) sur ce site.');
    }
    if (! $dry_run && $import['fields']) {
        update_option('hn_schema_local', hn_schema_local_sanitize(array_merge(hn_schema_local_get(), $import['fields'])));
    }
    return ['fields' => array_keys($import['fields']), 'skipped_hours' => $import['skipped_hours'], 'values' => $import['fields']];
}
