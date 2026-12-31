<?php

namespace App\Providers;

use App\Services\Settings\SettingsInHand;
use Exception;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

class ConfigServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot(): void
    {
        try {
            $timezone = app(SettingsInHand::class)->named(name: 'timezone');
            if ($timezone) {
                date_default_timezone_set($timezone->value);
                Config::set(['timezone' => $timezone->value, 'app.timezone' => $timezone->value]);
            }
        } catch (Exception $ex) {}
    }
}
