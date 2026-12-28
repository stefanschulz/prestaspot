<?php
/**
 * Removes everything PrestaSpot stored, the API key included. WordPress runs
 * this on "Delete", not on deactivation; the plugin itself isn't loaded.
 *
 * @package PrestaSpot
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function prestaspot_delete_site_data(): void
{
    global $wpdb;

    $names = $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('prestaspot_') . '%',
        $wpdb->esc_like('_transient_prestaspot_') . '%',
        $wpdb->esc_like('_transient_timeout_prestaspot_') . '%'
    ));
    // Transients in an external object cache can't be listed; they expire on their own.
    foreach ($names as $name) {
        delete_option($name);
    }
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $prestaspot_site_id) {
        switch_to_blog($prestaspot_site_id);
        prestaspot_delete_site_data();
        restore_current_blog();
    }
} else {
    prestaspot_delete_site_data();
}
