<?php

declare(strict_types=1);

/**
 * Base for tests that need a shop which fails on demand: answers the
 * webservice through pre_http_request and records what was asked.
 */
abstract class FakeShopTestCase extends IntegrationTestCase
{
    protected const KEY = 'FAKESHOPKEY000000000000000000001';

    /** @var string[] requested resources, in order */
    protected array $requests = [];
    /** @var string[] the full URLs of those requests */
    protected array $urls = [];
    /** @var array<string, int|array|WP_Error> resource ('*' = all) => HTTP status or whole answer */
    protected array $failures = [];
    /** @var array<string, array> resource => rows */
    protected array $data = [];

    public function set_up(): void
    {
        parent::set_up();
        update_option('prestaspot_shop_url', 'http://shop.test');
        update_option('prestaspot_api_key', self::KEY);
        $this->requests = [];
        $this->failures = [];
        $this->data = [
            'products' => [
                ['id' => 1, 'name' => 'Shirt', 'description_short' => '<p>Soft.</p>', 'id_default_image' => '1', 'price' => '23.900000', 'on_sale' => '0', 'id_category_default' => 4],
                ['id' => 2, 'name' => 'Mug', 'description_short' => '<p>Round.</p>', 'id_default_image' => '2', 'price' => '11.900000', 'on_sale' => '0', 'id_category_default' => 5],
            ],
            'languages' => [['id' => 1, 'name' => 'English', 'iso_code' => 'en']],
            'currencies' => [['symbol' => '€', 'precision' => '2']],
            'configurations' => [['name' => 'PS_STOCK_MANAGEMENT', 'value' => '1']],
            'stock_availables' => [['id_product' => '1', 'quantity' => '5'], ['id_product' => '2', 'quantity' => '3']],
            'categories' => [
                ['id' => 4, 'name' => 'Men', 'associations' => ['products' => [['id' => '1']]]],
                ['id' => 5, 'name' => 'Home & Garden', 'associations' => ['products' => [['id' => '2']]]],
            ],
        ];
        add_filter('pre_http_request', [$this, 'answer'], 10, 3);
    }

    public function answer($pre, array $args, string $url): array|WP_Error
    {
        preg_match('#/api/(\w+)#', $url, $match);
        $resource = $match[1] ?? '';
        $this->requests[] = $resource;
        $this->urls[] = $url;

        if (($args['headers']['Authorization'] ?? '') !== 'Basic ' . base64_encode(self::KEY . ':')) {
            return self::response(401);
        }
        $failure = $this->failures[$resource] ?? $this->failures['*'] ?? null;
        if (is_int($failure)) {
            return self::response($failure);
        }
        if (null !== $failure) {
            return $failure;
        }

        parse_str((string)wp_parse_url($url, PHP_URL_QUERY), $query);
        $rows = $this->data[$resource] ?? [];
        if ('products' === $resource && isset($query['filter']['id_category_default'])) {
            $rows = array_filter($rows, fn($row) => (int)$query['filter']['id_category_default'] === $row['id_category_default']);
        }

        if (isset($query['filter']['active'])) {
            $rows = array_filter($rows, fn($row) => ($row['active'] ?? '1') === $query['filter']['active']);
        }

        if (isset($query['filter']['id'])) {
            $ids = array_map('intval', explode('|', trim($query['filter']['id'], '[]')));
            $rows = array_filter($rows, fn($row) => in_array((int)($row['id'] ?? 0), $ids, true));
        }
        if (isset($query['sort'])) {
            [$field, $direction] = [substr($query['sort'], 0, strrpos($query['sort'], '_')), substr($query['sort'], strrpos($query['sort'], '_') + 1)];
            usort($rows, fn($a, $b) => ('DESC' === $direction ? -1 : 1) * (($a[$field] ?? '') <=> ($b[$field] ?? '')));
        }
        if (isset($query['limit'])) {
            $rows = array_slice($rows, 0, (int)explode(',', $query['limit'])[1]);
        }

        // PrestaShop answers an empty list with a bare "[]".
        return self::response(200, $rows ? wp_json_encode([$resource => array_values($rows)]) : '[]');
    }

    protected static function response(int $code, string $body = '', array $headers = []): array
    {
        return ['headers' => $headers, 'response' => ['code' => $code, 'message' => ''], 'body' => $body, 'cookies' => []];
    }

    protected static function timeout(): WP_Error
    {
        return new WP_Error('http_request_failed', 'cURL error 28: Operation timed out');
    }

    /** Ages the plugin's transients, so that time-based expiry can be tested. */
    protected function pass_time(int $seconds): void
    {
        global $wpdb;

        $names = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_prestaspot%'");
        foreach ($names as $name) {
            update_option($name, (int)get_option($name) - $seconds);
        }
    }

    /** Drops everything the plugin has cached or remembered. */
    protected function clear_cache(): void
    {
        global $wpdb;

        $names = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_prestaspot%'");
        foreach ($names as $name) {
            delete_transient(substr($name, strlen('_transient_')));
        }
    }

    /** How often a resource was requested since the list was last cleared. */
    protected function requested(string $resource): int
    {
        return count(array_keys($this->requests, $resource, true));
    }

    protected function api(): Presta_Spot_Api
    {
        return new Presta_Spot_Api(new Presta_Spot_Settings());
    }
}
