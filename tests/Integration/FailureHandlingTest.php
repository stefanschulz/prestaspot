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
}
