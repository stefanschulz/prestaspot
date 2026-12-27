<?php

declare(strict_types=1);

/** Which shop language product data is requested in. */
final class ShopLanguageTest extends FakeShopTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        $this->data['languages'] = [
            ['id' => 1, 'name' => 'English', 'iso_code' => 'en', 'language_code' => 'en-us', 'locale' => 'en-US', 'active' => '1'],
            ['id' => 2, 'name' => 'Deutsch', 'iso_code' => 'de', 'language_code' => 'de-de', 'locale' => 'de-DE', 'active' => '1'],
        ];
    }

    public function test_inactive_languages_are_neither_used_nor_offered(): void
    {
        $this->data['languages'][0]['active'] = '0';

        $this->assertSame([2], array_column($this->api()->get_languages(), 'id'));
        $this->assertSame(2, $this->requested_language());
        $this->assertSame(2, $this->requested_language(1)); // chosen before it was deactivated
    }

    public function test_the_wordpress_language_is_used_without_a_multilingual_plugin(): void
    {
        add_filter('locale', fn() => 'de_DE_formal');

        $this->assertSame(2, $this->requested_language());
        $this->assertSame(1, $this->requested_language(1)); // an explicit choice still wins
    }

    public function test_british_english_finds_the_language_with_the_code_gb(): void
    {
        $this->data['languages'] = [
            ['id' => 1, 'name' => 'Français', 'iso_code' => 'fr', 'language_code' => 'fr-fr', 'locale' => 'fr-FR'],
            ['id' => 2, 'name' => 'English', 'iso_code' => 'gb', 'language_code' => 'en-gb', 'locale' => 'en-GB'],
        ];
        add_filter('locale', fn() => 'en_GB');

        $this->assertSame(2, $this->requested_language());
    }

    public function test_without_a_match_the_first_active_language_is_used(): void
    {
        $this->data['languages'][0]['active'] = '0';
        add_filter('locale', fn() => 'it_IT');

        $this->assertSame(2, $this->requested_language());
    }

    private function requested_language(int $choice = 0): int
    {
        $this->urls = [];
        $this->api()->get_products(random_int(3, 100000), 0, false, '', $choice); // never cached
        $lists = array_values(preg_grep('#/api/products\?#', $this->urls));
        parse_str((string)wp_parse_url($lists[0], PHP_URL_QUERY), $query);

        return (int)($query['language'] ?? 0);
    }
}
