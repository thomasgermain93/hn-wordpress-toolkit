<?php
/**
 * Module « Mises à jour LW SEO ».
 *
 * Chargé uniquement quand le module est actif (option hn_module_lw_seo_updater,
 * active par défaut) et coupé par la constante HN_TOOLKIT_DISABLE_LW_SEO_UPDATER.
 *
 * LW SEO (lw-seo/lw-seo.php) n'est pas sur wordpress.org et n'embarque aucun
 * système de mise à jour. Ce module le présente à WordPress comme une mise à
 * jour classique : écran Extensions, « Voir les détails », `wp plugin update lw-seo`.
 *
 * Deux sources de version (constante HN_TOOLKIT_LW_SEO_UPDATE_MODE dans
 * wp-config.php, sinon self::DEFAULT_MODE) :
 *  - channel : manifeste validé par HN, channels/lw-seo.json dans le dépôt du
 *              Toolkit, lu sur raw.githubusercontent.com (hors quota API).
 *              Le sha256 de l'asset est vérifié avant installation.
 *  - latest  : releases/latest de lwplugins/lw-seo (API GitHub, sans jeton).
 *              Le sha256 est vérifié si GitHub fournit le digest de l'asset.
 *
 * Toujours l'asset de release lw-seo-<version>.zip, jamais le zipball.
 * LW SEO est retiré de la requête envoyée à api.wordpress.org (anti-détournement
 * de slug). Rien n'est forcé : les mises à jour automatiques restent pilotées par
 * l'interrupteur WordPress (ou WP Toolkit). Aucun filtre auto_update_plugin.
 *
 * Code compatible PHP 7.3 (version minimale du Toolkit).
 *
 * @package HN_Toolkit
 */

defined('ABSPATH') || exit;

if (defined('HN_TOOLKIT_DISABLE_LW_SEO_UPDATER') && HN_TOOLKIT_DISABLE_LW_SEO_UPDATER) {
    return;
}

/**
 * Class HN_Toolkit_LW_SEO_Updater
 */
class HN_Toolkit_LW_SEO_Updater {

    /** Mode par défaut : 'channel' (manifeste HN) ou 'latest' (release amont directe). */
    const DEFAULT_MODE = 'channel';

    const CHANNEL_URL  = 'https://raw.githubusercontent.com/thomasgermain93/hn-wordpress-toolkit/main/channels/lw-seo.json';
    const PLUGIN       = 'lw-seo/lw-seo.php';
    const SLUG         = 'lw-seo';
    const REPO         = 'lwplugins/lw-seo';
    const CACHE_KEY    = 'hn_toolkit_lw_seo_release';
    const CACHE_TTL    = 12 * HOUR_IN_SECONDS;
    const ERROR_TTL    = HOUR_IN_SECONDS;
    const HTTP_TIMEOUT = 5;

    public function init() {
        add_filter('pre_set_site_transient_update_plugins', [$this, 'inject_update']);
        add_filter('plugins_api', [$this, 'plugin_info'], 20, 3);
        add_filter('upgrader_pre_download', [$this, 'verified_download'], 10, 4);
        add_filter('upgrader_source_selection', [$this, 'fix_source_dir'], 10, 4);
        add_action('upgrader_process_complete', [$this, 'flush_cache'], 10, 2);
        add_filter('http_request_args', [$this, 'hide_from_wporg'], 10, 2);
    }

    /**
     * 'channel' or 'latest'.
     */
    public static function mode(): string {
        $mode = defined('HN_TOOLKIT_LW_SEO_UPDATE_MODE') ? (string) HN_TOOLKIT_LW_SEO_UPDATE_MODE : self::DEFAULT_MODE;
        return in_array($mode, ['channel', 'latest'], true) ? $mode : self::DEFAULT_MODE;
    }

    /**
     * Whether LW SEO is installed (active or not).
     */
    private function is_installed(): bool {
        return file_exists(WP_PLUGIN_DIR . '/' . self::PLUGIN);
    }

    /**
     * Installed version: from the transient being built, else from the file header.
     */
    private function installed_version($transient = null): string {
        if (is_object($transient) && ! empty($transient->checked[self::PLUGIN])) {
            return (string) $transient->checked[self::PLUGIN];
        }
        $data = get_file_data(WP_PLUGIN_DIR . '/' . self::PLUGIN, ['Version' => 'Version']);
        return isset($data['Version']) ? (string) $data['Version'] : '';
    }

    /**
     * Add LW SEO to the update_plugins transient when WordPress refreshes it.
     *
     * @param  object $transient
     * @return object
     */
    public function inject_update($transient) {
        if (! is_object($transient) || empty($transient->checked) || ! $this->is_installed()) {
            return $transient;
        }

        $installed = $this->installed_version($transient);
        $release   = $this->get_release();
        if ($installed === '' || ! $release) {
            return $transient;
        }

        $item = (object) [
            'id'            => 'github.com/' . self::REPO,
            'slug'          => self::SLUG,
            'plugin'        => self::PLUGIN,
            'new_version'   => $release['version'],
            'url'           => 'https://github.com/' . self::REPO,
            'package'       => $release['package'],
            'icons'         => [],
            'banners'       => [],
            'banners_rtl'   => [],
            'tested'        => $release['tested'],
            'requires'      => $release['requires'],
            'requires_php'  => $release['requires_php'],
            'compatibility' => new stdClass(),
        ];

        if (version_compare($release['version'], $installed, '>')) {
            $transient->response[self::PLUGIN] = $item;
            unset($transient->no_update[self::PLUGIN]);
        } else {
            // Listed in no_update so WordPress shows the auto-update switch.
            $item->new_version = $installed;
            $item->package     = '';
            $transient->no_update[self::PLUGIN] = $item;
            unset($transient->response[self::PLUGIN]);
        }

        return $transient;
    }

    /**
     * « Voir les détails » window.
     */
    public function plugin_info($result, $action, $args) {
        if ($action !== 'plugin_information' || ! is_object($args) || (isset($args->slug) ? $args->slug : '') !== self::SLUG) {
            return $result;
        }
        if (! $this->is_installed()) {
            return $result;
        }

        $release = $this->get_release();
        if (! $release) {
            return $result;
        }

        return (object) [
            'name'          => 'LW SEO',
            'slug'          => self::SLUG,
            'version'       => $release['version'],
            'author'        => '<a href="https://lwplugins.com">LW Plugins</a>',
            'homepage'      => 'https://github.com/' . self::REPO,
            'download_link' => $release['package'],
            'requires'      => $release['requires'],
            'tested'        => $release['tested'],
            'requires_php'  => $release['requires_php'],
            'last_updated'  => $release['published'],
            'sections'      => [
                'changelog' => $release['changelog'],
            ],
        ];
    }

    /**
     * Download the LW SEO package ourselves and check its sha256 before
     * WordPress unzips it. Mandatory in channel mode; in latest mode, done when
     * GitHub gives the asset digest. A mismatch cancels the update.
     *
     * @return bool|string|WP_Error false = let WordPress download, path = verified file.
     */
    public function verified_download($reply, $package, $upgrader, $hook_extra = []) {
        if ($reply !== false || ! is_string($package) || $package === '') {
            return $reply;
        }

        $release = $this->get_release();
        if (! $release || $package !== $release['package']) {
            return $reply;
        }

        if ($release['sha256'] === '') {
            if (self::mode() === 'channel') {
                return new WP_Error('hn_toolkit_lw_seo_no_hash', 'Mise à jour LW SEO refusée : aucune empreinte sha256 dans le canal.');
            }
            return $reply;
        }

        if (! function_exists('download_url')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        // A local path (tests, mirrors) is checked as is; otherwise download it.
        $local = ! preg_match('#^https?://#i', $package) && is_file($package);
        $file  = $local ? $package : download_url($package, 300);
        if (is_wp_error($file)) {
            return $file;
        }

        $hash = hash_file('sha256', $file);
        if (! is_string($hash) || ! hash_equals($release['sha256'], strtolower($hash))) {
            if (! $local) {
                @unlink($file); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            }
            delete_site_transient(self::CACHE_KEY);
            return new WP_Error('hn_toolkit_lw_seo_bad_hash', 'Mise à jour LW SEO refusée : l\'empreinte sha256 du fichier ne correspond pas.');
        }

        return $file;
    }

    /**
     * Keep the `lw-seo` folder name whatever the ZIP contains, so WordPress
     * replaces the active install instead of creating a second copy (and
     * deactivating the plugin). Same pattern as HN_Toolkit_Updater::fix_source_dir().
     */
    public function fix_source_dir($source, $remote_source, $upgrader, $hook_extra = []) {
        global $wp_filesystem;

        if (is_wp_error($source) || ! is_array($hook_extra) || ! isset($hook_extra['plugin']) || $hook_extra['plugin'] !== self::PLUGIN) {
            return $source;
        }

        $wanted = dirname(self::PLUGIN);
        if (untrailingslashit(basename($source)) === $wanted || ! $wp_filesystem) {
            return $source;
        }

        $new_source = trailingslashit($remote_source) . $wanted . '/';
        if (! $wp_filesystem->move(untrailingslashit($source), untrailingslashit($new_source), true)) {
            return new WP_Error('hn_toolkit_lw_seo_rename_failed', 'Impossible de renommer le dossier de la mise à jour LW SEO.');
        }

        return $new_source;
    }

    /**
     * Never send lw-seo to api.wordpress.org/plugins/update-check: if a plugin
     * with that slug is ever published there, WordPress would offer it as an
     * update over ours.
     */
    public function hide_from_wporg($args, $url) {
        if (! is_string($url) || strpos($url, '://api.wordpress.org/plugins/update-check/') === false) {
            return $args;
        }
        if (! is_array($args) || empty($args['body']['plugins']) || ! is_string($args['body']['plugins'])) {
            return $args;
        }

        $plugins = json_decode($args['body']['plugins'], true);
        if (! is_array($plugins) || ! isset($plugins['plugins'][self::PLUGIN])) {
            return $args;
        }

        unset($plugins['plugins'][self::PLUGIN]);
        if (isset($plugins['active']) && is_array($plugins['active'])) {
            $plugins['active'] = array_values(array_diff($plugins['active'], [self::PLUGIN]));
        }
        $args['body']['plugins'] = wp_json_encode($plugins);

        return $args;
    }

    /**
     * Drop the cache after LW SEO has been updated.
     */
    public function flush_cache($upgrader, $options) {
        if (
            is_array($options)
            && (isset($options['action']) ? $options['action'] : '') === 'update'
            && (isset($options['type']) ? $options['type'] : '') === 'plugin'
            && ! empty($options['plugins'])
            && in_array(self::PLUGIN, (array) $options['plugins'], true)
        ) {
            delete_site_transient(self::CACHE_KEY);
        }
    }

    // ─── Private helpers ──────────────────────────────────────────────────

    /**
     * Release to offer, cached 12 h (1 h after a failure). Silent on failure.
     *
     * @return array|null {mode, version, package, sha256, changelog, published, tested, requires, requires_php}
     */
    private function get_release() {
        $mode   = self::mode();
        $cached = get_site_transient(self::CACHE_KEY);
        if (is_array($cached) && isset($cached['mode']) && $cached['mode'] === $mode) {
            return empty($cached['version']) ? null : $cached;
        }

        $release = $mode === 'latest' ? $this->fetch_latest() : $this->fetch_channel();
        if (! $release) {
            // Non-false sentinel so the failure itself is cached.
            set_site_transient(self::CACHE_KEY, ['mode' => $mode, 'version' => ''], self::ERROR_TTL);
            return null;
        }

        $release['mode'] = $mode;
        set_site_transient(self::CACHE_KEY, $release, self::CACHE_TTL);
        return $release;
    }

    /**
     * Channel mode: HN-validated manifest.
     *
     * @return array|null
     */
    private function fetch_channel() {
        $url      = (string) apply_filters('hn_toolkit_lw_seo_channel_url', self::CHANNEL_URL);
        $response = wp_remote_get(esc_url_raw($url), ['timeout' => self::HTTP_TIMEOUT]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (! is_array($data)) {
            return null;
        }

        $version = isset($data['version']) ? (string) $data['version'] : '';
        $package = isset($data['package']) ? (string) $data['package'] : '';
        $sha256  = isset($data['sha256']) ? strtolower((string) $data['sha256']) : '';
        if (! $this->valid_version($version) || ! $this->valid_package($package, $version) || ! preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            return null;
        }

        $changelog = isset($data['changelog']) ? (string) $data['changelog'] : '';
        $page      = 'https://github.com/' . self::REPO . '/releases/tag/v' . $version;

        return [
            'version'      => $version,
            'package'      => esc_url_raw($package),
            'sha256'       => $sha256,
            'changelog'    => $this->format_changelog($changelog) . sprintf('<p><a href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url($page), esc_html('Notes de version sur GitHub')),
            'published'    => isset($data['published']) ? sanitize_text_field((string) $data['published']) : '',
            'tested'       => $this->version_field($data, 'tested'),
            'requires'     => $this->version_field($data, 'requires'),
            'requires_php' => $this->version_field($data, 'requires_php'),
        ];
    }

    /**
     * Latest mode: upstream releases/latest.
     *
     * @return array|null
     */
    private function fetch_latest() {
        $response = wp_remote_get('https://api.github.com/repos/' . self::REPO . '/releases/latest', [
            'timeout' => self::HTTP_TIMEOUT,
            'headers' => [
                'Accept'     => 'application/vnd.github+json',
                'User-Agent' => 'WordPress/' . get_bloginfo('version') . '; HN-Toolkit',
            ],
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (! is_array($data) || empty($data['tag_name']) || ! empty($data['draft']) || ! empty($data['prerelease'])) {
            return null;
        }

        $tag     = sanitize_text_field((string) $data['tag_name']);
        $version = ltrim($tag, 'vV');
        if (! $this->valid_version($version)) {
            return null;
        }

        // Only the official asset lw-seo-<version>.zip, never the zipball.
        $package = '';
        $sha256  = '';
        foreach (isset($data['assets']) && is_array($data['assets']) ? $data['assets'] : [] as $asset) {
            $url = isset($asset['browser_download_url']) ? (string) $asset['browser_download_url'] : '';
            if (isset($asset['name']) && $asset['name'] === 'lw-seo-' . $version . '.zip' && $this->valid_package($url, $version)) {
                $package = esc_url_raw($url);
                $digest  = isset($asset['digest']) ? strtolower((string) $asset['digest']) : '';
                if (preg_match('/^sha256:([a-f0-9]{64})$/', $digest, $m)) {
                    $sha256 = $m[1];
                }
                break;
            }
        }
        if ($package === '') {
            return null;
        }

        $release = [
            'version'      => $version,
            'package'      => $package,
            'sha256'       => $sha256,
            'changelog'    => $this->format_changelog(isset($data['body']) ? (string) $data['body'] : ''),
            'published'    => isset($data['published_at']) ? sanitize_text_field((string) $data['published_at']) : '',
            'tested'       => '',
            'requires'     => '',
            'requires_php' => '',
        ];

        return array_merge($release, $this->fetch_readme_headers($tag));
    }

    private function valid_version(string $version): bool {
        return (bool) preg_match('/^\d+(\.\d+){1,3}$/', $version);
    }

    /**
     * The package must be the release asset of lwplugins/lw-seo for that version.
     */
    private function valid_package(string $url, string $version): bool {
        $expected = 'https://github.com/' . self::REPO . '/releases/download/v' . $version . '/lw-seo-' . $version . '.zip';
        return $url === $expected;
    }

    private function version_field(array $data, string $key): string {
        $value = isset($data[$key]) ? (string) $data[$key] : '';
        return preg_match('/^\d+(\.\d+){0,3}$/', $value) ? $value : '';
    }

    private function format_changelog(string $text): string {
        return $text !== '' ? '<pre style="white-space:pre-wrap">' . esc_html($text) . '</pre>' : '';
    }

    /**
     * « Tested up to », « Requires at least », « Requires PHP » from the tagged readme.txt.
     * raw.githubusercontent.com is not counted in the API quota. Silent on failure.
     *
     * @return array
     */
    private function fetch_readme_headers(string $tag): array {
        $response = wp_remote_get('https://raw.githubusercontent.com/' . self::REPO . '/' . rawurlencode($tag) . '/readme.txt', [
            'timeout' => self::HTTP_TIMEOUT,
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return [];
        }

        $head    = substr((string) wp_remote_retrieve_body($response), 0, 4096);
        $fields  = ['tested' => 'Tested up to', 'requires' => 'Requires at least', 'requires_php' => 'Requires PHP'];
        $headers = [];
        foreach ($fields as $key => $label) {
            if (preg_match('/^' . preg_quote($label, '/') . ':\s*([0-9.]+)\s*$/mi', $head, $m)) {
                $headers[$key] = $m[1];
            }
        }
        return $headers;
    }
}

// Outside is_admin() so `wp plugin update` and background auto-updates see it.
add_action('init', function () {
    (new HN_Toolkit_LW_SEO_Updater())->init();
});
