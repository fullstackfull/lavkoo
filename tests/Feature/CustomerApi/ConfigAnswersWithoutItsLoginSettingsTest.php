<?php

namespace Tests\Feature\CustomerApi;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\CustomerV1Shapes;

/**
 * `GET /api/v1/config` is the first answer the customer app asks for, before it has a customer or a token, and it is read by every
 * installed copy of the app on every cold start. It reads five business settings without asking whether each has a row: four as lists
 * (`social_login`, `apple_login`, `pnc_language` and, through `Helpers::get_language_name()`, `language`) and one by key
 * (`offline_payment`). `getWebConfig()` answers null for a setting whose row is not there; `foreach (null)` raises E_WARNING and so does
 * `null['status']`, which Laravel's error handler turns into an ErrorException. So the one answer the app cannot start without is a 500
 * on an installation that has not configured that setting yet. No credential is involved: the route is outside every guard.
 *
 * The fifth read carried a second fault of its own, `getWebConfig(name: 'offline_payment')['status'] == 1 ?? 0`: `??` binds looser than
 * `==`, so the expression is `(... == 1) ?? 0` and the coalesce could never fire. The guard it was written to be was never there.
 *
 * The absent row is not a hypothetical state. `getDefaultLanguage()` carries a guard for precisely it, written when the same shape broke
 * every translate() call, and its comment names the cause: "a fresh or partially configured install". These four reads never got it.
 *
 * Each case starts from the world the committed shape is recorded against ({@see ConfigAnswerShapeTest}) and removes one row, so what is
 * measured is the absence of that row and nothing else.
 */
class ConfigAnswersWithoutItsLoginSettingsTest extends ApiAddressTestCase
{
    use BuildsApiConfigWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildApiConfigWorld();
        $this->theThreeWaysToPayTheAnswerReports();
    }

    /** @return array<string, array{0: string}> */
    public static function everySettingTheAnswerWalksAsAList(): array
    {
        return [
            'the social-login list' => ['social_login'],
            'the apple-login list' => ['apple_login'],
            'the list of languages the app offers' => ['pnc_language'],
            'the language list itself, read for each offered code' => ['language'],
            'the offline-payment setting, read for one key' => ['offline_payment'],
        ];
    }

    #[DataProvider('everySettingTheAnswerWalksAsAList')]
    public function test_the_app_is_answered_when_a_setting_it_reads_has_no_row(string $setting): void
    {
        DB::table('business_settings')->where('type', $setting)->delete();
        Cache::flush();

        $this->withHeader('X-Storefront', CustomerV1Shapes::MARKET)
            ->getJson('/api/v1/config')
            ->assertOk();
    }
}
