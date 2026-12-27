<?php

declare(strict_types=1);

/** Picking a category by name and listing the products assigned to it. */
final class CategoryFilterTest extends FakeShopTestCase
{
    public function test_a_category_name_ignores_case_and_html_entities(): void
    {
        $this->data['categories'][] = ['id' => 6, 'name' => 'Zubehör'];
        $api = $this->api();

        $this->assertSame(6, $api->resolve_category_id_by_name(' ZUBEHÖR '));
        $this->assertSame(5, $api->resolve_category_id_by_name('Home &amp; Garden'));
        $this->assertSame(0, $api->resolve_category_id_by_name('Nothing'));
    }
}
