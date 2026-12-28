<?php
/**
 * PrestaSpot PrestaShop Webservice Client
 *
 * Talks to the PrestaShop Webservice REST API and normalizes the response
 * into the flat card shape the templates render (id, name, description,
 * image_url, permalink). Results are cached in a transient.
 *
 * @package PrestaSpot
 */

if (!defined('ABSPATH')) {
    exit;
}

class Presta_Spot_Api
{
    // How long a failed request is not repeated; longer where only a settings change helps.
    private const RETRY_SECONDS = MINUTE_IN_SECONDS;
    private const RETRY_SECONDS_DENIED = 5 * MINUTE_IN_SECONDS;
    // Product ids per request, so that a large category doesn't overflow the URL.
    private const IDS_PER_REQUEST = 250;
    private const RESOURCES = array('products', 'stock_availables', 'languages', 'currencies', 'configurations', 'categories');

    private Presta_Spot_Settings $settings;
    // Seconds until the request that last returned null may be repeated.
    private int $retry_in = 0;

    public function __construct(Presta_Spot_Settings $settings)
    {
        $this->settings = $settings;
    }

    public function get_products(int $limit, int $category_id = 0, bool $on_sale = false, string $sort = '', int $language_override_id = 0): array
    {
        $settings = $this->settings->get_all();
        $shop_url = $settings[Presta_Spot_Settings::SHOP_URL];
        $api_key = $settings[Presta_Spot_Settings::API_KEY];

        if (empty($shop_url) || empty($api_key)) {
            return array();
        }

        $limit = max(1, $limit);
        $language_id = $this->resolve_language_id($shop_url, $api_key, $language_override_id);
        $image_type = $this->settings->get_image_type();
        $cache_key = 'prestaspot_products_v2_' . md5(self::connection_id($shop_url, $api_key) . '|' . $limit . '|' . $category_id . '|' . $language_id . '|' . ($on_sale ? '1' : '0') . '|' . $sort . '|' . $image_type);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $retry_in = 0;
        $products = $this->fetch_products($shop_url, $api_key, $limit, $category_id, $language_id, $on_sale, $sort, $image_type, $retry_in);
        if (null === $products) {
            $last = get_transient($cache_key . '_last');
            return is_array($last) ? $last : array();
        }

        $ttl = $settings[Presta_Spot_Settings::CACHE_DURATION];
        if ($retry_in > 0) {
            // Currency or stock is missing: keep the list only until that may be asked again.
            set_transient($cache_key, $products, min($ttl, $retry_in));
        } else {
            set_transient($cache_key, $products, $ttl);
            set_transient($cache_key . '_last', $products, max($ttl, DAY_IN_SECONDS));
        }

        return $products;
    }

    // Null if the products can't be fetched; $retry_in is set if only a part of their data is missing.
    private function fetch_products(string $shop_url, string $api_key, int $limit, int $category_id, int $language_id, bool $on_sale, string $sort, string $image_type, int &$retry_in): ?array
    {
        $args = array(
            // "price" is tax-excluded - the tax-aware computed-price mechanism only works per-product, not on this list endpoint.
            // Stock is deliberately NOT requested here - "quantity" has no getter on Product's webservice
            // mapping and always comes back 0; real stock is fetched separately via get_stock_quantities().
            'display' => '[id,name,description_short,link_rewrite,id_default_image,price,on_sale]',
            'filter[active]' => '1',
            'limit' => '0,' . $limit,
        );
        $assigned = null;
        if ($category_id > 0) {
            $assigned = $this->get_category_product_ids($shop_url, $api_key, $category_id);
            if (array() === $assigned) {
                return array(); // an empty category must not turn into "no filter"
            }
            if (null === $assigned) {
                if (!$this->was_denied()) {
                    return null;
                }
                // The key may not read categories: only the main category can be filtered then.
                $args['filter[id_category_default]'] = (string)$category_id;
            }
        }
        if ($on_sale) {
            $args['filter[on_sale]'] = '1';
        }
        if ($language_id > 0) {
            // "language" (not filter[]) makes multilingual fields come back
            // as plain strings in that language instead of an {id,value}[] array.
            $args['language'] = (string)$language_id;
        }
        $args = array_merge($args, self::build_sort_args($sort));
        if ($assigned && '' !== $sort && 0 === strpos($sort, 'date_')) {
            $args['display'] = str_replace(']', ',date_add]', $args['display']); // needed to merge the parts
        }

        $raw_products = $this->request_products($shop_url, $api_key, $args, $assigned, $limit, $sort);
        if (null === $raw_products) {
            return null;
        }

        $currency = $this->get_shop_currency($shop_url, $api_key);
        if (null === $currency) {
            $retry_in = $this->retry_in;
            $currency = array('symbol' => '', 'precision' => 2);
        }

        $configuration = $this->get_shop_configuration($shop_url, $api_key);
        $managed = null === $configuration ? null : !empty($configuration['PS_STOCK_MANAGEMENT']);
        $quantities = $managed
            ? $this->get_stock_quantities($shop_url, $api_key, array_map(fn($product) => absint($product['id'] ?? 0), $raw_products))
            : array();
        if (null === $managed || null === $quantities) {
            $retry_in = $retry_in > 0 ? min($retry_in, $this->retry_in) : $this->retry_in;
            $quantities = array();
        }

        $link = $this->product_link($shop_url, $api_key, $language_id, !empty($configuration['PS_REWRITING_SETTINGS']));

        return array_map(fn($product) => $this->normalize_product($product, $shop_url, $image_type, $currency, $quantities, $link), $raw_products);
    }

    /**
     * What goes before and after the product id. With friendly URLs and several
     * languages only the path prefix selects one (PrestaShop 9.1 ignores id_lang).
     *
     * @return array{0: string, 1: string}
     */
    private function product_link(string $shop_url, string $api_key, int $language_id, bool $friendly_urls): array
    {
        $path = 'index.php';
        $suffix = '';
        if ($language_id > 0) {
            $codes = array_column($this->get_shop_languages($shop_url, $api_key), 'iso_code', 'id');
            if ($friendly_urls && count($codes) > 1 && !empty($codes[$language_id])) {
                $path = $codes[$language_id] . '/';
            } else {
                $suffix = '&id_lang=' . $language_id;
            }
        }

        return array(trailingslashit($shop_url) . $path . '?controller=product&id_product=', $suffix);
    }

    // One request, or several if there are too many ids for one.
    private function request_products(string $shop_url, string $api_key, array $args, ?array $ids, int $limit, string $sort): ?array
    {
        $parts = $ids ? array_chunk($ids, self::IDS_PER_REQUEST) : array(null);
        $rows = array();
        foreach ($parts as $part) {
            if (null !== $part) {
                $args['filter[id]'] = '[' . implode('|', $part) . ']';
            }
            $found = $this->request($shop_url, $api_key, 'products', $args);
            if (null === $found) {
                return null;
            }
            $rows = array_merge($rows, $found);
            // Unsorted means by id, so the earlier parts come first.
            if ('' === $sort && count($rows) >= $limit) {
                break;
            }
        }

        return count($parts) > 1 ? array_slice(self::sort_rows($rows, $sort), 0, $limit) : $rows;
    }

    // Orders rows from several requests the way the webservice orders one.
    public static function sort_rows(array $rows, string $sort): array
    {
        [$field, $direction] = array_pad(explode('_', $sort, 2), 2, '');
        $key = function (array $row) use ($field) {
            if ('name' === $field) {
                $name = self::comparable_name(self::localized_value($row['name'] ?? ''));
                return function_exists('remove_accents') ? remove_accents($name) : $name;
            }
            if ('price' === $field) {
                return (float)($row['price'] ?? 0);
            }
            return 'date' === $field ? (string)($row['date_add'] ?? '') : (int)($row['id'] ?? 0);
        };
        $sign = 'desc' === $direction ? -1 : 1;
        usort($rows, function (array $a, array $b) use ($key, $sign) {
            $first = $key($a);
            $second = $key($b);
            $order = is_string($first) ? strcmp($first, $second) : $first <=> $second;
            return $sign * $order ?: (int)$a['id'] <=> (int)$b['id'];
        });

        return $rows;
    }

    /**
     * Ids of all products assigned to a category, ascending; null if unknown.
     */
    private function get_category_product_ids(string $shop_url, string $api_key, int $category_id): ?array
    {
        $cache_key = 'prestaspot_category_products_' . self::connection_id($shop_url, $api_key) . '_' . $category_id;
        $cached = get_transient($cache_key);
        if (false !== $cached) {
            return $cached;
        }

        $args = array('display' => 'full', 'filter[id]' => (string)$category_id);
        // A language that has the texts: a missing translation makes PrestaShop answer 500.
        $languages = $this->get_shop_languages($shop_url, $api_key);
        if ($languages) {
            $args['language'] = (string)$languages[0]['id'];
        }

        $rows = $this->request($shop_url, $api_key, 'categories', $args);
        if (null === $rows) {
            $last = $this->was_denied() ? false : get_transient($cache_key . '_last');
            return is_array($last) ? $last : null;
        }

        $ids = array_map(fn($product) => absint($product['id'] ?? 0), $rows[0]['associations']['products'] ?? array());
        sort($ids);

        $ttl = $this->settings->get(Presta_Spot_Settings::CACHE_DURATION);
        set_transient($cache_key, $ids, $ttl);
        set_transient($cache_key . '_last', $ids, max($ttl, DAY_IN_SECONDS));

        return $ids;
    }

    // Whether the request that last returned null was refused (401/403) rather than disturbed.
    private function was_denied(): bool
    {
        return self::RETRY_SECONDS_DENIED === $this->retry_in;
    }

    // public static for direct Unit-test coverage (see tests/Unit/ and .doc/TESTING.md).
    public static function build_sort_args(string $sort): array
    {
        $fields = array(
            Presta_Spot_Settings::SORT_NAME_ASC => array('name', 'ASC'),
            Presta_Spot_Settings::SORT_NAME_DESC => array('name', 'DESC'),
            Presta_Spot_Settings::SORT_PRICE_ASC => array('price', 'ASC'),
            Presta_Spot_Settings::SORT_PRICE_DESC => array('price', 'DESC'),
            Presta_Spot_Settings::SORT_DATE_ASC => array('date_add', 'ASC'),
            Presta_Spot_Settings::SORT_DATE_DESC => array('date_add', 'DESC'),
        );
        if (!isset($fields[$sort])) {
            return array();
        }

        [$field, $direction] = $fields[$sort];
        $args = array('sort' => $field . '_' . $direction);
        if ('date_add' === $field) {
            // date_add needs this flag or the webservice rejects it outright.
            $args['date'] = '1';
        }

        return $args;
    }

    // Stripping tags alone would glue paragraphs and list items together.
    private static function plain_text(string $html): string
    {
        $spaced = preg_replace('#</(p|li|div|h[1-6])>|<br\b[^>]*>#i', '$0 ', $html);

        // Not \s: non-breaking spaces stay as they are.
        return trim((string)preg_replace('/[ \t\r\n]+/', ' ', wp_strip_all_tags((string)$spaced)));
    }

    private function normalize_product(array $product, string $shop_url, string $image_type, array $currency, array $quantities, array $link): array
    {
        $id = absint($product['id'] ?? 0);

        return array(
            'id' => $id,
            'name' => wp_strip_all_tags(self::localized_value($product['name'] ?? '')),
            'description' => self::plain_text(self::localized_value($product['description_short'] ?? '')),
            'image_url' => self::build_image_url($shop_url, $product['id_default_image'] ?? '', $image_type),
            'permalink' => $link[0] . $id . $link[1],
            'price' => isset($product['price']) ? self::format_price((float)$product['price'], $currency) : '',
            'on_sale' => !empty($product['on_sale']),
            // '' when the shop doesn't track stock, or this product's quantity couldn't be fetched.
            'stock_status' => isset($quantities[$id]) ? ($quantities[$id] > 0 ? 'in_stock' : 'out_of_stock') : '',
        );
    }

    /**
     * Bulk-fetches real stock quantities for the given product ids in one request.
     * Not from /api/products - its "quantity" field has no getter and always
     * reads back 0 (confirmed against PrestaShop's own Product class source).
     * id_product_attribute=0 is PrestaShop's own maintained aggregate row -
     * a plain product's own stock, or the sum across all its combinations.
     *
     * @param int[] $product_ids
     * @return array<int, int>|null id_product => quantity
     */
    private function get_stock_quantities(string $shop_url, string $api_key, array $product_ids): ?array
    {
        $product_ids = array_values(array_unique(array_filter($product_ids)));
        if (empty($product_ids)) {
            return array();
        }

        $rows = $this->request($shop_url, $api_key, 'stock_availables', array(
            'display' => '[id_product,quantity]',
            'filter[id_product]' => '[' . implode('|', $product_ids) . ']',
            'filter[id_product_attribute]' => '0',
        ));
        if (null === $rows) {
            return null;
        }

        $quantities = array();
        foreach ($rows as $stock) {
            $quantities[absint($stock['id_product'] ?? 0)] = (int)($stock['quantity'] ?? 0);
        }

        return $quantities;
    }

    public static function format_price(float $amount, array $currency): string
    {
        $formatted = number_format($amount, $currency['precision'], '.', '');
        return '' !== $currency['symbol'] ? trim($formatted . ' ' . $currency['symbol']) : $formatted;
    }

    /**
     * PrestaShop returns multilingual fields as a plain string (scoped
     * request) or an array of {id, value} pairs (unscoped) - normalize both.
     */
    public static function localized_value(mixed $value): string
    {
        if (is_array($value)) {
            $first = reset($value);
            return is_array($first) ? (string)($first['value'] ?? '') : (string)$first;
        }
        return (string)$value;
    }

    /**
     * Public shop image path (/img/p/1/2/3/123-medium_default.jpg) - never
     * the webservice route, which would need the API key in the page's HTML.
     */
    public static function build_image_url(string $shop_url, mixed $image_id, string $image_type): string
    {
        $image_id = is_array($image_id) ? ($image_id['value'] ?? '') : $image_id;
        $image_id = (string)$image_id;
        if (!ctype_digit($image_id) || (int)$image_id <= 0 || '' === Presta_Spot_Settings::sanitize_image_type_name($image_type)) {
            return '';
        }
        $folders = implode('/', str_split((string)(int)$image_id));
        return rtrim($shop_url, '/') . "/img/p/$folders/$image_id-$image_type.jpg";
    }

    /**
     * The shop language to request: the chosen one while it is active, else the
     * one matching the page, else the first active one. Scoping matters, as
     * unscoped multilingual fields can 500 the webservice.
     */
    private function resolve_language_id(string $shop_url, string $api_key, int $choice): int
    {
        $languages = $this->get_shop_languages($shop_url, $api_key);
        $ids = array_column($languages, 'id');
        // Without the list (e.g. no languages permission) the choice can't be checked.
        if (!$ids || in_array($choice, $ids, true)) {
            return $choice;
        }

        return self::match_language($this->get_current_locale(), $languages) ?: $ids[0];
    }

    /**
     * Best match for a locale such as "en_GB" or "de_DE_formal": the full locale,
     * then the language part of language_code, then iso_code. 0 if none.
     *
     * @param array<int, array{id: int, iso_code: string, language_code: string, locale: string}> $languages
     */
    public static function match_language(string $locale, array $languages): int
    {
        if ('' === $locale) {
            return 0;
        }

        $parts = explode('-', strtolower(str_replace('_', '-', $locale)));
        $full = implode('-', array_slice($parts, 0, 2));
        $rules = array(
            fn($language) => $full === $language['locale'] || $full === $language['language_code'],
            fn($language) => $parts[0] === explode('-', $language['language_code'])[0],
            fn($language) => $parts[0] === $language['iso_code'],
        );
        foreach ($rules as $matches) {
            foreach ($languages as $language) {
                if ($matches($language)) {
                    return $language['id'];
                }
            }
        }

        return 0;
    }

    // Polylang first, then WPML (both at once isn't realistic), else WordPress's own.
    private function get_current_locale(): string
    {
        // Not determine_locale(): in the editor preview that is the user's profile language.
        return $this->get_current_polylang_locale() ?: $this->get_current_wpml_locale() ?: (string)get_locale();
    }

    // Polylang's "slug" is admin-editable and not guaranteed ISO 639-1
    // (could be renamed to "deutsch"), so the locale is used instead.
    private function get_current_polylang_locale(): string
    {
        if (!function_exists('pll_current_language')) {
            return '';
        }

        return (string)pll_current_language('locale');
    }

    // Same issue as Polylang's slug: WPML's own codes aren't always ISO
    // 639-1 (e.g. "zh-hans"), so its per-language default_locale is used instead.
    private function get_current_wpml_locale(): string
    {
        if (!defined('ICL_SITEPRESS_VERSION')) {
            return '';
        }

        $current_code = apply_filters('wpml_current_language', null);
        if (empty($current_code)) {
            return '';
        }

        $languages = apply_filters('wpml_active_languages', null, array('skip_missing' => 0));
        return (string)($languages[$current_code]['default_locale'] ?? '');
    }

    /**
     * The shop's active languages; codes and locales in lower case.
     *
     * @return array<int, array{id: int, name: string, iso_code: string, language_code: string, locale: string}>
     */
    private function get_shop_languages(string $shop_url, string $api_key): array
    {
        $rows = $this->get_reference_data(
            'prestaspot_languages_v2_' . self::connection_id($shop_url, $api_key),
            $shop_url,
            $api_key,
            'languages',
            array('display' => '[id,name,iso_code,language_code,locale]', 'filter[active]' => '1')
        );

        // Unlike product/category names, a language's own "name" isn't itself
        // translated per-language - it's already a single plain string.
        return array_map(
            fn($language) => array(
                'id' => absint($language['id'] ?? 0),
                'name' => (string)($language['name'] ?? ''),
                'iso_code' => strtolower((string)($language['iso_code'] ?? '')),
                'language_code' => strtolower((string)($language['language_code'] ?? '')),
                'locale' => strtolower((string)($language['locale'] ?? '')),
            ),
            $rows ?? array()
        );
    }

    // Separates what is remembered per shop and key, without storing the key itself.
    private static function connection_id(string $shop_url, string $api_key): string
    {
        return md5($shop_url . '|' . $api_key);
    }

    /**
     * Slow-changing shop data: fresh for a day. While it can't be fetched, the
     * last good answer (kept a week) is used; null if there is none.
     */
    private function get_reference_data(string $cache_key, string $shop_url, string $api_key, string $resource, array $args): ?array
    {
        $cached = get_transient($cache_key);
        if (false !== $cached) {
            return $cached;
        }

        $rows = $this->request($shop_url, $api_key, $resource, $args);
        if (null === $rows) {
            $last = get_transient($cache_key . '_last');
            return is_array($last) ? $last : null;
        }

        set_transient($cache_key, $rows, DAY_IN_SECONDS);
        set_transient($cache_key . '_last', $rows, WEEK_IN_SECONDS);

        return $rows;
    }

    /**
     * One webservice GET. Returns the resource's rows, or null on failure.
     * A failed request is not repeated for a while.
     */
    private function request(string $shop_url, string $api_key, string $resource, array $args): ?array
    {
        $args['output_format'] = 'JSON';
        $url = add_query_arg($args, trailingslashit($shop_url) . 'api/' . $resource);
        $connection = self::connection_id($shop_url, $api_key);
        // An unreachable shop blocks everything, an HTTP error only the request that got it.
        $unreachable_key = 'prestaspot_down_' . $connection;
        $failed_key = 'prestaspot_failed_' . md5($connection . $url);
        $blocked = get_transient($unreachable_key) ?: get_transient($failed_key);
        if (false !== $blocked) {
            $this->retry_in = (int)$blocked;
            return null;
        }

        list($response, $final_url) = self::get_from_shop($url, $api_key);

        if (is_wp_error($response)) {
            $this->retry_in = self::RETRY_SECONDS;
            set_transient($unreachable_key, $this->retry_in, $this->retry_in);
            $this->report_error($resource, $connection, $response->get_error_message());
            return null;
        }

        $code = (int)wp_remote_retrieve_response_code($response);
        if (200 !== $code) {
            $this->retry_in = in_array($code, array(401, 403), true) ? self::RETRY_SECONDS_DENIED : self::RETRY_SECONDS;
            set_transient($failed_key, $this->retry_in, $this->retry_in);
            $redirected = $code >= 300 && $code < 400;
            $this->report_error($resource, $connection, $redirected ? self::describe_wrong_answer($shop_url, $final_url) : 'HTTP ' . $code);
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        // The webservice answers an empty list with "[]", anything else under the resource's name.
        if (array() !== $body && !is_array($body[$resource] ?? null)) {
            $this->retry_in = self::RETRY_SECONDS;
            set_transient($failed_key, $this->retry_in, $this->retry_in);
            $this->report_error($resource, $connection, self::describe_wrong_answer($shop_url, $final_url));
            return null;
        }

        delete_transient(self::error_key($resource, $connection));

        return $body[$resource] ?? array();
    }

    /**
     * GET with the API key. Redirects are followed here, since WordPress would
     * pass the key on to any host.
     *
     * @return array{0: array|WP_Error, 1: string} the last response and the address it points to
     */
    private static function get_from_shop(string $url, string $api_key): array
    {
        for ($hops = 0; ; $hops++) {
            $response = wp_remote_get($url, array(
                'headers' => array('Authorization' => 'Basic ' . base64_encode($api_key . ':')),
                'timeout' => 10,
                'redirection' => 0,
            ));
            $location = is_wp_error($response) ? '' : wp_remote_retrieve_header($response, 'location');
            $code = is_wp_error($response) ? 0 : (int)wp_remote_retrieve_response_code($response);
            if ($code < 300 || $code >= 400 || !is_string($location) || '' === $location) {
                return array($response, $url);
            }
            $target = WP_Http::make_absolute_url($location, $url);
            if ($hops >= 5 || !self::keeps_key($url, $target)) {
                return array($response, $target);
            }
            $url = $target;
        }
    }

    // Same host (with or without "www."), same port, and never from https down to http.
    public static function keeps_key(string $from, string $to): bool
    {
        $a = parse_url($from);
        $b = parse_url($to);
        if (empty($a['host']) || empty($b['host']) || empty($a['scheme']) || empty($b['scheme'])) {
            return false;
        }
        $host = fn(array $url) => preg_replace('/^www\./', '', strtolower($url['host']));
        $schemes = array(strtolower($a['scheme']), strtolower($b['scheme']));

        return $host($a) === $host($b)
            && ($a['port'] ?? null) === ($b['port'] ?? null)
            && ($schemes[0] === $schemes[1] || array('http', 'https') === $schemes);
    }

    // Names a redirect target, which is usually the address the shop wants.
    private static function describe_wrong_answer(string $shop_url, string $final_url): string
    {
        $target = self::origin($final_url);
        if ('' !== $target && $target !== self::origin($shop_url)) {
            /* translators: %s: address the shop redirects to */
            return sprintf(__('the shop redirects to %s – please enter that address as the shop URL', 'prestaspot'), $target);
        }

        return __('the answer is not from the PrestaShop webservice – please check the shop URL', 'prestaspot');
    }

    private static function origin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * What currently can't be fetched with the configured shop and key.
     *
     * @return string[] one message per failing resource
     */
    public function get_errors(): array
    {
        $settings = $this->settings->get_all();
        $connection = self::connection_id($settings[Presta_Spot_Settings::SHOP_URL], $settings[Presta_Spot_Settings::API_KEY]);
        $messages = array_map(fn($resource) => get_transient(self::error_key($resource, $connection)), self::RESOURCES);

        return array_values(array_filter($messages));
    }

    private static function error_key(string $resource, string $connection): string
    {
        return 'prestaspot_api_error_' . $resource . '_' . $connection;
    }

    // Kept until the resource is fetched successfully; a week covers a site without visitors.
    private function report_error(string $resource, string $connection, string $message): void
    {
        /* translators: 1: kind of data, e.g. "products", 2: what went wrong */
        set_transient(self::error_key($resource, $connection), sprintf(__('PrestaSpot: unable to fetch %1$s – %2$s', 'prestaspot'), $resource, $message), WEEK_IN_SECONDS);
        error_log('[PrestaSpot] API error fetching ' . $resource . ': ' . $message);
    }

    /**
     * Public (unlike get_shop_languages()) - backs the block editor's language
     * picker (see index.js) and the shortcode's language-code resolution below.
     *
     * @return array<int, array{id: int, name: string, iso_code: string}>
     */
    public function get_languages(): array
    {
        $settings = $this->settings->get_all();
        $shop_url = $settings[Presta_Spot_Settings::SHOP_URL];
        $api_key = $settings[Presta_Spot_Settings::API_KEY];

        if (empty($shop_url) || empty($api_key)) {
            return array();
        }

        return $this->get_shop_languages($shop_url, $api_key);
    }

    /**
     * Case-insensitive match against PrestaShop's own iso_code (e.g. "de", or
     * "gb" for English - not always the ISO code you'd expect); 0 (= automatic
     * detection) if nothing matches.
     */
    public function resolve_language_id_by_code(string $code): int
    {
        $code = strtolower($code);
        foreach ($this->get_languages() as $language) {
            if ($code === $language['iso_code']) {
                return $language['id'];
            }
        }

        return 0;
    }

    /**
     * No "default currency" flag exists on this resource, so this just picks the first active one.
     *
     * @return array{symbol: string, precision: int}|null
     */
    private function get_shop_currency(string $shop_url, string $api_key): ?array
    {
        $args = array(
            'display' => '[symbol,precision]',
            'filter[active]' => '1',
            'limit' => '0,1',
        );
        // Unscoped + untranslated symbol can 500 the webservice.
        $languages = $this->get_shop_languages($shop_url, $api_key);
        if (!empty($languages)) {
            $args['language'] = (string)$languages[0]['id'];
        }

        $rows = $this->get_reference_data('prestaspot_currency_' . self::connection_id($shop_url, $api_key), $shop_url, $api_key, 'currencies', $args);
        if (null === $rows) {
            return null;
        }

        return array(
            'symbol' => self::localized_value($rows[0]['symbol'] ?? ''),
            'precision' => absint($rows[0]['precision'] ?? 2),
        );
    }

    /**
     * The shop settings that matter here, name => value. PS_STOCK_MANAGEMENT: a
     * demo/import shop can have every quantity at an unpopulated 0, so that is
     * checked before treating a quantity as meaningful. Null (unknown) shows no
     * stock status, since a false "out of stock" is worse than none.
     */
    private function get_shop_configuration(string $shop_url, string $api_key): ?array
    {
        $rows = $this->get_reference_data('prestaspot_configuration_' . self::connection_id($shop_url, $api_key), $shop_url, $api_key, 'configurations', array(
            'display' => '[name,value]',
            'filter[name]' => '[PS_STOCK_MANAGEMENT|PS_REWRITING_SETTINGS]',
        ));

        return null === $rows ? null : array_column($rows, 'value', 'name');
    }

    /**
     * Public (unlike the other shop-data getters) - also used by the REST route in Presta_Spot_Block.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function get_categories(): array
    {
        return $this->find_categories() ?? array();
    }

    // Null while the category list can't be fetched.
    private function find_categories(): ?array
    {
        $settings = $this->settings->get_all();
        $shop_url = $settings[Presta_Spot_Settings::SHOP_URL];
        $api_key = $settings[Presta_Spot_Settings::API_KEY];

        if (empty($shop_url) || empty($api_key)) {
            return array();
        }

        $args = array(
            'display' => '[id,name]',
            'filter[active]' => '1',
        );
        // Same untranslated-field 500 as get_shop_currency() above.
        $languages = $this->get_shop_languages($shop_url, $api_key);
        if (!empty($languages)) {
            $args['language'] = (string)$languages[0]['id'];
        }

        $rows = $this->get_reference_data('prestaspot_categories_' . self::connection_id($shop_url, $api_key), $shop_url, $api_key, 'categories', $args);
        if (null === $rows) {
            return null;
        }

        $categories = array_map(
            fn($category) => array(
                'id' => absint($category['id'] ?? 0),
                'name' => self::localized_value($category['name'] ?? ''),
            ),
            $rows
        );
        usort($categories, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $categories;
    }

    /**
     * Case-insensitive exact match; 0 (= no filter) if nothing matches, null
     * if the category list is unavailable.
     */
    public function resolve_category_id_by_name(string $name): ?int
    {
        $categories = $this->find_categories();
        if (null === $categories) {
            return null;
        }

        $wanted = self::comparable_name($name);
        foreach ($categories as $category) {
            if (self::comparable_name($category['name']) === $wanted) {
                return $category['id'];
            }
        }

        return 0;
    }

    // WordPress may store "&" as "&amp;" in a shortcode; strtolower() would leave "Ö" alone.
    private static function comparable_name(string $name): string
    {
        $name = trim(html_entity_decode($name, ENT_QUOTES, 'UTF-8'));

        return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    }
}
