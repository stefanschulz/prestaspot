<?php
/**
 * Minimal stand-ins for the WordPress functions Presta_Spot_Updater calls.
 * UpdaterTest feeds them through $GLOBALS.
 */

define('PRESTASPOT_PLUGIN_DIR', '/plugins/prestaspot/');

class WP_Error
{
    public function __construct(public string $code = '', public string $message = '')
    {
    }
}

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function get_site_transient(string $name)
{
    return $GLOBALS['prestaspot_updates'];
}

/** Writes the package body to a temp file, like WordPress' download_url(). */
function download_url(string $url, int $timeout = 300)
{
    $body = $GLOBALS['prestaspot_package'];
    if ($body instanceof WP_Error) {
        return $body;
    }
    $file = tempnam(sys_get_temp_dir(), 'ps');
    file_put_contents($file, $body);
    $GLOBALS['prestaspot_downloaded'] = $file;

    return $file;
}

function wp_delete_file(string $file): void
{
    unlink($file);
}

function plugin_basename(string $file): string
{
    return basename(dirname($file)) . '/' . basename($file);
}

function wp_remote_get(string $url)
{
    return $GLOBALS['prestaspot_http_response'];
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

function wp_remote_retrieve_response_code(array $response): int
{
    return $response['code'];
}

function wp_remote_retrieve_body(array $response): string
{
    return $response['body'];
}

function wp_kses_post(string $html): string
{
    return strip_tags($html, '<h2><h3><p><ul><li><strong><em><code><a>');
}
