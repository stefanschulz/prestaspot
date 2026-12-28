<?php

declare(strict_types=1);

namespace PrestaSpot\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Presta_Spot_Settings;

final class HexColorTest extends TestCase
{
    public static function colorProvider(): array
    {
        return [
            'hex' => ['#2872fa', '#2872fa'],
            'short hex' => ['#abc', '#abc'],
            'var with a hex fallback' => ['var(--theme-palette-color-1, #2872fa)', '#2872fa'],
            'var without a fallback' => ['var(--theme-palette-color-1)', ''],
            'var with a named fallback' => ['var(--theme-palette-color-1, blue)', ''],
            'color-mix' => ['color-mix(in srgb, var(--accent, #2872fa) 50%, white)', ''],
            'hex with alpha' => ['#2872fa80', ''],
            'nothing' => ['', ''],
        ];
    }

    #[Test]
    #[DataProvider('colorProvider')]
    public function resolvesOnlyColorsWithAFixedHexValue(string $color, string $expected): void
    {
        $this->assertSame($expected, Presta_Spot_Settings::resolve_hex_color($color));
    }
}
