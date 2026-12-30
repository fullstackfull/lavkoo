<?php

namespace Tests\Feature\AI;

use App\Services\Platform\Policy;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Exceptions\UsageLimitException;
use Modules\AI\app\Models\AISetting;
use Modules\AI\app\Services\AIContentGeneratorService;
use Modules\AI\app\Services\AIUsageManagerService;
use Tests\Support\AsksAnAssistantThatIsNotThere;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;
use Throwable;

/** What an account may have written is counted for that account alone and for one month, before the provider is asked, and the shop as a whole may have a limit too. */
class WhatAnAccountMayHaveWrittenIsItsOwnTest extends TestCase
{
    use AsksAnAssistantThatIsNotThere, SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatingRule(key: 'company_name', value: 'A shop');
        $this->anAssistant(limits: ['generate_limit' => 2, 'customer_generate_limit' => 2]);
    }

    public function test_a_customer_and_a_seller_of_the_same_number_do_not_share_an_allowance(): void
    {
        $this->theAssistantAnswers('one', 'two', 'three');
        $this->signedIn(as: 'seller', id: 7);
        $this->writes();
        $this->writes();

        $this->signedIn(as: 'customer', id: 7);

        $this->assertSame(2, app(AIUsageManagerService::class)->getGenerateRemainingCount());
        $this->assertSame('three', $this->writes());
        $this->assertSame([2, 1], [$this->counted('seller', 7), $this->counted('customer', 7)]);
    }

    public function test_the_allowance_begins_again_with_a_new_month(): void
    {
        $this->travelTo('2027-01-31 12:00:00');
        $this->theAssistantAnswers('one', 'two', 'three');
        $this->signedIn(as: 'seller', id: 7);
        $this->writes();
        $this->writes();
        $this->assertRefused();

        $this->travelTo('2027-02-01 12:00:00');

        $this->assertSame('three', $this->writes());
        $this->assertSame(1, app(AIUsageManagerService::class)->getGenerateRemainingCount());
    }

    public function test_the_counts_of_before_stay_and_limit_nobody(): void
    {
        DB::table('ai_setting_logs')->insert(['seller_id' => 7, 'total_generated_count' => 50, 'total_image_generated_count' => 0]);
        $this->theAssistantAnswers('one');
        $this->signedIn(as: 'seller', id: 7);

        $this->assertSame('one', $this->writes());
        $this->assertSame(50, (int) DB::table('ai_setting_logs')->whereNull('month')->value('total_generated_count'));
    }

    /** While one answer is on its way, a second request sees it counted. */
    public function test_a_text_is_counted_before_the_provider_answers(): void
    {
        $this->signedIn(as: 'seller', id: 7);
        $usage = app(AIUsageManagerService::class);
        $setting = AISetting::first();

        $usage->reserve(provider: $setting, withPicture: false, section: 'product_name');
        $usage->reserve(provider: $setting, withPicture: false, section: 'product_name');

        $this->expectException(UsageLimitException::class);
        $usage->reserve(provider: $setting, withPicture: false, section: 'product_name');
    }

    public function test_a_text_that_was_not_written_is_given_back(): void
    {
        $this->theAssistantAnswers(500, 'one');
        $this->signedIn(as: 'seller', id: 7);

        try {
            $this->writes();
            $this->fail('the failure is passed on');
        } catch (Throwable) {
            $this->assertSame([0, 0], [$this->counted('seller', 7), $this->counted('shop', 0)]);
        }

        $this->assertSame('one', $this->writes());
        $this->assertSame([1, 1], [$this->counted('seller', 7), $this->counted('shop', 0)]);
    }

    public function test_who_asks_is_told_by_the_sign_in_and_not_by_the_request(): void
    {
        $this->signedIn(as: 'customer', id: 7);
        request()->merge(['seller' => '']);
        AISetting::first()->update(['generate_limit' => 100]);

        $this->assertSame(2, app(AIUsageManagerService::class)->getGenerateRemainingCount());
    }

    public function test_the_shop_as_a_whole_has_a_limit_when_the_owner_sets_one_and_its_own_people_count_too(): void
    {
        $this->operatingRule(key: AIUsageManagerService::ANSWERS_OF_THE_SHOP, value: 2);
        $this->app->forgetInstance(Policy::class);
        $this->theAssistantAnswers('one', 'two', 'three');
        $this->signedIn(as: 'admin', id: 1);
        $this->writes();
        $this->signedIn(as: 'seller', id: 7);
        $this->assertSame(1, app(AIUsageManagerService::class)->getGenerateRemainingCount());
        $this->writes();

        $this->assertRefused();
        $this->signedIn(as: 'admin', id: 1);
        $this->assertRefused();
        $this->assertCount(2, $this->asked);
    }

    public function test_an_employee_has_no_limit_of_their_own_while_the_owner_sets_none(): void
    {
        $this->theAssistantAnswers('one', 'two', 'three');
        $this->signedIn(as: 'admin', id: 1);

        $this->assertSame(['one', 'two', 'three'], [$this->writes(), $this->writes(), $this->writes()]);
        $this->assertSame(3, $this->counted('shop', 0));
    }

    private function writes(): string
    {
        return app(AIContentGeneratorService::class)->generateContent(contentType: 'product_name', context: 'Night care');
    }

    private function assertRefused(): void
    {
        try {
            $this->writes();
            $this->fail('nothing more is written');
        } catch (UsageLimitException $refusal) {
            $this->assertSame(403, $refusal->getStatusCode());
        }
    }
}
