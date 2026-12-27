<?php
/**
 * PrestaSpot Admin Controller
 *
 * Registers the settings page under wp-admin and the WordPress Settings API
 * options backing it. This class is responsible ONLY for admin integration -
 * it holds no PrestaShop or rendering logic.
 *
 * @package PrestaSpot
 */

if (!defined('ABSPATH')) {
    exit;
}

class Presta_Spot_Admin
{
    private Presta_Spot_Settings $settings;

    public function __construct(Presta_Spot_Settings $settings)
    {
        $this->settings = $settings;
    }

    public function init(): void
    {
        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('admin_notices', array($this, 'show_api_error_notice'));
    }

    public function enqueue_admin_scripts(string $hook): void
    {
        if (str_contains($hook, 'prestaspot-settings')) {
            wp_enqueue_style(
                'prestaspot-layout-picker',
                PRESTASPOT_PLUGIN_URL . 'assets/css/layout-picker.css',
                array(),
                prestaspot_get_asset_version('assets/css/layout-picker.css')
            );
            wp_enqueue_style(
                'prestaspot-settings-page',
                PRESTASPOT_PLUGIN_URL . 'assets/css/settings-page.css',
                array(),
                prestaspot_get_asset_version('assets/css/settings-page.css')
            );
            wp_enqueue_script(
                'prestaspot-settings-page',
                PRESTASPOT_PLUGIN_URL . 'assets/js/settings-page.js',
                array(),
                prestaspot_get_asset_version('assets/js/settings-page.js'),
                true
            );
            wp_enqueue_style('wp-components');
            wp_enqueue_script(
                'prestaspot-settings-color-picker',
                PRESTASPOT_PLUGIN_URL . 'assets/js/settings-color-picker.js',
                array('wp-element', 'wp-components'),
                prestaspot_get_asset_version('assets/js/settings-color-picker.js'),
                true
            );
            wp_localize_script('prestaspot-settings-color-picker', 'prestaspotColorPicker', array(
                'colors' => $this->get_theme_color_palette(),
                'fields' => array('prestaspot_button_color', 'prestaspot_sale_badge_color'),
            ));
        }
    }

    /**
     * Same palette the block editor's color pickers show, prefers theme over WP
     * defaults. Resolved to entries sanitize_hex_color() accepts - some themes
     * register a palette "color" as a CSS function rather than a literal color,
     * which we can't store or use for contrast text (see CHANGES.md). Blocksy's
     * is `var(--theme-palette-color-1, #2872fa)`; its fallback hex is extracted
     * and used since it tracks the theme's actual configured color. Twenty
     * Twenty-Five's `color-mix(in srgb, currentColor 20%, transparent)` has no
     * such fallback and is simply dropped - there's nothing usable to extract.
     */
    private function get_theme_color_palette(): array
    {
        $palette = wp_get_global_settings(array('color', 'palette'));
        $colors = !empty($palette['theme']) ? $palette['theme'] : ($palette['default'] ?? array());
        $colors = !empty($palette['custom']) ? array_merge($colors, $palette['custom']) : $colors;

        $resolved = array();
        foreach ($colors as $entry) {
            $hex = Presta_Spot_Settings::resolve_hex_color($entry['color'] ?? '');
            if ($hex) {
                $entry['color'] = $hex;
                $resolved[] = $entry;
            }
        }

        return $resolved;
    }

    public function register_admin_menu(): void
    {
        add_menu_page(
            __('PrestaSpot', 'prestaspot'),
            __('PrestaSpot', 'prestaspot'),
            'manage_options',
            'prestaspot-settings',
            array($this, 'render_settings_page'),
            'dashicons-store',
            65
        );
    }

    public function register_settings(): void
    {
        register_setting('prestaspot_settings_group', 'prestaspot_shop_url', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_shop_url'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SHOP_URL],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_api_key', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::API_KEY],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_product_count', array(
            'type' => 'integer',
            'sanitize_callback' => self::count_sanitizer(Presta_Spot_Settings::PRODUCT_COUNT),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::PRODUCT_COUNT],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_columns', array(
            'type' => 'integer',
            'sanitize_callback' => self::count_sanitizer(Presta_Spot_Settings::COLUMNS),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::COLUMNS],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_cache_duration', array(
            'type' => 'integer',
            'sanitize_callback' => self::count_sanitizer(Presta_Spot_Settings::CACHE_DURATION),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::CACHE_DURATION],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_show_image', array(
            'type' => 'boolean',
            'sanitize_callback' => array($this, 'sanitize_boolean'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SHOW_IMAGE],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_show_name', array(
            'type' => 'boolean',
            'sanitize_callback' => array($this, 'sanitize_boolean'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SHOW_NAME],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_show_description', array(
            'type' => 'boolean',
            'sanitize_callback' => array($this, 'sanitize_boolean'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SHOW_DESCRIPTION],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_show_price', array(
            'type' => 'boolean',
            'sanitize_callback' => array($this, 'sanitize_boolean'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SHOW_PRICE],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_show_stock_status', array(
            'type' => 'boolean',
            'sanitize_callback' => array($this, 'sanitize_boolean'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SHOW_STOCK_STATUS],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_price_position', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_price_position'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::PRICE_POSITION],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_layout', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_layout'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::LAYOUT],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_view_mode', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_view_mode'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::VIEW_MODE],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_link_text', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::LINK_TEXT],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_link_style', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_link_style'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::LINK_STYLE],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_button_color', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_button_color'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::BUTTON_COLOR],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_sale_badge_color', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_sale_badge_color'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SALE_BADGE_COLOR],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_sort', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_sort'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SORT],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_image_type', array(
            'type' => 'string',
            'sanitize_callback' => array('Presta_Spot_Settings', 'sanitize_image_type_choice'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::IMAGE_TYPE],
        ));

        register_setting('prestaspot_settings_group', 'prestaspot_image_type_custom', array(
            'type' => 'string',
            'sanitize_callback' => array('Presta_Spot_Settings', 'sanitize_image_type_name'),
            'default' => Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::IMAGE_TYPE_CUSTOM],
        ));
    }

    // options.php passes null for a field that the request doesn't contain.
    private static function text_input(mixed $input): string
    {
        return is_string($input) ? $input : '';
    }

    private static function count_sanitizer(string $key): Closure
    {
        return fn(mixed $input): int => is_scalar($input)
            ? absint($input)
            : Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[$key];
    }

    public function sanitize_shop_url(mixed $input): string
    {
        $input = self::text_input($input);
        $url = untrailingslashit(esc_url_raw(trim($input)));

        return preg_replace('#/api$#i', '', $url);
    }

    // All boolean settings default to true; an unchecked box sends "0".
    public function sanitize_boolean(mixed $input): bool
    {
        return is_scalar($input) ? !empty($input) : true;
    }

    public function sanitize_price_position(mixed $input): string
    {
        $input = self::text_input($input);
        return in_array($input, Presta_Spot_Settings::PRICE_POSITIONS, true)
            ? $input
            : Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::PRICE_POSITION];
    }

    public function sanitize_layout(mixed $input): string
    {
        $input = self::text_input($input);
        return array_key_exists($input, Presta_Spot_Settings::LAYOUT_ELEMENT_ORDER)
            ? $input
            : Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::LAYOUT];
    }

    public function sanitize_view_mode(mixed $input): string
    {
        $input = self::text_input($input);
        return in_array($input, Presta_Spot_Settings::VIEW_MODES, true)
            ? $input
            : Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::VIEW_MODE];
    }

    public function sanitize_link_style(mixed $input): string
    {
        $input = self::text_input($input);
        return in_array($input, Presta_Spot_Settings::LINK_STYLES, true)
            ? $input
            : Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::LINK_STYLE];
    }

    public function sanitize_sort(mixed $input): string
    {
        $input = self::text_input($input);
        return in_array($input, Presta_Spot_Settings::SORTS, true)
            ? $input
            : Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SORT];
    }

    public function sanitize_button_color(mixed $input): string
    {
        $input = self::text_input($input);
        return sanitize_hex_color($input) ?: Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::BUTTON_COLOR];
    }

    public function sanitize_sale_badge_color(mixed $input): string
    {
        $input = self::text_input($input);
        return sanitize_hex_color($input) ?: Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS[Presta_Spot_Settings::SALE_BADGE_COLOR];
    }

    public function show_api_error_notice(): void
    {
        // Only admins should see API error notices.
        if (!current_user_can('manage_options')) {
            return;
        }
        $errors = (new Presta_Spot_Api($this->settings))->get_errors();
        if ($errors) {
            echo '<div class="notice notice-error is-dismissible">';
            foreach ($errors as $error) {
                echo '<p>' . esc_html($error) . '</p>';
            }
            echo '</div>';
        }
    }

    public function render_settings_page(): void
    {
        $settings = $this->settings->get_all();

        $template_path = PRESTASPOT_PLUGIN_DIR . 'templates/settings-page.php';
        if (file_exists($template_path)) {
            require $template_path;
        }
    }
}
