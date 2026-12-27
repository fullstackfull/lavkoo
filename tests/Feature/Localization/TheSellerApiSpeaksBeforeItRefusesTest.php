<?php

namespace Tests\Feature\Localization;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A refusal of the seller application is a sentence somebody reads, so the language they asked for is in force before anything can refuse. */
class TheSellerApiSpeaksBeforeItRefusesTest extends TestCase
{
    public function test_the_language_is_put_in_force_before_the_account_or_its_market_is_refused(): void
    {
        $asked = 0;
        $refusedInAnotherLanguage = [];

        foreach (Route::getRoutes() as $route) {
            $middleware = array_values(array_filter($route->middleware(), 'is_string'));
            $refuses = array_search('seller_market', $middleware, true);

            if ($refuses === false || !str_starts_with($route->uri(), 'api/v3/seller')) {
                continue;
            }

            $asked++;
            $speaks = array_search('api_lang', $middleware, true);

            if ($speaks === false || $speaks > $refuses) {
                $refusedInAnotherLanguage[] = $route->uri();
            }
        }

        $this->assertGreaterThan(100, $asked);
        $this->assertSame([], $refusedInAnotherLanguage);
    }
}
