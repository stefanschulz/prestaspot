<?php

declare(strict_types=1);

final class UninstallTest extends IntegrationTestCase
{
    public function test_deleting_the_plugin_leaves_nothing_behind_on_any_site(): void
    {
        $sites = [get_current_blog_id()];
        if (is_multisite()) {
            $sites[] = self::factory()->blog->create();
        }
        foreach ($sites as $site) {
            $this->on_site($site, function (): void {
                update_option('prestaspot_api_key', 'TESTKEY');
                update_option('prestaspot_installed_version', '0.0.1');
                set_transient('prestaspot_products_v2_abc', ['x'], 60);
                set_transient('prestaspot_currency_abc_last', ['x']);
                update_option('unrelated_prestaspot_note', 'keep');
            });
        }
        $this->assertNotEmpty($this->stored());

        if (!defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'prestaspot/prestaspot.php');
        }
        require PRESTASPOT_PLUGIN_DIR . 'uninstall.php';

        foreach ($sites as $site) {
            $this->on_site($site, function (): void {
                $this->assertSame([], $this->stored());
                $this->assertFalse(get_option('prestaspot_api_key'));
                $this->assertFalse(get_transient('prestaspot_products_v2_abc'));
                $this->assertSame('keep', get_option('unrelated_prestaspot_note'));
            });
        }
    }

    private function on_site(int $site, Closure $callback): void
    {
        if (is_multisite()) {
            switch_to_blog($site);
        }
        $callback();
        if (is_multisite()) {
            restore_current_blog();
        }
    }

    /** @return string[] */
    private function stored(): array
    {
        global $wpdb;

        return $wpdb->get_col(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'prestaspot\\_%'
            OR option_name LIKE '\\_transient\\_prestaspot\\_%' OR option_name LIKE '\\_transient\\_timeout\\_prestaspot\\_%'"
        );
    }
}
