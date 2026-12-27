<?php

declare(strict_types=1);

/** Picking a category by name and listing the products assigned to it. */
final class CategoryFilterTest extends FakeShopTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        // "Clothes" holds both products, although neither has it as its main category.
        $this->data['categories'] = [
            self::category(3, 'Clothes', [2, 1]),
            self::category(4, 'Men', [1]),
            self::category(5, 'Home & Garden', [2]),
            self::category(7, 'Empty', []),
        ];
    }

    public function test_every_assigned_product_is_listed(): void
    {
        $this->assertSame([1, 2], $this->ids(20, 3));
        $this->assertSame([1], $this->ids(20, 4));
    }

    public function test_an_empty_category_lists_nothing_and_does_not_drop_the_filter(): void
    {
        $this->assertSame([], $this->ids(20, 7));
        $this->assertSame(0, $this->requested('products'));
    }

    public function test_sort_on_sale_and_count_apply_together_with_the_filter(): void
    {
        $this->api()->get_products(1, 3, true, 'price_desc');

        parse_str((string)wp_parse_url($this->product_urls()[0], PHP_URL_QUERY), $query);
        $this->assertSame('[1|2]', $query['filter']['id']);
        $this->assertSame('1', $query['filter']['on_sale']);
        $this->assertSame('price_DESC', $query['sort']);
        $this->assertSame('0,1', $query['limit']);
    }

    public function test_without_the_categories_permission_the_main_category_counts(): void
    {
        $this->failures['categories'] = 401;

        $this->assertSame([1], $this->ids(20, 4));
        $this->assertSame([], $this->ids(20, 3));
    }

    public function test_a_disturbance_neither_drops_the_filter_nor_is_cached(): void
    {
        $this->failures['categories'] = 503;
        $this->assertSame([], $this->ids(20, 3));
        $this->assertSame(0, $this->requested('products'));

        $this->failures = [];
        $this->pass_time(61);

        $this->assertSame([1, 2], $this->ids(20, 3));
    }

    public function test_a_large_category_is_asked_in_parts_and_stays_sorted(): void
    {
        $this->data['products'] = array_map(fn($id) => [
            'id' => $id,
            'name' => sprintf('Item %03d', 601 - $id),
            'price' => (string)$id,
            'date_add' => sprintf('2026-01-01 00:%02d:%02d', intdiv($id, 60), $id % 60),
            'id_category_default' => 4,
        ], range(1, 600));
        $this->data['categories'] = [self::category(3, 'All', range(1, 600))];

        $this->assertSame([600, 599, 598], $this->ids(3, 3, 'price_desc'));
        $this->assertCount(3, $this->product_urls());
        foreach ($this->product_urls() as $url) {
            $this->assertLessThan(4000, strlen(rawurlencode($url)));
        }
        $this->assertSame([600, 599, 598], $this->ids(3, 3, 'name_asc'));
        $this->assertSame([600, 599, 598], $this->ids(3, 3, 'date_desc'));
        $this->assertSame([1, 2, 3], $this->ids(3, 3));
        $this->assertCount(260, $this->ids(260, 3));
    }

    private static function category(int $id, string $name, array $products): array
    {
        $associations = $products ? ['products' => array_map(fn($product) => ['id' => (string)$product], $products)] : [];

        return ['id' => $id, 'name' => $name, 'associations' => $associations];
    }

    /** @return int[] */
    private function ids(int $limit, int $category, string $sort = ''): array
    {
        $this->urls = [];

        return array_column($this->api()->get_products($limit, $category, false, $sort), 'id');
    }

    /** @return string[] */
    private function product_urls(): array
    {
        return array_values(preg_grep('#/api/products\?#', $this->urls));
    }

    public function test_a_category_name_ignores_case_and_html_entities(): void
    {
        $this->data['categories'][] = self::category(6, 'Zubehör', []);
        $api = $this->api();

        $this->assertSame(6, $api->resolve_category_id_by_name(' ZUBEHÖR '));
        $this->assertSame(5, $api->resolve_category_id_by_name('Home &amp; Garden'));
        $this->assertSame(0, $api->resolve_category_id_by_name('Nothing'));
    }
}
