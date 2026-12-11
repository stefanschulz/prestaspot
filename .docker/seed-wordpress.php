<?php
/**
 * Run by setup.sh inside the wordpress container: installs WordPress if
 * needed, activates PrestaSpot, points it at the dev shop and creates the
 * manual test pages from fixtures/pages.json. Existing pages are left alone.
 */

if ('cli' !== PHP_SAPI) {
    exit;
}

define('WP_INSTALLING', true);
// wp_install() derives the site URL from the request.
$_SERVER['HTTP_HOST'] = 'prestaspot.localhost';
$_SERVER['REQUEST_URI'] = '/';

require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if (!is_blog_installed()) {
    wp_install('PrestaSpot Test', 'admin', 'admin@example.com', false, '', 'Admin1234!secure');
    echo "WordPress installed.\n";
}

update_option('siteurl', 'http://prestaspot.localhost');
update_option('home', 'http://prestaspot.localhost');
update_option('permalink_structure', '');

$result = activate_plugin('prestaspot/prestaspot.php');
if (is_wp_error($result)) {
    fwrite(STDERR, 'Could not activate PrestaSpot: ' . $result->get_error_message() . "\n");
    exit(1);
}

update_option('prestaspot_shop_url', 'http://host.docker.internal:8171');
update_option('prestaspot_api_key', getenv('PRESTASPOT_TEST_API_KEY') ?: 'GTT75HR58LMXV22EKVRVWAKDLVGXLIR9');

// As the admin, so the block comments aren't run through KSES.
wp_set_current_user(1);

$pages = json_decode(file_get_contents(__DIR__ . '/fixtures/pages.json'), true, 512, JSON_THROW_ON_ERROR);
$created = 0;
foreach ($pages as $page) {
    if (get_posts(array('post_type' => 'page', 'post_status' => 'any', 'title' => $page['title'], 'numberposts' => 1))) {
        continue;
    }
    $id = wp_insert_post(wp_slash(array(
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_title' => $page['title'],
        'post_content' => $page['content'],
    )), true);
    if (is_wp_error($id)) {
        fwrite(STDERR, "Could not create '{$page['title']}': " . $id->get_error_message() . "\n");
        exit(1);
    }
    $created++;
}

echo "PrestaSpot active; $created test page(s) created.\n";
