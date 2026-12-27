<?php

namespace Tests\Feature\Settings;

use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Notification\SendsWithinABudget;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketingConsentSchema;
use Tests\TestCase;

/** Whether a person who never answered may be written to is each market's own answer, and a message that failed is tried again after the pause of the operator. */
class WhoIsWrittenToAndHowSoonAgainFollowsTheEnvironmentTest extends TestCase
{
    use BuildsMarketingConsentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildMarketingConsentSchema();
    }

    #[DataProvider('markets')]
    public function test_somebody_who_never_answered_is_written_to_only_where_the_market_says_so(string $market, string $another): void
    {
        config(['marketing.consent.enabled' => true, 'marketing.consent.default_policy' => MarketingConsent::POLICY_OPT_IN]);
        $mayWrite = static fn (string $to): bool => app(MarketingConsentGate::class)->allowsEmail(
            email: 'nobody.asked@example.test', market: $to, channel: MarketingConsent::CHANNEL_EMAIL, purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        );

        $this->assertFalse($mayWrite($market));
        config(["marketing.consent.policies.$market" => MarketingConsent::POLICY_OPT_OUT]);
        $this->assertTrue($mayWrite($market));
        $this->assertFalse($mayWrite($another), 'the answer of one market is no answer of another');
    }

    public static function markets(): array
    {
        return ['SA' => ['SA', 'AE'], 'AE' => ['AE', 'SA'], 'KW' => ['KW', 'SA'], 'QA' => ['QA', 'SA'], 'BH' => ['BH', 'SA'], 'OM' => ['OM', 'SA']];
    }

    public function test_a_message_that_failed_is_tried_again_after_the_pause_of_the_operator(): void
    {
        config(['gcc.notifications.attempts' => 2]);
        $pauseOf = static function (int $milliseconds): float {
            config(['gcc.notifications.retry_delay_ms' => $milliseconds]);
            $tried = [];
            app(SendsWithinABudget::class)->send(
                channel: 'push',
                templateKey: 'order_status',
                recipientType: 'customer',
                sentTo: 'device-1',
                send: static function () use (&$tried): bool {
                    $tried[] = hrtime(true);

                    return false;
                },
                succeeded: static fn (mixed $sent): bool => $sent === true,
            );

            return ($tried[1] - $tried[0]) / 1e6;
        };

        $this->assertLessThan(300, min($pauseOf(0), $pauseOf(0)));
        $this->assertGreaterThanOrEqual(400, $pauseOf(400));
    }
}
