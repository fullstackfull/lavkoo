<?php

namespace Tests\Support;

/**
 * Reads the configuration files again under the country of a shop, as a server of that shop reads them.
 *
 * Only a country that is written before the application boots is the shop's own: overwriting one line of the configuration would leave the files that are built
 * from it speaking of the country before.
 */
trait BecomesAShopOfAnotherCountry
{
    /** What the suite had written before this test named its first country; the tests that follow find it again, however many the test names. */
    private ?string $countryOfTheSuite = null;

    protected function becomeAShopOf(string $country): void
    {
        $this->nameTheCountry($country);

        foreach (['home', 'gcc', 'fulfillment', 'marketing', 'myfatoorah', 'operational_costs'] as $file) {
            config([$file => require config_path("{$file}.php")]);
        }
    }

    protected function nameTheCountry(string $country): void
    {
        if ($this->countryOfTheSuite === null) {
            $this->countryOfTheSuite = $before = $_SERVER['STORE_HOME_COUNTRY'] ?? 'SA';
            $this->beforeApplicationDestroyed(static function () use ($before): void {
                $_SERVER['STORE_HOME_COUNTRY'] = $_ENV['STORE_HOME_COUNTRY'] = $before;
            });
        }

        $_SERVER['STORE_HOME_COUNTRY'] = $_ENV['STORE_HOME_COUNTRY'] = $country;
    }
}
