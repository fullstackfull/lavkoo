<?php

namespace Tests\Feature\Analytics;

use App\Models\MetaAppIntegration;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Privacy\ConsentRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The answer an app starts with says whether to ask its customer first, and tells an app that brings no yes to send nothing to Meta. */
class AnAppIsToldWhetherToAskTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        DB::table('meta_app_integrations')->delete();
        foreach (['android', 'ios'] as $platform) {
            MetaAppIntegration::create(['app_type' => 'customer', 'platform' => $platform, 'meta_app_id' => '123', 'client_token' => 'a-token', 'is_active' => true, 'events' => ['purchase' => true]]);
        }
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_without_a_rule_the_answer_is_as_it_was(): void
    {
        DB::table('business_settings')->where('type', ConsentRules::RULE)->delete();
        Cache::flush();
        $config = $this->config();

        $this->assertArrayNotHasKey('privacy_consent', $config);
        $this->assertSame([true, true], $this->whatMetaMayBeTold($config));
    }

    public function test_an_app_learns_the_rule_and_how_it_brings_the_answer(): void
    {
        foreach ([[ConsentRules::ASK_FIRST, true, false], [ConsentRules::TELL, true, true], [ConsentRules::DO_NOT_ASK, false, true]] as [$rule, $asks, $starts]) {
            $this->operatingRule(key: ConsentRules::RULE, value: ['SA' => $rule]);

            $this->assertSame(
                ['ask' => $asks, 'starts_before_the_answer' => $starts, 'header' => 'X-Privacy-Consent', 'accepted' => 'accepted', 'refused' => 'refused', 'days' => 180],
                $this->config()['privacy_consent'],
                $rule,
            );
        }
    }

    public function test_only_an_app_that_brings_a_yes_tells_meta_anything_where_visitors_are_asked_first(): void
    {
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');

        $this->assertSame([false, false], $this->whatMetaMayBeTold($this->config()), 'an app that was built before the question');
        $this->assertSame([false, false], $this->whatMetaMayBeTold($this->config(answer: 'refused')));
        $this->assertSame([true, true], $this->whatMetaMayBeTold($this->config(answer: 'accepted')));
    }

    private function config(?string $answer = null): array
    {
        $this->app->forgetInstance(PrivacyGate::class);
        $this->flushHeaders();

        return $this->getJson('/api/v1/config', $answer === null ? [] : [PrivacyGate::APP_HEADER => $answer])->assertOk()->json();
    }

    /** @return array{0: bool, 1: bool} */
    private function whatMetaMayBeTold(array $config): array
    {
        return [$config['meta_app_tracking']['android']['enabled'], $config['meta_app_tracking']['ios']['enabled']];
    }
}
