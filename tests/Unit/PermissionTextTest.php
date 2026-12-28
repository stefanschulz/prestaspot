<?php

declare(strict_types=1);

namespace PrestaSpot\Tests;

use PHPUnit\Framework\TestCase;

/** The settings page and the README must ask for the rights the client actually uses. */
final class PermissionTextTest extends TestCase
{
    public function test_settings_page_and_readme_name_every_resource_and_no_images(): void
    {
        $resources = (new \ReflectionClassConstant(\Presta_Spot_Api::class, 'RESOURCES'))->getValue();

        preg_match('/Generated under %s.*$/m', $this->read('templates/settings-page.php'), $settings);
        preg_match('/^- A PrestaShop store.*$/m', $this->read('README.md'), $readme);

        foreach ([$settings[0], $readme[0]] as $text) {
            foreach ($resources as $resource) {
                $this->assertStringContainsString($resource, $text);
            }
            $this->assertStringNotContainsString('images', $text);
        }
    }

    private function read(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 2) . '/prestaspot/' . $path);
    }
}
