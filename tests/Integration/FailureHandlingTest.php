<?php

declare(strict_types=1);

/** How the webservice client behaves while the shop, or a part of it, fails. */
final class FailureHandlingTest extends FakeShopTestCase
{
    public function test_a_rejected_language_lookup_is_not_repeated_on_every_call(): void
    {
        $this->failures['languages'] = 401;
        $this->api()->get_products(3);
        $this->requests = [];

        for ($i = 0; $i < 3; $i++) {
            $this->assertCount(2, $this->api()->get_products(3));
        }

        $this->assertLessThanOrEqual(1, count($this->requests));
    }

    public function test_the_key_is_not_sent_along_to_another_host(): void
    {
        $this->failures['*'] = self::redirect('http://elsewhere.test/api/products');

        $this->assertSame([], $this->api()->get_products(3));

        $this->assertSame([], preg_grep('#elsewhere\.test#', $this->urls));
        $this->assertStringContainsString('redirects to http://elsewhere.test', implode(' ', $this->api()->get_errors()));
    }

    public function test_a_redirect_within_the_shop_is_followed(): void
    {
        $this->failures['languages'] = self::redirect('https://www.shop.test/api/languages');

        $this->api()->get_products(3);

        $this->assertNotSame([], preg_grep('#^https://www\.shop\.test/#', $this->urls));
    }

    private static function redirect(string $location): array
    {
        return ['headers' => ['location' => $location], 'response' => ['code' => 301, 'message' => 'Moved'], 'body' => '', 'cookies' => []];
    }

    public function test_an_unreachable_shop_keeps_cached_products_visible_and_is_left_alone(): void
    {
        update_option('prestaspot_cache_duration', 2 * DAY_IN_SECONDS);
        $this->api()->get_products(3);
        $this->pass_time(DAY_IN_SECONDS + 1); // the language list expires, the products don't
        $this->failures['*'] = self::timeout();
        $this->requests = [];

        $first = $this->api()->get_products(3);
        $second = $this->api()->get_products(3);
        $this->api()->get_products(5); // not cached: must not wait for the shop either

        $this->assertSame('Shirt', $first[0]['name']);
        $this->assertSame('Shirt', $second[0]['name']);
        $this->assertSame(['languages'], $this->requests);

        $this->pass_time(61);
        $this->api()->get_products(3);
        $this->assertSame(2, $this->requested('languages'));
    }

    public function test_an_outage_is_not_remembered_as_shop_data(): void
    {
        $this->failures['*'] = 503;
        $during = $this->render(['category_name' => 'Men']);
        $this->failures = [];
        $this->pass_time(61);
        $after = $this->render(['category_name' => 'Men']);

        $this->assertStringNotContainsString('prestaspot-card-title', $during);
        $this->assertStringContainsString('Shirt', $after);
        $this->assertStringNotContainsString('Mug', $after);
        $this->assertStringContainsString('23.90 €', $after);
        $this->assertStringContainsString('In Stock', $after);
    }

    public function test_an_unavailable_category_list_does_not_drop_the_name_filter(): void
    {
        $this->failures['categories'] = 503;

        $html = $this->render(['category_name' => 'Men']);

        $this->assertStringNotContainsString('prestaspot-card-title', $html);
        $this->assertSame(0, $this->requested('products'));
    }

    public function test_currency_and_stock_return_a_minute_after_their_lookups_failed(): void
    {
        $this->failures = ['currencies' => 503, 'configurations' => 503];
        $during = $this->api()->get_products(3);
        $this->failures = [];
        $this->pass_time(61);
        $after = $this->api()->get_products(3);

        $this->assertSame('23.90', $during[0]['price']);
        $this->assertSame('23.90 €', $after[0]['price']);
        $this->assertSame('in_stock', $after[0]['stock_status']);
    }

    public function test_expired_products_stay_visible_while_the_shop_fails(): void
    {
        $this->api()->get_products(3);
        $this->pass_time(901); // past the default cache duration
        $this->failures['*'] = 503;

        $this->assertCount(2, $this->api()->get_products(3));
    }

    public function test_a_corrected_api_key_works_on_the_next_call(): void
    {
        $this->failures['languages'] = 401; // language id 0 whatever the key is
        update_option('prestaspot_api_key', 'WRONGKEY000000000000000000000001');
        $this->assertSame([], $this->api()->get_products(3));

        update_option('prestaspot_api_key', self::KEY);

        $this->assertCount(2, $this->api()->get_products(3));
    }

    public function test_a_web_page_instead_of_the_webservice_is_reported_and_logged(): void
    {
        $this->failures['*'] = self::response(200, '<!DOCTYPE html><title>Blog</title>');
        $log = (string)tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', $log);

        $products = $this->api()->get_products(3);
        ini_set('error_log', (string)$previous);

        $this->assertSame([], $products);
        $this->assertStringContainsString('check the shop URL', $this->notice());
        $this->assertStringContainsString('[PrestaSpot]', (string)file_get_contents($log));
    }

    public function test_an_empty_result_is_not_an_error(): void
    {
        $this->assertSame([], $this->api()->get_products(3, 99));
        $this->requests = [];
        $this->api()->get_products(3, 99);

        $this->assertSame('', $this->notice());
        $this->assertSame([], $this->requests); // cached like any other answer
    }

    public function test_a_notice_stays_until_that_data_can_be_fetched_again(): void
    {
        $this->failures['currencies'] = 503;
        $this->api()->get_products(3);
        $this->assertStringContainsString('unable to fetch currencies', $this->notice());
        $this->assertStringContainsString('unable to fetch currencies', $this->notice()); // shown, not used up

        $this->failures = [];
        $this->pass_time(61);
        $this->api()->get_products(3);

        $this->assertSame('', $this->notice());
    }

    public function test_one_error_does_not_hide_another(): void
    {
        $this->failures = ['languages' => 401, 'currencies' => 503];
        $this->api()->get_products(3);

        $notice = $this->notice();
        $this->assertStringContainsString('unable to fetch languages', $notice);
        $this->assertStringContainsString('unable to fetch currencies', $notice);
    }

    public function test_every_kind_of_data_reports_its_failure(): void
    {
        global $wpdb;

        foreach (['products', 'stock_availables', 'languages', 'currencies', 'configurations', 'categories'] as $resource) {
            foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_prestaspot%'") as $name) {
                delete_transient(substr($name, strlen('_transient_')));
            }
            $this->failures = [$resource => 503];
            $this->api()->get_products(3);
            $this->api()->get_categories();

            $this->assertStringContainsString("unable to fetch $resource", $this->notice());
        }
    }

    private function notice(): string
    {
        wp_set_current_user(1); // notices are for administrators only
        ob_start();
        (new Presta_Spot_Admin(new Presta_Spot_Settings()))->show_api_error_notice();
        return trim(wp_strip_all_tags((string)ob_get_clean()));
    }

    private function render(array $args): string
    {
        $renderer = new Presta_Spot_Renderer(new Presta_Spot_Settings(), $this->api());
        return $renderer->render($args);
    }
}
