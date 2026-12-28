<?php
/**
 * PrestaSpot Gutenberg Block Handler
 *
 * Registers the dynamic "prestaspot/product-list" block (block.json lives in
 * blocks/product-list/) and renders it server-side via the shared renderer,
 * mirroring what the shortcode does.
 *
 * @package PrestaSpot
 */

if (!defined('ABSPATH')) {
    exit;
}

class Presta_Spot_Block
{
    private Presta_Spot_Renderer $renderer;
    private Presta_Spot_Api $api;
    private Presta_Spot_Settings $settings;

    public function __construct(Presta_Spot_Renderer $renderer, Presta_Spot_Api $api, Presta_Spot_Settings $settings)
    {
        $this->renderer = $renderer;
        $this->api = $api;
        $this->settings = $settings;
    }

    public static function setup(Presta_Spot_Renderer $renderer, Presta_Spot_Api $api, Presta_Spot_Settings $settings): Presta_Spot_Block
    {
        $block = new Presta_Spot_Block($renderer, $api, $settings);
        add_action('init', array($block, 'register'));
        add_action('enqueue_block_editor_assets', array($block, 'add_editor_defaults'));
        add_action('rest_api_init', array($block, 'register_rest_routes'));
        return $block;
    }

    public function register(): void
    {
        register_block_type(PRESTASPOT_PLUGIN_DIR . 'blocks/product-list', array(
            'render_callback' => array($this, 'render'),
        ));
    }

    // Newly inserted blocks start with the global values (see index.js); saved blocks keep block.json's.
    public function add_editor_defaults(): void
    {
        wp_add_inline_script(
            'prestaspot-product-list-editor-script',
            'window.prestaspotBlockDefaults = ' . wp_json_encode($this->global_attributes()) . ';',
            'before'
        );
    }

    // Deliberately a list: shop URL and API key must never reach the browser.
    private function global_attributes(): array
    {
        $settings = $this->settings->get_all();
        $attributes = array(
            'productCount' => $settings[Presta_Spot_Settings::PRODUCT_COUNT],
            'columns' => $settings[Presta_Spot_Settings::COLUMNS],
            'showImage' => $settings[Presta_Spot_Settings::SHOW_IMAGE],
            'showName' => $settings[Presta_Spot_Settings::SHOW_NAME],
            'showDescription' => $settings[Presta_Spot_Settings::SHOW_DESCRIPTION],
            'showPrice' => $settings[Presta_Spot_Settings::SHOW_PRICE],
            'showStockStatus' => $settings[Presta_Spot_Settings::SHOW_STOCK_STATUS],
            'pricePosition' => $settings[Presta_Spot_Settings::PRICE_POSITION],
            'layout' => $settings[Presta_Spot_Settings::LAYOUT],
            'viewMode' => $settings[Presta_Spot_Settings::VIEW_MODE],
            'linkStyle' => $settings[Presta_Spot_Settings::LINK_STYLE],
            'buttonColor' => $settings[Presta_Spot_Settings::BUTTON_COLOR],
            'saleBadgeColor' => $settings[Presta_Spot_Settings::SALE_BADGE_COLOR],
            // '' would keep following later changes of the global sort order.
            'sort' => $settings[Presta_Spot_Settings::SORT] ?: Presta_Spot_Settings::SORT_SHOP_DEFAULT,
        );
        // An empty label stays empty, so that it keeps following the setting.
        if ('' !== $settings[Presta_Spot_Settings::LINK_TEXT]) {
            $attributes['linkText'] = $settings[Presta_Spot_Settings::LINK_TEXT];
        }

        return $attributes;
    }

    /**
     * Backs the block editor's category and language pickers (see index.js).
     */
    public function register_rest_routes(): void
    {
        register_rest_route('prestaspot/v1', '/categories', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_categories_route'),
            'permission_callback' => fn() => current_user_can('edit_posts'),
        ));
        register_rest_route('prestaspot/v1', '/languages', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_languages_route'),
            'permission_callback' => fn() => current_user_can('edit_posts'),
        ));
    }

    public function get_categories_route(): WP_REST_Response
    {
        return new WP_REST_Response($this->api->get_categories());
    }

    public function get_languages_route(): WP_REST_Response
    {
        return new WP_REST_Response($this->api->get_languages());
    }

    public function render(array $attributes): string
    {
        // A dynamic block has to print alignment and custom class itself.
        return sprintf('<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $this->renderer->render(array(
            'product_count' => (int)($attributes['productCount'] ?? 0),
            'category_id' => (int)($attributes['categoryId'] ?? 0),
            'language_id' => (int)($attributes['languageId'] ?? 0),
            'on_sale' => (bool)($attributes['onSale'] ?? false),
            'columns' => (int)($attributes['columns'] ?? 0),
            'show_image' => (bool)($attributes['showImage'] ?? true),
            'show_name' => (bool)($attributes['showName'] ?? true),
            'show_description' => (bool)($attributes['showDescription'] ?? true),
            'show_price' => (bool)($attributes['showPrice'] ?? true),
            'show_stock_status' => (bool)($attributes['showStockStatus'] ?? true),
            'price_position' => (string)($attributes['pricePosition'] ?? ''),
            'sort' => (string)($attributes['sort'] ?? ''),
            'layout' => (string)($attributes['layout'] ?? ''),
            'view_mode' => (string)($attributes['viewMode'] ?? ''),
            'link_text' => (string)($attributes['linkText'] ?? ''),
            'link_style' => (string)($attributes['linkStyle'] ?? ''),
            'button_color' => (string)($attributes['buttonColor'] ?? ''),
            'sale_badge_color' => (string)($attributes['saleBadgeColor'] ?? ''),
        )));
    }
}
