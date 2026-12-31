<?php

namespace Tests\Feature\Settings;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Services\Coupon\CouponSwitches;
use App\Services\Platform\Policy;
use Illuminate\Support\Facades\Cache;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** Counters of attempts, codes and half finished work live in the same cache as the settings: saving a rule must not take them away. */
class SavingARuleForgetsOnlyTheSettingsTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_new_value_is_read_at_once_and_what_others_keep_stays(): void
    {
        $before = app(Policy::class)->get(CouponSwitches::LIMITS);
        Cache::put('attempts_of_somebody', 4, 600);

        app(Policy::class)->save([CouponSwitches::LIMITS => !$before]);

        $this->assertSame(4, Cache::get('attempts_of_somebody'));
        $this->app->forgetScopedInstances();
        $this->app->forgetInstance(Policy::class);
        $this->assertSame(!$before, app(Policy::class)->get(CouponSwitches::LIMITS));
        $this->assertSame($before ? '0' : '1', (string) getWebConfig(name: CouponSwitches::LIMITS));
    }

    public function test_the_page_of_the_sellers_papers_keeps_them_as_well(): void
    {
        Cache::put('attempts_of_somebody', 4, 600);

        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        $this->withoutMiddleware(VerifyCsrfToken::class)->post('/admin/marketplace/seller-verification/settings', ['require_kyc_for_payout' => 1, 'kyc_required_documents' => 'passport'])->assertRedirect();

        $this->assertSame(4, Cache::get('attempts_of_somebody'));
        $this->assertSame('passport', getWebConfig(name: 'kyc_required_documents'));
    }
}
