<?php

declare(strict_types=1);

namespace PrestaSpot\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Presta_Spot_Updater;

class UpdaterTest extends TestCase
{
    private const BASE = 'https://www.the-loom.de/extensions/prestaspot/';
    private const OWN_FILE = 'prestaspot/prestaspot.php';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/wp-http-stubs.php';
    }

    private static function manifest(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'prestaspot',
            'name' => 'PrestaSpot',
            'version' => '9.0.0',
            'url' => self::BASE,
            'package' => self::BASE . 'prestaspot-9.0.0.zip',
            'requires' => '6.4',
            'requires_php' => '8.0',
            'tested' => '',
            'sha256' => str_repeat('a', 64),
            'changelog' => '<p>New.</p><script>x()</script>',
        ], $overrides);
    }

    private static function respond(string $body, int $code = 200): void
    {
        $GLOBALS['prestaspot_http_response'] = ['code' => $code, 'body' => $body];
    }

    #[Test]
    public function ownPluginGetsTheManifestData(): void
    {
        self::respond(json_encode(self::manifest()));

        $update = Presta_Spot_Updater::check_update(false, [], self::OWN_FILE);

        $this->assertSame('prestaspot', $update['slug']);
        $this->assertSame('9.0.0', $update['version']);
        $this->assertSame(self::BASE, $update['url']);
        $this->assertSame(self::BASE . 'prestaspot-9.0.0.zip', $update['package']);
        $this->assertSame('8.0', $update['requires_php']);
    }

    #[Test]
    public function otherPluginsAreLeftAlone(): void
    {
        self::respond(json_encode(self::manifest()));

        $this->assertFalse(Presta_Spot_Updater::check_update(false, [], 'other/other.php'));
    }

    public static function unusableResponses(): array
    {
        $good = json_encode(self::manifest());

        return [
            'HTTP status' => [$good, 404],
            'broken JSON' => ['{"version":', 200],
            'JSON scalar' => ['"9.0.0"', 200],
            'no version' => [json_encode(self::manifest(['version' => ''])), 200],
            'no checksum' => [json_encode(self::manifest(['sha256' => ''])), 200],
            'foreign package' => [json_encode(self::manifest(['package' => 'https://example.com/prestaspot.zip'])), 200],
            'lookalike host' => [json_encode(self::manifest(['package' => 'https://www.the-loom.de.example.com/x.zip'])), 200],
        ];
    }

    #[Test]
    #[DataProvider('unusableResponses')]
    public function unusableResponseChangesNothing(string $body, int $code): void
    {
        self::respond($body, $code);

        $this->assertFalse(Presta_Spot_Updater::check_update(false, [], self::OWN_FILE));
        $this->assertFalse(Presta_Spot_Updater::plugin_information(false, 'plugin_information', (object) ['slug' => 'prestaspot']));
    }

    #[Test]
    public function transportErrorChangesNothing(): void
    {
        $GLOBALS['prestaspot_http_response'] = new \WP_Error();

        $this->assertFalse(Presta_Spot_Updater::check_update(false, [], self::OWN_FILE));
    }

    private static function download(string $sha256, $body = 'zip', string $plugin = self::OWN_FILE)
    {
        $package = self::BASE . 'prestaspot-9.0.0.zip';
        $GLOBALS['prestaspot_updates'] = (object) [
            'response' => [self::OWN_FILE => (object) ['package' => $package, 'sha256' => $sha256]],
        ];
        $GLOBALS['prestaspot_package'] = $body;

        return Presta_Spot_Updater::verified_download(false, $package, null, ['plugin' => $plugin]);
    }

    #[Test]
    public function matchingPackageIsHandedToTheUpgrader(): void
    {
        $file = self::download(strtoupper(hash('sha256', 'zip')));

        $this->assertSame('zip', file_get_contents($file));
        unlink($file);
    }

    #[Test]
    public function alteredPackageIsRejectedAndDeleted(): void
    {
        $result = self::download(hash('sha256', 'zip'), 'tampered');

        $this->assertSame('prestaspot_checksum', $result->code);
        $this->assertFileDoesNotExist($GLOBALS['prestaspot_downloaded']);
    }

    #[Test]
    public function missingChecksumStopsTheUpdate(): void
    {
        $this->assertSame('prestaspot_no_checksum', self::download('')->code);
    }

    #[Test]
    public function downloadErrorIsPassedOn(): void
    {
        $error = new \WP_Error('http_404');

        $this->assertSame($error, self::download(str_repeat('a', 64), $error));
    }

    #[Test]
    public function otherDownloadsAreLeftAlone(): void
    {
        $this->assertFalse(self::download(str_repeat('a', 64), 'zip', 'other/other.php'));
        $this->assertSame('/tmp/x.zip', Presta_Spot_Updater::verified_download('/tmp/x.zip', 'x', null, ['plugin' => self::OWN_FILE]));
    }

    #[Test]
    public function detailsModalGetsSanitizedChangelog(): void
    {
        self::respond(json_encode(self::manifest()));

        $info = Presta_Spot_Updater::plugin_information(false, 'plugin_information', (object) ['slug' => 'prestaspot']);

        $this->assertSame('PrestaSpot', $info->name);
        $this->assertSame(self::BASE . 'prestaspot-9.0.0.zip', $info->download_link);
        $this->assertStringNotContainsString('<script', $info->sections['changelog']);
    }

    #[Test]
    public function detailsModalIgnoresOtherRequests(): void
    {
        self::respond(json_encode(self::manifest()));

        $this->assertFalse(Presta_Spot_Updater::plugin_information(false, 'plugin_information', (object) ['slug' => 'akismet']));
        $this->assertFalse(Presta_Spot_Updater::plugin_information(false, 'query_plugins', (object) []));
    }
}
