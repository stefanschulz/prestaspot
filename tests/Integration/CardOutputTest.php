<?php

declare(strict_types=1);

/** The markup of the product cards. */
final class CardOutputTest extends FakeShopTestCase
{
    private const HINT = 'Check the PrestaSpot settings';

    public function test_a_product_without_image_has_one_text_column_in_the_list(): void
    {
        $this->data['products'][1]['id_default_image'] = '';

        $html = do_shortcode('[prestaspot view_mode="list" layout="name_image_description"]');

        $items = array_slice(explode('<div class="prestaspot-list-item">', $html), 1);
        $this->assertCount(2, $items);
        $this->assertSame(2, substr_count($items[0], 'class="prestaspot-list-item-text"'));
        $this->assertSame(1, substr_count($items[1], 'class="prestaspot-list-item-text"'));
    }

    public function test_paragraphs_and_lists_in_a_description_stay_apart(): void
    {
        $this->data['products'][0]['description_short'] = "<p>Erster Satz.</p><p>Zweiter Satz.</p>\r\n<ul><li>Rot</li><li>Blau</li></ul>";
        $this->data['products'][1]['description_short'] = '<h3>Maße</h3><div>10 cm<br>20 cm<br />30 cm</div><p><strong>Fett</strong>druck</p>';

        $products = $this->api()->get_products(3);

        $this->assertSame('Erster Satz. Zweiter Satz. Rot Blau', $products[0]['description']);
        $this->assertSame('Maße 10 cm 20 cm 30 cm Fettdruck', $products[1]['description']);
    }

    public function test_visitors_are_never_pointed_to_the_settings(): void
    {
        wp_set_current_user(0);
        $this->failures['products'] = 503;

        $html = do_shortcode('[prestaspot]');

        $this->assertStringContainsString('No products to display.', $html);
        $this->assertStringNotContainsString(self::HINT, $html);
    }

    public function test_administrators_get_the_hint_only_if_something_is_wrong(): void
    {
        wp_set_current_user(1);
        $this->data['products'] = [];
        $this->assertStringNotContainsString(self::HINT, do_shortcode('[prestaspot]'));

        $this->failures['products'] = 503;
        $this->assertStringContainsString(self::HINT, do_shortcode('[prestaspot product_count="2"]'));

        update_option('prestaspot_api_key', '');
        $this->assertStringContainsString(self::HINT, do_shortcode('[prestaspot]'));
    }
}
