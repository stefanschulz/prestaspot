<?php
/**
 * PrestaSpot Settings Model
 *
 * Pure data access for plugin settings. No business logic, no hooks.
 *
 * @package PrestaSpot
 */

if (!defined('ABSPATH')) {
    exit;
}

class Presta_Spot_Settings
{
    public const SHOP_URL = 'shop_url';
    public const API_KEY = 'api_key';
    public const PRODUCT_COUNT = 'product_count';
    public const COLUMNS = 'columns';
    public const CACHE_DURATION = 'cache_duration';
    public const SHOW_IMAGE = 'show_image';
    public const SHOW_NAME = 'show_name';
    public const SHOW_DESCRIPTION = 'show_description';
    public const SHOW_PRICE = 'show_price';
    public const SHOW_STOCK_STATUS = 'show_stock_status';
    public const PRICE_POSITION = 'price_position';

    // Price isn't part of LAYOUT_ELEMENT_ORDER (that would multiply the
    // number of layout choices) - just where it sits relative to name/description.
    public const PRICE_POSITION_AFTER_NAME = 'after_name';
    public const PRICE_POSITION_AFTER_DESCRIPTION = 'after_description';

    const PRICE_POSITIONS = array(self::PRICE_POSITION_AFTER_NAME, self::PRICE_POSITION_AFTER_DESCRIPTION);

    public const LAYOUT = 'layout';

    // Card layouts: which order image/name/description render in. The
    // "View in shop" link always renders last, regardless of layout.
    public const LAYOUT_IMAGE_NAME_DESCRIPTION = 'image_name_description';
    public const LAYOUT_NAME_IMAGE_DESCRIPTION = 'name_image_description';
    public const LAYOUT_NAME_DESCRIPTION_IMAGE = 'name_description_image';

    const LAYOUT_ELEMENT_ORDER = array(
        self::LAYOUT_IMAGE_NAME_DESCRIPTION => array('image', 'name', 'description'),
        self::LAYOUT_NAME_IMAGE_DESCRIPTION => array('name', 'image', 'description'),
        self::LAYOUT_NAME_DESCRIPTION_IMAGE => array('name', 'description', 'image'),
    );

    public const VIEW_MODE = 'view_mode';

    // 'grid' = card grid, 'list' = stacked rows with a smaller image.
    public const VIEW_MODE_GRID = 'grid';
    public const VIEW_MODE_LIST = 'list';

    const VIEW_MODES = array(self::VIEW_MODE_GRID, self::VIEW_MODE_LIST);

    public const LINK_TEXT = 'link_text';
    public const LINK_STYLE = 'link_style';
    public const BUTTON_COLOR = 'button_color';
    public const SALE_BADGE_COLOR = 'sale_badge_color';

    // Shop link display: a plain text link (current default) or a filled button.
    public const LINK_STYLE_LINK = 'link';
    public const LINK_STYLE_BUTTON = 'button';

    const LINK_STYLES = array(self::LINK_STYLE_LINK, self::LINK_STYLE_BUTTON);

    public const SORT = 'sort';

    // '' = no explicit sort (PrestaShop's own order) - a real choice, like LINK_TEXT's empty default.
    public const SORT_DEFAULT = '';
    public const SORT_NAME_ASC = 'name_asc';
    public const SORT_NAME_DESC = 'name_desc';
    public const SORT_PRICE_ASC = 'price_asc';
    public const SORT_PRICE_DESC = 'price_desc';
    public const SORT_DATE_ASC = 'date_asc';
    public const SORT_DATE_DESC = 'date_desc';
    // PrestaShop's own order, even where a global sort is set ('' follows that one).
    public const SORT_SHOP_DEFAULT = 'shop_default';

    const SORTS = array(
        self::SORT_DEFAULT,
        self::SORT_NAME_ASC,
        self::SORT_NAME_DESC,
        self::SORT_PRICE_ASC,
        self::SORT_PRICE_DESC,
        self::SORT_DATE_ASC,
        self::SORT_DATE_DESC,
        self::SORT_SHOP_DEFAULT,
    );

    public const IMAGE_TYPE = 'image_type';
    public const IMAGE_TYPE_CUSTOM = 'image_type_custom';

    // PrestaShop's stock thumbnail types, offered as a dropdown. The webservice
    // key can't list a shop's real types (image_types needs its own permission),
    // so anything else goes through IMAGE_TYPE_CUSTOM.
    public const IMAGE_TYPE_CHOICE_CUSTOM = 'custom';
    const IMAGE_TYPES = array('small_default', 'home_default', 'medium_default', 'large_default');

    const PRESTASPOT_SETTINGS_DEFAULTS = array(
        self::SHOP_URL => '',
        self::API_KEY => '',
        self::PRODUCT_COUNT => 8,
        self::COLUMNS => 4,
        self::CACHE_DURATION => 900,
        self::SHOW_IMAGE => true,
        self::SHOW_NAME => true,
        self::SHOW_DESCRIPTION => true,
        self::SHOW_PRICE => true,
        self::SHOW_STOCK_STATUS => true,
        self::PRICE_POSITION => self::PRICE_POSITION_AFTER_NAME,
        self::LAYOUT => self::LAYOUT_IMAGE_NAME_DESCRIPTION,
        self::VIEW_MODE => self::VIEW_MODE_GRID,
        // Empty string means "use the built-in translated label" - a class
        // constant can't hold a __()-translated string (see get_all()).
        self::LINK_TEXT => '',
        self::LINK_STYLE => self::LINK_STYLE_LINK,
        self::BUTTON_COLOR => '#2271b1',
        self::SALE_BADGE_COLOR => '#e63946',
        self::SORT => self::SORT_DEFAULT,
        self::IMAGE_TYPE => 'medium_default',
        self::IMAGE_TYPE_CUSTOM => '',
    );

    public function __construct() {}

    public function get_all(): array
    {
        $settings = array(
            self::SHOP_URL => $this->get_prestaspot_option(self::SHOP_URL),
            self::API_KEY => $this->get_prestaspot_option(self::API_KEY),
            self::PRODUCT_COUNT => $this->get_prestaspot_option(self::PRODUCT_COUNT),
            self::COLUMNS => $this->get_prestaspot_option(self::COLUMNS),
            self::CACHE_DURATION => $this->get_prestaspot_option(self::CACHE_DURATION),
            self::SHOW_IMAGE => $this->get_prestaspot_option(self::SHOW_IMAGE),
            self::SHOW_NAME => $this->get_prestaspot_option(self::SHOW_NAME),
            self::SHOW_DESCRIPTION => $this->get_prestaspot_option(self::SHOW_DESCRIPTION),
            self::SHOW_PRICE => $this->get_prestaspot_option(self::SHOW_PRICE),
            self::SHOW_STOCK_STATUS => $this->get_prestaspot_option(self::SHOW_STOCK_STATUS),
            self::PRICE_POSITION => $this->get_prestaspot_option(self::PRICE_POSITION),
            self::LAYOUT => $this->get_prestaspot_option(self::LAYOUT),
            self::VIEW_MODE => $this->get_prestaspot_option(self::VIEW_MODE),
            self::LINK_TEXT => $this->get_prestaspot_option(self::LINK_TEXT),
            self::LINK_STYLE => $this->get_prestaspot_option(self::LINK_STYLE),
            self::BUTTON_COLOR => $this->get_prestaspot_option(self::BUTTON_COLOR),
            self::SALE_BADGE_COLOR => $this->get_prestaspot_option(self::SALE_BADGE_COLOR),
            self::SORT => $this->get_prestaspot_option(self::SORT),
            self::IMAGE_TYPE => $this->get_prestaspot_option(self::IMAGE_TYPE),
            self::IMAGE_TYPE_CUSTOM => $this->get_prestaspot_option(self::IMAGE_TYPE_CUSTOM),
        );

        $settings[self::SHOP_URL] = untrailingslashit(esc_url_raw($settings[self::SHOP_URL]));
        $settings[self::API_KEY] = sanitize_text_field($settings[self::API_KEY]);
        $settings[self::PRODUCT_COUNT] = max(1, absint($settings[self::PRODUCT_COUNT]));
        $settings[self::COLUMNS] = max(1, absint($settings[self::COLUMNS]));
        $settings[self::CACHE_DURATION] = max(60, absint($settings[self::CACHE_DURATION]));
        $settings[self::SHOW_IMAGE] = (bool)$settings[self::SHOW_IMAGE];
        $settings[self::SHOW_NAME] = (bool)$settings[self::SHOW_NAME];
        $settings[self::SHOW_DESCRIPTION] = (bool)$settings[self::SHOW_DESCRIPTION];
        $settings[self::SHOW_PRICE] = (bool)$settings[self::SHOW_PRICE];
        $settings[self::SHOW_STOCK_STATUS] = (bool)$settings[self::SHOW_STOCK_STATUS];
        $settings[self::PRICE_POSITION] = in_array($settings[self::PRICE_POSITION], self::PRICE_POSITIONS, true)
            ? $settings[self::PRICE_POSITION]
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::PRICE_POSITION];
        $settings[self::LAYOUT] = array_key_exists($settings[self::LAYOUT], self::LAYOUT_ELEMENT_ORDER)
            ? $settings[self::LAYOUT]
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::LAYOUT];
        $settings[self::VIEW_MODE] = in_array($settings[self::VIEW_MODE], self::VIEW_MODES, true)
            ? $settings[self::VIEW_MODE]
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::VIEW_MODE];
        $settings[self::LINK_TEXT] = sanitize_text_field($settings[self::LINK_TEXT]);
        $settings[self::LINK_STYLE] = in_array($settings[self::LINK_STYLE], self::LINK_STYLES, true)
            ? $settings[self::LINK_STYLE]
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::LINK_STYLE];
        $settings[self::BUTTON_COLOR] = sanitize_hex_color($settings[self::BUTTON_COLOR]) ?: self::PRESTASPOT_SETTINGS_DEFAULTS[self::BUTTON_COLOR];
        $settings[self::SALE_BADGE_COLOR] = sanitize_hex_color($settings[self::SALE_BADGE_COLOR]) ?: self::PRESTASPOT_SETTINGS_DEFAULTS[self::SALE_BADGE_COLOR];
        $settings[self::SORT] = in_array($settings[self::SORT], self::SORTS, true)
            ? $settings[self::SORT]
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::SORT];
        $settings[self::IMAGE_TYPE] = self::sanitize_image_type_choice((string)$settings[self::IMAGE_TYPE]);
        $settings[self::IMAGE_TYPE_CUSTOM] = self::sanitize_image_type_name((string)$settings[self::IMAGE_TYPE_CUSTOM]);

        return $settings;
    }

    /**
     * The PrestaShop image type to request, with the custom name only honoured
     * when "custom" is picked and the name is valid.
     */
    public function get_image_type(): string
    {
        $settings = $this->get_all();
        return self::resolve_image_type($settings[self::IMAGE_TYPE], $settings[self::IMAGE_TYPE_CUSTOM]);
    }

    public static function resolve_image_type(string $choice, string $custom): string
    {
        if (self::IMAGE_TYPE_CHOICE_CUSTOM === $choice && '' !== self::sanitize_image_type_name($custom)) {
            return self::sanitize_image_type_name($custom);
        }
        return in_array($choice, self::IMAGE_TYPES, true)
            ? $choice
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::IMAGE_TYPE];
    }

    // Themes such as Blocksy hand out palette colors as var(--name, #hex); '' if there is no fixed hex value.
    public static function resolve_hex_color(string $color): string
    {
        if (preg_match('/^var\(\s*--[\w-]+\s*,\s*(#[0-9a-fA-F]+)\s*\)$/', $color, $matches)) {
            $color = $matches[1];
        }

        return preg_match('/^#([0-9a-fA-F]{3}){1,2}$/', $color) ? $color : '';
    }

    public static function sanitize_image_type_choice(mixed $input): string
    {
        return in_array($input, self::IMAGE_TYPES, true) || self::IMAGE_TYPE_CHOICE_CUSTOM === $input
            ? $input
            : self::PRESTASPOT_SETTINGS_DEFAULTS[self::IMAGE_TYPE];
    }

    // The name ends up in a URL path, so only PrestaShop's own image-type
    // characters pass; anything else becomes '' (no custom type).
    public static function sanitize_image_type_name(mixed $input): string
    {
        $name = is_string($input) ? trim($input) : '';
        return 1 === preg_match('/^[A-Za-z0-9_-]+$/', $name) ? $name : '';
    }

    public function get(string $key): mixed
    {
        $all = $this->get_all();
        return $all[$key] ?? null;
    }

    /**
     * @return string[]
     */
    public static function get_layout_element_order(string $layout): array
    {
        return self::LAYOUT_ELEMENT_ORDER[$layout] ?? self::LAYOUT_ELEMENT_ORDER[self::PRESTASPOT_SETTINGS_DEFAULTS[self::LAYOUT]];
    }

    private function get_prestaspot_option(string $key): mixed
    {
        return get_option('prestaspot_' . $key, self::PRESTASPOT_SETTINGS_DEFAULTS[$key]);
    }
}
