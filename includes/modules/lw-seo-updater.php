<?php
/**
 * Module « Mises à jour LW SEO ».
 *
 * Chargé uniquement quand le module est actif (option hn_module_lw_seo_updater,
 * active par défaut) et coupé par la constante HN_TOOLKIT_DISABLE_LW_SEO_UPDATER.
 *
 * LW SEO (lw-seo/lw-seo.php) n'est pas sur wordpress.org et n'embarque aucun
 * système de mise à jour. Ce module lit la dernière release GitHub de
 * lwplugins/lw-seo et la présente à WordPress comme une mise à jour classique :
 * écran Extensions, « Voir les détails », `wp plugin update lw-seo`.
 *
 * Rien n'est forcé : les mises à jour automatiques restent pilotées par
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

    const PLUGIN      = 'lw-seo/lw-seo.php';
    const SLUG        = 'lw-seo';
    const REPO        = 'lwplugins/lw-seo';
    const CACHE_KEY   = 'hn_toolkit_lw_seo_release';
    const CACHE_TTL   = 12 * HOUR_IN_SECONDS;
    const ERROR_TTL   = HOUR_IN_SECONDS;
    const HTTP_TIMEOUT = 5;

    public function init() {
        add_filter('pre_set_site_transient_update_plugins', [$this, 'inject_update']);
        add_filter('plugins_api', [$this, 'plugin_info'], 20, 3);
        add_filter('upgrader_source_selection', [$this, 'fix_source_dir'], 10, 4);
        add_action('upgrader_process_complete', [$this, 'flush_cache'], 10, 2);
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
     * Latest release, cached 12 h (1 h after a failure). Never throws, never blocks long.
     *
     * @return array|null {version, package, changelog, published, tested, requires, requires_php}
     */
    private function get_release() {
        $cached = get_site_transient(self::CACHE_KEY);
        if (is_array($cached)) {
            return empty($cached['version']) ? null : $cached;
        }

        $release = $this->fetch_release();
        if (! $release) {
            // Non-false sentinel so the failure itself is cached.
            set_site_transient(self::CACHE_KEY, ['version' => ''], self::ERROR_TTL);
            return null;
        }

        set_site_transient(self::CACHE_KEY, $release, self::CACHE_TTL);
        return $release;
    }

    /**
     * @return array|null
     */
    private function fetch_release() {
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
        if (! preg_match('/^\d+(\.\d+){1,3}$/', $version)) {
            return null;
        }

        // Only the official asset: lw-seo-<version>.zip from this repo's releases.
        $package  = '';
        $expected = 'https://github.com/' . self::REPO . '/releases/download/';
        foreach (isset($data['assets']) && is_array($data['assets']) ? $data['assets'] : [] as $asset) {
            $name = isset($asset['name']) ? (string) $asset['name'] : '';
            $url  = isset($asset['browser_download_url']) ? (string) $asset['browser_download_url'] : '';
            if ($name === 'lw-seo-' . $version . '.zip' && strpos($url, $expected) === 0) {
                $package = esc_url_raw($url);
                break;
            }
        }
        if ($package === '') {
            return null;
        }

        $body    = isset($data['body']) ? (string) $data['body'] : '';
        $release = [
            'version'      => $version,
            'package'      => $package,
            'changelog'    => $body !== '' ? '<pre style="white-space:pre-wrap">' . esc_html($body) . '</pre>' : '',
            'published'    => isset($data['published_at']) ? sanitize_text_field((string) $data['published_at']) : '',
            'tested'       => '',
            'requires'     => '',
            'requires_php' => '',
        ];

        return array_merge($release, $this->fetch_readme_headers($tag));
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
