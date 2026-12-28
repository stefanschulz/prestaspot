<?php

declare(strict_types=1);

namespace PrestaSpot\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Presta_Spot_Api;

/** A WordPress locale against the shop's languages: full locale, then language_code, then iso_code. */
final class LanguageMatchTest extends TestCase
{
    private const LANGUAGES = [
        ['id' => 1, 'iso_code' => 'pt', 'language_code' => 'pt-pt', 'locale' => 'pt-pt'],
        ['id' => 2, 'iso_code' => 'br', 'language_code' => 'pt-br', 'locale' => 'pt-br'],
        ['id' => 3, 'iso_code' => 'gb', 'language_code' => 'en-gb', 'locale' => 'en-gb'],
        ['id' => 4, 'iso_code' => 'nl', 'language_code' => '', 'locale' => ''],
    ];

    public static function localeProvider(): array
    {
        return [
            'full locale' => ['pt_BR', 2],
            'full locale with a variant' => ['pt_PT_ao90', 1],
            'language part of the language code' => ['en_US', 3],
            'iso code only' => ['nl_NL', 4],
            'no match' => ['it_IT', 0],
            'empty' => ['', 0],
        ];
    }

    #[Test]
    #[DataProvider('localeProvider')]
    public function findsTheShopLanguage(string $locale, int $expected): void
    {
        $this->assertSame($expected, Presta_Spot_Api::match_language($locale, self::LANGUAGES));
    }
}
