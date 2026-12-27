<?php

declare(strict_types=1);

namespace PrestaSpot\Tests;

use PHPUnit\Framework\TestCase;

final class PackageFilesTest extends TestCase
{
    public function test_the_domain_path_of_the_plugin_header_holds_the_translation_template(): void
    {
        $plugin = dirname(__DIR__, 2) . '/prestaspot';
        $this->assertSame(1, preg_match('/^ \* Domain Path: (\S+)/m', (string)file_get_contents($plugin . '/prestaspot.php'), $match));

        $template = $plugin . $match[1] . '/prestaspot.pot';
        $this->assertFileExists($template);
        $this->assertStringContainsString('msgid "No products to display."', (string)file_get_contents($template));
    }

    public function test_composer_lint_has_a_ruleset(): void
    {
        $this->assertFileExists(dirname(__DIR__, 2) . '/phpcs.xml.dist');
    }
}
