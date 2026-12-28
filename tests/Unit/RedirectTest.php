<?php

declare(strict_types=1);

namespace PrestaSpot\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedirectTest extends TestCase
{
    #[DataProvider('targets')]
    public function test_the_key_only_follows_a_redirect_within_the_same_shop(bool $expected, string $from, string $to): void
    {
        $this->assertSame($expected, \Presta_Spot_Api::keeps_key($from, $to));
    }

    public static function targets(): array
    {
        return [
            'same origin' => [true, 'https://shop.test/api/x', 'https://shop.test/shop/api/x'],
            'upgrade to https' => [true, 'http://shop.test/api/x', 'https://shop.test/api/x'],
            'www added' => [true, 'https://shop.test/api/x', 'https://www.shop.test/api/x'],
            'www dropped, host case' => [true, 'https://www.shop.test/api/x', 'https://Shop.Test/api/x'],
            'other host' => [false, 'https://shop.test/api/x', 'https://evil.test/api/x'],
            'subdomain' => [false, 'https://shop.test/api/x', 'https://cdn.shop.test/api/x'],
            'lookalike' => [false, 'https://shop.test/api/x', 'https://shop.test.evil.test/api/x'],
            'downgrade to http' => [false, 'https://shop.test/api/x', 'http://shop.test/api/x'],
            'other port' => [false, 'https://shop.test/api/x', 'https://shop.test:8443/api/x'],
            'no host' => [false, 'https://shop.test/api/x', 'file:///etc/passwd'],
        ];
    }
}
