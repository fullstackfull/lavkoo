<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementProfile;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\ProfileBook;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Platform\Policy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;

/** The real engine with a provider that does not exist: what it has proof of is written down once, by the rules that were frozen when the payment was started. */
class ThePaymentsOfTheEngineAreWrittenDownTest extends PaymentEngineTestCase
{
    private const TABLES = ['payment_settlement_differences', 'payment_settlement_shares', 'payment_settlement_ties', 'payment_settlement_items', 'payment_settlement_tariffs', 'payment_settlement_profiles'];

    protected function setUp(): void
    {
        parent::setUp();
        array_map(Schema::dropIfExists(...), self::TABLES);
        (require database_path('migrations/2027_08_07_100000_create_the_settlements_of_payment_accounts.php'))->up();
        (require database_path('migrations/2027_08_07_100100_tell_the_lender_and_its_share_in_a_settlement.php'))->up();
        $this->keep(true);
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);
        parent::tearDown();
    }

    public function test_the_rules_are_frozen_with_the_attempt_and_the_payment_is_written_down_once(): void
    {
        $first = $this->rulesOf($account = $this->aShopThatCollects(), fee: '3');
        $attempt = $this->anAttempt();
        $this->assertSame($first->id, $attempt->route->settlementProfileId);

        // Other rules come into force before the provider answers. The payment keeps those it was started under.
        $this->rulesOf($account, fee: '9', from: now()->toDateString());
        $this->artisan('payments:settlements')->assertSuccessful();
        $this->assertSame(0, PaymentSettlementItem::query()->count(), 'A payment without proof is no money.');

        $this->isCollected($attempt);
        $this->artisan('payments:settlements')->assertSuccessful();
        $this->artisan('payments:settlements')->assertSuccessful();

        $item = PaymentSettlementItem::query()->sole();
        $this->assertSame([ItemKind::Collected, $first->id, 'P-1'], [$item->kind, $item->profile_id, $item->provider_reference]);
        $this->assertSame('97.000000', bcadd((string) $item->expected_net, '0', 6));
    }

    public function test_only_what_the_provider_gave_back_is_written_down_and_once(): void
    {
        $this->rulesOf($this->aShopThatCollects(), fee: '3');
        $attempt = $this->anAttempt();
        $this->isCollected($attempt);
        foreach ([RefundState::GIVEN_BACK, RefundState::ASKED, RefundState::REFUSED, RefundState::UNKNOWN, RefundState::BY_HAND] as $state) {
            PaymentAttemptRefund::query()->forceCreate([
                'id' => (string) Str::uuid(), 'attempt_id' => $attempt->id, 'asked_as' => $state->value, 'amount' => '40.00', 'currency' => 'AED', 'state' => $state, 'provider_reference' => 'R-' . $state->value, 'heard_at' => now(),
            ]);
        }
        $this->artisan('payments:settlements')->assertSuccessful();
        $this->artisan('payments:settlements')->assertSuccessful();

        $this->assertSame(2, PaymentSettlementItem::query()->count());
        $refund = PaymentSettlementItem::query()->where('kind', ItemKind::GivenBack->value)->sole();
        $this->assertSame(['R-given_back', '-40.000000'], [$refund->provider_reference, bcadd((string) $refund->paid_amount, '0', 6)]);
        $this->assertSame(PaymentSettlementItem::query()->where('kind', ItemKind::Collected->value)->sole()->id, $refund->parent_id);
    }

    public function test_while_it_is_off_a_payment_is_started_and_settled_as_before_and_nothing_is_written(): void
    {
        $this->rulesOf($this->aShopThatCollects(), fee: '3');
        $this->keep(false);
        $attempt = $this->anAttempt();
        $this->assertNull($attempt->route->settlementProfileId);
        $this->isCollected($attempt);

        $this->artisan('payments:settlements')->assertSuccessful();
        $this->assertSame(PaymentState::COLLECTED, app(PaymentAttempts::class)->ofPayment($attempt->paymentRequestId)->state);
        $this->assertSame(0, PaymentSettlementItem::query()->count());
    }

    private function keep(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => SettlementSwitches::KEPT], ['value' => $on ? '1' : '0']);
        clearWebConfigCacheKeys();
        $this->app->forgetInstance(Policy::class);
    }

    private function isCollected(Attempt $attempt): void
    {
        $heard = app(PaymentAttempts::class)->hear($attempt, new ProviderAnswer(state: PaymentState::COLLECTED, reference: 'P-1', units: $attempt->route->units, currency: 'AED'));
        $this->assertSame(PaymentState::COLLECTED, $heard->state);
    }

    private function rulesOf(PaymentGatewayAccount $account, string $fee, ?string $from = null): PaymentSettlementProfile
    {
        $book = app(ProfileBook::class);
        $profile = $book->write(profile: null, says: [
            'merchant_account_id' => $account->id, 'name' => 'Rules', 'starts_on' => $from ?? now()->subDay()->toDateString(), 'settled_currency' => 'AED', 'time_zone' => 'Asia/Dubai', 'days_to_arrive' => 2, 'cycle' => 'daily',
        ], charges: [['charged_for' => ChargedFor::Collection, 'method' => ChargedHow::Fixed, 'fixed' => $fee, 'tax_percent' => '0', 'is_given_back' => null], ['charged_for' => ChargedFor::Refund, 'method' => ChargedHow::Fixed, 'fixed' => '0', 'tax_percent' => '0', 'is_given_back' => false]]);
        $book->propose(profile: $profile, by: 1);
        $book->approve(profile: $profile, by: 2);

        return $profile;
    }
}
