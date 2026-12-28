<?php
/**
 * @var array $products
 * @var int $columns
 * @var bool $show_image
 * @var bool $show_name
 * @var bool $show_description
 * @var bool $show_price
 * @var bool $show_stock_status
 * @var string[] $element_order Render order of 'image'/'name'/'price'/'stock'/'description'; the "View in shop" link always renders last.
 * @var string $view_mode 'grid' (card grid) or 'list' (stacked rows)
 * @var string $link_text Custom shop-link label, or '' to use the built-in translated default
 * @var string $link_style 'link' (plain text link) or 'button'
 * @var string $button_color Hex color, only used when $link_style is 'button'
 * @var string $sale_badge_color Hex color for the sale ribbon/badge background
 * @var bool $show_settings_hint Whether an empty list points to the settings (administrators only)
 */

if (!defined('ABSPATH')) {
    exit;
}

// Text color picked for contrast against the admin-configured badge/ribbon
// background, same approach as the shop link button below.
$prestaspot_sale_badge_text_color = Presta_Spot_Renderer::get_contrasting_text_color($sale_badge_color);
$prestaspot_sale_badge_style = sprintf(' style="background-color: %1$s; color: %2$s;"', esc_attr($sale_badge_color), esc_attr($prestaspot_sale_badge_text_color));

// Shared by both the grid and list render paths below, so the markup only exists once.
$prestaspot_render_element = function (string $element, array $product) use ($show_image, $show_name, $show_description, $show_price, $show_stock_status, $prestaspot_sale_badge_style): string {
    if ('image' === $element) {
        if (!$show_image || empty($product['image_url'])) {
            return '';
        }
        // Lives inside the image link so overflow:hidden clips it to the photo's corner.
        $ribbon = !empty($product['on_sale'])
            ? sprintf('<span class="prestaspot-card-ribbon"%1$s>%2$s</span>', $prestaspot_sale_badge_style, esc_html__('Sale', 'prestaspot'))
            : '';
        return sprintf(
            '<a class="prestaspot-card-image" href="%1$s" target="_blank" rel="noopener noreferrer"><img src="%2$s" alt="%3$s" loading="lazy" />%4$s</a>',
            esc_url($product['permalink']),
            esc_url($product['image_url']),
            esc_attr($product['name']),
            $ribbon
        );
    }

    if ('name' === $element) {
        if (!$show_name) {
            return '';
        }
        return sprintf(
            '<h3 class="prestaspot-card-title"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></h3>',
            esc_url($product['permalink']),
            esc_html($product['name'])
        );
    }

    if ('description' === $element) {
        if (!$show_description || empty($product['description'])) {
            return '';
        }
        return sprintf('<p class="prestaspot-card-description">%s</p>', esc_html($product['description']));
    }

    if ('price' === $element) {
        if (!$show_price || empty($product['price'])) {
            return '';
        }
        return sprintf('<p class="prestaspot-card-price">%s</p>', esc_html($product['price']));
    }

    if ('stock' === $element) {
        if (!$show_stock_status || empty($product['stock_status'])) {
            return '';
        }
        $label = 'in_stock' === $product['stock_status'] ? __('In Stock', 'prestaspot') : __('Out of Stock', 'prestaspot');
        return sprintf(
            '<p class="prestaspot-card-stock prestaspot-card-stock--%1$s">%2$s</p>',
            esc_attr(str_replace('_', '-', $product['stock_status'])),
            esc_html($label)
        );
    }

    return '';
};

// Flat badge fallback for when there's no image to wrap a ribbon around.
$prestaspot_render_badge = function (array $product) use ($show_image, $prestaspot_sale_badge_style): string {
    if (empty($product['on_sale']) || ($show_image && !empty($product['image_url']))) {
        return '';
    }
    return sprintf('<span class="prestaspot-card-badge"%1$s>%2$s</span>', $prestaspot_sale_badge_style, esc_html__('Sale', 'prestaspot'));
};

$prestaspot_link_label = '' !== $link_text ? $link_text : __('View in shop', 'prestaspot');

$prestaspot_render_link = function (array $product) use ($prestaspot_link_label, $link_style, $button_color): string {
    $classes = 'prestaspot-card-link';
    $style_attr = '';

    if ('button' === $link_style) {
        $classes .= ' prestaspot-card-link--button';
        $text_color = Presta_Spot_Renderer::get_contrasting_text_color($button_color);
        $style_attr = sprintf(' style="background-color: %1$s; color: %2$s;"', esc_attr($button_color), esc_attr($text_color));
    }

    return sprintf(
        '<a class="%1$s" href="%2$s" target="_blank" rel="noopener noreferrer"%3$s>%4$s</a>',
        esc_attr($classes),
        esc_url($product['permalink']),
        $style_attr,
        esc_html($prestaspot_link_label)
    );
};

// Dropped up front, not just blanked at render time, so a hidden image
// correctly merges an otherwise-split name/description in list mode below.
$prestaspot_visible_elements = array_values(array_filter($element_order, function (string $element) use ($show_image, $show_name, $show_description, $show_price, $show_stock_status): bool {
    if ('image' === $element) {
        return $show_image;
    }
    if ('name' === $element) {
        return $show_name;
    }
    if ('description' === $element) {
        return $show_description;
    }
    if ('price' === $element) {
        return $show_price;
    }
    if ('stock' === $element) {
        return $show_stock_status;
    }
    return false;
}));

// List mode: group consecutive non-image elements into one stacked text
// column, instead of every element being its own row column.
// Built per product: without an image there is nothing to split the text column.
$prestaspot_group_elements = function (bool $has_image) use ($prestaspot_visible_elements): array {
    $groups = array();
    $text_buffer = array();
    foreach ($prestaspot_visible_elements as $element) {
        if ('image' !== $element) {
            $text_buffer[] = $element;
        } elseif ($has_image) {
            if (!empty($text_buffer)) {
                $groups[] = array('type' => 'text', 'elements' => $text_buffer);
                $text_buffer = array();
            }
            $groups[] = array('type' => 'image');
        }
    }
    if (!empty($text_buffer)) {
        $groups[] = array('type' => 'text', 'elements' => $text_buffer);
    }
    return $groups;
};

$prestaspot_is_list = 'list' === $view_mode;
$prestaspot_container_class = $prestaspot_is_list ? 'prestaspot-list' : 'prestaspot-grid';
$prestaspot_item_class = $prestaspot_is_list ? 'prestaspot-list-item' : 'prestaspot-card';
// The medium-screen count is computed here: not every browser takes min() as a repeat() count.
$prestaspot_container_style = $prestaspot_is_list ? '' : sprintf(
    ' style="--prestaspot-columns: %1$d; --prestaspot-columns-medium: %2$d;"',
    max(1, (int)$columns),
    max(1, min(2, (int)$columns))
);
?>
<div class="<?php echo esc_attr($prestaspot_container_class); ?>"<?php echo $prestaspot_container_style; ?>>
    <?php if (empty($products)) : ?>
        <p class="prestaspot-empty">
            <?php esc_html_e('No products to display.', 'prestaspot'); ?>
            <?php if ($show_settings_hint) : ?>
                <?php esc_html_e('Check the PrestaSpot settings (shop URL and API key).', 'prestaspot'); ?>
            <?php endif; ?>
        </p>
    <?php elseif ($prestaspot_is_list) : ?>
        <?php foreach ($products as $product) : ?>
            <div class="<?php echo esc_attr($prestaspot_item_class); ?>">
                <?php echo $prestaspot_render_badge($product); ?>
                <?php foreach ($prestaspot_group_elements(!empty($product['image_url'])) as $prestaspot_group) : ?>
                    <?php if ('image' === $prestaspot_group['type']) : ?>
                        <?php echo $prestaspot_render_element('image', $product); ?>
                    <?php else : ?>
                        <div class="prestaspot-list-item-text">
                            <?php foreach ($prestaspot_group['elements'] as $prestaspot_element) : ?>
                                <?php echo $prestaspot_render_element($prestaspot_element, $product); ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php echo $prestaspot_render_link($product); ?>
            </div>
        <?php endforeach; ?>
    <?php else : ?>
        <?php foreach ($products as $product) : ?>
            <div class="<?php echo esc_attr($prestaspot_item_class); ?>">
                <?php echo $prestaspot_render_badge($product); ?>
                <?php foreach ($prestaspot_visible_elements as $prestaspot_element) : ?>
                    <?php echo $prestaspot_render_element($prestaspot_element, $product); ?>
                <?php endforeach; ?>
                <?php echo $prestaspot_render_link($product); ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
