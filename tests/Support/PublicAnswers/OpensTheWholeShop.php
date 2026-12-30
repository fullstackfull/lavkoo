<?php

namespace Tests\Support\PublicAnswers;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Token;
use Tests\Support\BootsTheStorefront;
use Tests\Support\LoadsPassportKeys;
use Tests\Support\RestoresLanguageFiles;

/** {@see WholeShop} behind the real boot of the website, with its theme, and no way out to a provider. */
trait OpensTheWholeShop
{
    use BootsTheStorefront;
    use LoadsPassportKeys;
    use RestoresLanguageFiles;

    protected WholeShop $shop;

    protected function openTheWholeShop(): void
    {
        $this->rememberLanguageFiles();
        $this->loadPassportKeys();
        Http::preventStrayRequests();

        // A running shop answers a failure with its own page; the page of a developer prints the settings and the queries with it.
        config(['app.debug' => false]);
        $this->app->bound('debugbar') && $this->app['debugbar']->disable();

        // The array store hands out the very object it was given, so what one request adds to a cached row is still on it in the next. No store
        // of a running shop does that.
        config(['cache.stores.array.serialize' => true]);
        Cache::forgetDriver('array');

        $this->shop = (new WholeShop())->build();
        $this->bootForAWebRequestAt('http://localhost/');
        app('view')->addLocation(resource_path('themes/default'));

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
    }

    protected function closeTheWholeShop(): void
    {
        // A real engine keeps the marks after the test, and the next one would send its letters by a carrier of that name.
        if (Schema::hasTable('business_settings')) {
            DB::table('business_settings')->whereIn('type', ['mail_config', 'mail_config_sendgrid'])->delete();
        }
        $this->removePassportKeys();
        $this->restoreLanguageFiles();
    }

    /** The customer of the shop, on the site and in the app. */
    protected function signIn(): User
    {
        $customer = User::find(WholeShop::CUSTOMER_ID);
        $customer->withAccessToken((new Token())->forceFill(['id' => 'the-token-the-app-of-this-customer-holds']));
        $this->actingAs($customer, 'customer');
        $this->actingAs($customer, 'api');
        app('auth')->shouldUse('web');

        return $customer;
    }
}
