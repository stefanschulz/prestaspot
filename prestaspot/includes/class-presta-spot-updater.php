<?php
/**
 * Updates from the-loom.de.
 *
 * @package PrestaSpot
 */

if (!defined('ABSPATH')) {
    exit;
}

class Presta_Spot_Updater
{
    private const SLUG = 'prestaspot';
    private const BASE_URL = 'https://www.the-loom.de/extensions/prestaspot/';

    public static function setup(): void
    {
        add_filter('update_plugins_www.the-loom.de', [self::class, 'check_update'], 10, 3);
        add_filter('plugins_api', [self::class, 'plugin_information'], 10, 3);
        add_filter('upgrader_pre_download', [self::class, 'verified_download'], 10, 4);
    }

    /**
     * @param array|false $update
     * @param array       $plugin_data
     * @param string      $plugin_file
     * @return array|false
     */
    public static function check_update($update, $plugin_data, $plugin_file)
    {
        if ($plugin_file !== self::plugin_file()) {
            return $update;
        }
        $manifest = self::fetch_manifest();
        if (null === $manifest) {
            return $update;
        }
        return [
            'id' => self::BASE_URL,
            'slug' => self::SLUG,
            'version' => $manifest['version'],
            'url' => $manifest['url'],
            'package' => $manifest['package'],
            'requires' => $manifest['requires'],
            'requires_php' => $manifest['requires_php'],
            'tested' => $manifest['tested'],
            'sha256' => $manifest['sha256'],
        ];
    }

    /**
     * Downloads our own update and compares it with the announced checksum.
     *
     * @param false|string|WP_Error $reply
     * @param string                $package
     * @param object                $upgrader
     * @param array                 $hook_extra
     * @return false|string|WP_Error
     */
    public static function verified_download($reply, $package, $upgrader, $hook_extra = [])
    {
        if (false !== $reply || ($hook_extra['plugin'] ?? '') !== self::plugin_file()) {
            return $reply;
        }
        // The entry WordPress took the package from, so both belong together.
        $updates = get_site_transient('update_plugins');
        $update = $updates->response[self::plugin_file()] ?? null;
        if (($update->package ?? '') !== $package || empty($update->sha256)) {
            return new WP_Error('prestaspot_no_checksum', __('No checksum for this package. Please check for updates again.', 'prestaspot'));
        }
        $file = download_url($package, 300);
        if (is_wp_error($file)) {
            return $file;
        }
        if (!hash_equals(strtolower($update->sha256), (string) hash_file('sha256', $file))) {
            wp_delete_file($file);
            return new WP_Error('prestaspot_checksum', __('The downloaded package does not match its checksum.', 'prestaspot'));
        }
        return $file;
    }

    /**
     * Data for the "View details" modal.
     *
     * @param false|object|array $result
     * @param string             $action
     * @param object             $args
     * @return false|object|array
     */
    public static function plugin_information($result, $action, $args)
    {
        if ('plugin_information' !== $action || self::SLUG !== ($args->slug ?? '')) {
            return $result;
        }
        $manifest = self::fetch_manifest();
        if (null === $manifest) {
            return $result;
        }
        return (object) [
            'name' => $manifest['name'],
            'slug' => self::SLUG,
            'version' => $manifest['version'],
            'requires' => $manifest['requires'],
            'requires_php' => $manifest['requires_php'],
            'tested' => $manifest['tested'],
            'download_link' => $manifest['package'],
            'sections' => ['changelog' => wp_kses_post($manifest['changelog'])],
        ];
    }

    private static function plugin_file(): string
    {
        return plugin_basename(PRESTASPOT_PLUGIN_DIR . 'prestaspot.php');
    }

    private static function fetch_manifest(): ?array
    {
        $response = wp_remote_get(self::BASE_URL . 'update.json');
        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            return null;
        }

        $manifest = [];
        foreach (['name', 'version', 'url', 'package', 'requires', 'requires_php', 'tested', 'changelog', 'sha256'] as $key) {
            $manifest[$key] = is_string($data[$key] ?? null) ? $data[$key] : '';
        }

        // Never install a package from anywhere else, or one that can't be verified.
        if ('' === $manifest['version'] || !str_starts_with($manifest['package'], self::BASE_URL)
            || !preg_match('/^[0-9a-f]{64}$/i', $manifest['sha256'])) {
            return null;
        }
        $manifest['name'] = $manifest['name'] ?: 'PrestaSpot';
        $manifest['url'] = $manifest['url'] ?: self::BASE_URL;

        return $manifest;
    }
}
