<?php

declare(strict_types=1);

/** What a saved block and the shortcode put on the page. */
final class BlockOutputTest extends FakeShopTestCase
{
    private const THEME_COLOR = 'var(--theme-palette-color-1, #2872fa)';

    public function test_a_theme_color_with_a_hex_fallback_reaches_block_and_shortcode(): void
    {
        $block = $this->block(['linkStyle' => 'button', 'buttonColor' => self::THEME_COLOR, 'saleBadgeColor' => self::THEME_COLOR]);
        $shortcode = do_shortcode('[prestaspot link_style="button" button_color="' . self::THEME_COLOR . '"]');

        $expected = 'style="background-color: #2872fa; color: #ffffff;"';
        $this->assertStringContainsString($expected, $block);
        $this->assertStringContainsString($expected, $shortcode);
    }

    public function test_the_block_carries_alignment_and_custom_class(): void
    {
        $html = $this->block(['align' => 'full', 'className' => 'my-class']);

        $this->assertMatchesRegularExpression('/^<div class="[^"]*\balignfull\b[^"]*"/', trim($html));
        $this->assertMatchesRegularExpression('/^<div class="[^"]*\bmy-class\b[^"]*"/', trim($html));
        $this->assertStringContainsString('wp-block-prestaspot-product-list', $html);
    }

    public function test_the_shortcode_has_no_wrapper(): void
    {
        $this->assertStringStartsWith('<div class="prestaspot-grid"', trim(do_shortcode('[prestaspot]')));
    }

    public function test_the_editor_gets_the_global_values_for_new_blocks(): void
    {
        update_option('prestaspot_product_count', 2);
        update_option('prestaspot_show_price', 0);
        update_option('prestaspot_link_style', 'button');
        update_option('prestaspot_sort', 'price_desc');

        do_action('enqueue_block_editor_assets');
        $script = implode('', (array)wp_scripts()->get_data('prestaspot-product-list-editor-script', 'before'));

        foreach (['"productCount":2', '"showPrice":false', '"linkStyle":"button"', '"sort":"price_desc"'] as $value) {
            $this->assertStringContainsString($value, $script);
        }
        $this->assertStringNotContainsString(self::KEY, $script);
        $this->assertStringNotContainsString('shop.test', $script);
        $this->assertStringNotContainsString('linkText', $script); // an empty one keeps following the setting
    }

    public function test_the_shop_order_can_be_chosen_while_a_global_sort_is_set(): void
    {
        update_option('prestaspot_sort', 'price_desc');

        $this->block(['sort' => '']);
        $this->block(['sort' => 'shop_default']);

        $lists = array_values(preg_grep('#/api/products\?#', $this->urls));
        $this->assertCount(2, $lists);
        $this->assertStringContainsString('sort=', $lists[0]);
        $this->assertStringNotContainsString('sort=', $lists[1]);
    }

    public function test_a_block_saved_without_attributes_ignores_later_global_changes(): void
    {
        $before = $this->block([]);
        update_option('prestaspot_product_count', 1);
        update_option('prestaspot_show_price', 0);
        update_option('prestaspot_link_style', 'button');

        $this->assertSame($before, $this->block([]));
    }

    private function block(array $attributes): string
    {
        $json = $attributes ? serialize_block_attributes($attributes) . ' ' : '';
        return do_blocks('<!-- wp:prestaspot/product-list ' . $json . '/-->');
    }
}
