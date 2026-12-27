<?php

declare(strict_types=1);

/** The markup of the product cards. */
final class CardOutputTest extends FakeShopTestCase
{
    public function test_a_product_without_image_has_one_text_column_in_the_list(): void
    {
        $this->data['products'][1]['id_default_image'] = '';

        $html = do_shortcode('[prestaspot view_mode="list" layout="name_image_description"]');

        $items = array_slice(explode('<div class="prestaspot-list-item">', $html), 1);
        $this->assertCount(2, $items);
        $this->assertSame(2, substr_count($items[0], 'class="prestaspot-list-item-text"'));
        $this->assertSame(1, substr_count($items[1], 'class="prestaspot-list-item-text"'));
    }
}
