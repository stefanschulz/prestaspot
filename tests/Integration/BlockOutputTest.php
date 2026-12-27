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

    private function block(array $attributes): string
    {
        return do_blocks('<!-- wp:prestaspot/product-list ' . serialize_block_attributes($attributes) . ' /-->');
    }
}
