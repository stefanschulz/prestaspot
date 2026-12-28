<?php
/**
 * PrestaSpot Card Renderer
 *
 * Shared rendering used by both the shortcode and the Gutenberg block, so
 * the two entry points never drift out of sync.
 *
 * @package PrestaSpot
 */

if (!defined('ABSPATH')) {
    exit;
}

class Presta_Spot_Renderer
{
    private Presta_Spot_Settings $settings;
    private Presta_Spot_Api $api;

    public function __construct(Presta_Spot_Settings $settings, Presta_Spot_Api $api)
    {
        $this->settings = $settings;
        $this->api = $api;
    }

    /**
     * @param array{product_count?: ?int, category_id?: ?int, category_name?: ?string, language_id?: ?int, language?: ?string, columns?: ?int, show_image?: bool, show_name?: bool, show_description?: bool, show_price?: bool, show_stock_status?: bool, price_position?: ?string, on_sale?: bool, sort?: ?string, layout?: ?string, view_mode?: ?string, link_text?: ?string, link_style?: ?string, button_color?: ?string, sale_badge_color?: ?string} $args
     */
    public function render(array $args): string
    {
        $settings = $this->settings->get_all();

        $product_count = !empty($args['product_count']) ? absint($args['product_count']) : $settings[Presta_Spot_Settings::PRODUCT_COUNT];
        $category_id = absint($args['category_id'] ?? 0);
        // category_id wins if both are given. Null: the category list is unavailable.
        if (0 === $category_id && !empty($args['category_name'])) {
            $category_id = $this->api->resolve_category_id_by_name((string)$args['category_name']);
        }
        $language_id = absint($args['language_id'] ?? 0);
        // language_id wins if both are given; 0 (unresolved) falls through to automatic detection.
        if (0 === $language_id && !empty($args['language'])) {
            $language_id = $this->api->resolve_language_id_by_code((string)$args['language']);
        }
        $on_sale = !empty($args['on_sale']);
        $sort = !empty($args['sort']) && in_array($args['sort'], Presta_Spot_Settings::SORTS, true)
            ? $args['sort']
            : $settings[Presta_Spot_Settings::SORT];
        if (Presta_Spot_Settings::SORT_SHOP_DEFAULT === $sort) {
            $sort = Presta_Spot_Settings::SORT_DEFAULT;
        }
        $columns = !empty($args['columns']) ? absint($args['columns']) : $settings[Presta_Spot_Settings::COLUMNS];
        $show_image = array_key_exists('show_image', $args) ? (bool)$args['show_image'] : $settings[Presta_Spot_Settings::SHOW_IMAGE];
        $show_name = array_key_exists('show_name', $args) ? (bool)$args['show_name'] : $settings[Presta_Spot_Settings::SHOW_NAME];
        $show_description = array_key_exists('show_description', $args) ? (bool)$args['show_description'] : $settings[Presta_Spot_Settings::SHOW_DESCRIPTION];
        $show_price = array_key_exists('show_price', $args) ? (bool)$args['show_price'] : $settings[Presta_Spot_Settings::SHOW_PRICE];
        $show_stock_status = array_key_exists('show_stock_status', $args) ? (bool)$args['show_stock_status'] : $settings[Presta_Spot_Settings::SHOW_STOCK_STATUS];
        $price_position = !empty($args['price_position']) && in_array($args['price_position'], Presta_Spot_Settings::PRICE_POSITIONS, true)
            ? $args['price_position']
            : $settings[Presta_Spot_Settings::PRICE_POSITION];
        $layout = !empty($args['layout']) ? $args['layout'] : $settings[Presta_Spot_Settings::LAYOUT];
        $element_order = Presta_Spot_Settings::get_layout_element_order($layout);
        // Price isn't part of the layout picker; spliced in after name/description instead.
        $price_anchor = Presta_Spot_Settings::PRICE_POSITION_AFTER_DESCRIPTION === $price_position ? 'description' : 'name';
        array_splice($element_order, array_search($price_anchor, $element_order, true) + 1, 0, array('price'));
        // Stock status always sits right after price - not independently positionable.
        array_splice($element_order, array_search('price', $element_order, true) + 1, 0, array('stock'));
        $view_mode = !empty($args['view_mode']) && in_array($args['view_mode'], Presta_Spot_Settings::VIEW_MODES, true)
            ? $args['view_mode']
            : $settings[Presta_Spot_Settings::VIEW_MODE];
        // '' (both instance and setting unset) is resolved to the built-in
        // translated label by the template, not here - see product-cards.php.
        $link_text = !empty($args['link_text']) ? $args['link_text'] : $settings[Presta_Spot_Settings::LINK_TEXT];
        $link_style = !empty($args['link_style']) && in_array($args['link_style'], Presta_Spot_Settings::LINK_STYLES, true)
            ? $args['link_style']
            : $settings[Presta_Spot_Settings::LINK_STYLE];
        $button_color = !empty($args['button_color'])
            ? (Presta_Spot_Settings::resolve_hex_color((string)$args['button_color']) ?: $settings[Presta_Spot_Settings::BUTTON_COLOR])
            : $settings[Presta_Spot_Settings::BUTTON_COLOR];
        $sale_badge_color = !empty($args['sale_badge_color'])
            ? (Presta_Spot_Settings::resolve_hex_color((string)$args['sale_badge_color']) ?: $settings[Presta_Spot_Settings::SALE_BADGE_COLOR])
            : $settings[Presta_Spot_Settings::SALE_BADGE_COLOR];

        // Without the list a name filter can't be applied: show nothing rather than everything.
        $products = null === $category_id ? array() : $this->api->get_products($product_count, $category_id, $on_sale, $sort, $language_id);
        $show_settings_hint = empty($products) && $this->needs_settings_hint($settings);

        ob_start();
        include PRESTASPOT_PLUGIN_DIR . 'templates/product-cards.php';
        return ob_get_clean();
    }

    // Only for those who can act on it, and only if something actually is wrong.
    private function needs_settings_hint(array $settings): bool
    {
        if (!current_user_can('manage_options')) {
            return false;
        }
        $needed = '' === $settings[Presta_Spot_Settings::SHOP_URL]
            || '' === $settings[Presta_Spot_Settings::API_KEY]
            || array() !== $this->api->get_errors();
        if ($needed && !defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // page caches must not serve the hint to visitors
        }

        return $needed;
    }

    /**
     * Picks readable button text color (black/white) for an admin-configured
     * background, so contrast can't regress no matter what color is set.
     */
    public static function get_contrasting_text_color(string $hex_color): string
    {
        $hex = ltrim($hex_color, '#');
        if (3 === strlen($hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $brightness = ($r * 299 + $g * 587 + $b * 114) / 1000;
        return $brightness > 128 ? '#000000' : '#ffffff';
    }
}
