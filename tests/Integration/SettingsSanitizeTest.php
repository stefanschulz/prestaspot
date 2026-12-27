<?php

declare(strict_types=1);

/** options.php hands a registered field that the request doesn't contain to its sanitizer as null. */
final class SettingsSanitizeTest extends IntegrationTestCase
{
    public function test_a_missing_or_malformed_field_yields_the_default(): void
    {
        ( new Presta_Spot_Admin(new Presta_Spot_Settings()) )->register_settings();
        $defaults = Presta_Spot_Settings::PRESTASPOT_SETTINGS_DEFAULTS;

        foreach ($defaults as $key => $default) {
            $option = 'prestaspot_' . $key;
            $this->assertArrayHasKey($option, get_registered_settings());
            foreach ([null, [], ['x']] as $input) {
                $this->assertSame($default, sanitize_option($option, $input), $option . ' given ' . wp_json_encode($input));
            }
        }
    }

    public function test_an_unchecked_box_still_saves_as_off(): void
    {
        ( new Presta_Spot_Admin(new Presta_Spot_Settings()) )->register_settings();

        $this->assertFalse(sanitize_option('prestaspot_show_image', '0'));
        $this->assertTrue(sanitize_option('prestaspot_show_image', '1'));
        $this->assertSame(12, sanitize_option('prestaspot_product_count', '12'));
    }
}
