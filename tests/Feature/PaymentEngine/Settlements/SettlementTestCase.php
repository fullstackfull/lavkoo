<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementProfile;
use App\Services\Fulfillment\Support\CurrencyRateSource;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Data\MoneyTaken;
use App\Services\Payments\Settlements\Data\MoneyTakenAway;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\MoneyOfPayments;
use App\Services\Payments\Settlements\ProfileBook;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Payments\Settlements\StatementsBesidePayments;
use App\Services\Platform\Policy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\FakeCurrencyRates;
use Tests\Support\PaymentSettlements\StatementsInMemory;

/** Every account, tariff and amount here is invented. The general import is a small fake; the payments go in through the door the engine will use. */
abstract class SettlementTestCase extends AdminPagesTestCase
{
    protected const SOURCE = 7;

    protected const TODAY = '2026-12-10 09:00:00';

    protected StatementsInMemory $statements;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(self::TODAY);
        $this->travelTo(CarbonImmutable::parse(self::TODAY));
        foreach (['2026_11_27_100000_create_legal_entities_table', '2026_11_28_100000_create_payment_gateway_accounts_table', '2027_03_12_100000_keep_the_account_of_a_replaced_merchant',
            '2027_03_21_100000_keep_what_a_provider_agreed_to_on_its_account', '2027_08_07_100000_create_the_settlements_of_payment_accounts', '2027_08_07_100100_tell_the_lender_and_its_share_in_a_settlement'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        if (!Schema::hasTable('payment_requests')) {
            Schema::create('payment_requests', static function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->string('transaction_id', 100)->nullable();
            });
        }
        $this->statements = new StatementsInMemory();
        $this->app->instance(ProviderStatements::class, $this->statements);
        $this->app->bind(CurrencyRateSource::class, static fn (): FakeCurrencyRates => new FakeCurrencyRates(['USD' => 1.0, 'SAR' => 3.75, 'AED' => 3.6725, 'KWD' => 0.307]));
        $this->turn(SettlementSwitches::KEPT, true);
    }

    protected function turn(string $switch, bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $switch], ['value' => $on ? '1' : '0']);
        clearWebConfigCacheKeys();
        $this->app->forgetInstance(Policy::class);
    }

    protected function account(string $country = 'AE', string $gateway = 'ziina'): PaymentGatewayAccount
    {
        $account = new PaymentGatewayAccount(['storefront_country' => $country, 'gateway' => $gateway, 'environment' => 'live', 'label' => "{$gateway} {$country}", 'webhook_path_token' => bin2hex(random_bytes(8)), 'status' => true]);
        $account->forceFill(array_filter(['legal_entity_id' => Schema::hasColumn('payment_gateway_accounts', 'legal_entity_id') ? 1 : null]))->save();

        return $account;
    }

    /**
     * A profile two people agreed to.
     *
     * @param array<string, mixed> $says
     * @param list<array<string, mixed>>|null $charges null for a plain three of every payment
     */
    protected function profile(PaymentGatewayAccount $account, array $says = [], ?array $charges = null): PaymentSettlementProfile
    {
        $book = app(ProfileBook::class);
        $profile = $book->write(profile: null, says: $says + [
            'merchant_account_id' => $account->id, 'name' => 'Rules of ' . $account->label, 'starts_on' => '2026-12-01', 'settled_currency' => 'AED', 'time_zone' => 'Asia/Dubai', 'days_to_arrive' => 2,
            'statement_source_id' => self::SOURCE, 'cycle' => 'daily',
        ], charges: $charges ?? [$this->fixed('3')]);
        $book->propose(profile: $profile, by: 1);
        $book->approve(profile: $profile, by: 2);

        return $profile->load('tariffs');
    }

    /** @return array<string, mixed> */
    protected function fixed(string $amount, ChargedFor $for = ChargedFor::Collection, ?bool $isGivenBack = null, ?string $tax = '0'): array
    {
        return ['charged_for' => $for, 'method' => ChargedHow::Fixed, 'fixed' => $amount, 'tax_percent' => $tax, 'is_given_back' => $isGivenBack];
    }

    /** @param array<string, mixed> $route */
    protected function attempt(PaymentGatewayAccount $account, string $id, string $amount, string $currency = 'AED', ?PaymentSettlementProfile $profile = null, array $route = []): Attempt
    {
        return new Attempt(
            id: $id, paymentRequestId: 'pay-' . $id, orderGroupId: null, state: PaymentState::cases()[0], providerReference: 'ref-' . $id,
            route: new FrozenRoute(...$route + [
                'market' => 'AE', 'company' => 1, 'gateway' => $account->gateway, 'accountId' => $account->id, 'assignmentId' => 1, 'externalMerchant' => 'M-1', 'region' => null, 'environment' => 'live',
                'credentialsVersion' => 1, 'settlementProfileId' => $profile?->id, 'settingsVersion' => 1, 'amount' => $amount, 'currency' => $currency, 'units' => null, 'channel' => 'web',
            ]),
        );
    }

    /** @param array<string, mixed> $more */
    protected function taken(Attempt $attempt, string $at = '2026-12-05 10:00:00', array $more = []): PaymentSettlementItem
    {
        return app(MoneyOfPayments::class)->taken(new MoneyTaken(...$more + ['attempt' => $attempt, 'at' => CarbonImmutable::parse($at)]));
    }

    protected function givenBack(Attempt $attempt, string $amount, string $reference, ItemKind $kind = ItemKind::GivenBack): PaymentSettlementItem
    {
        return app(MoneyOfPayments::class)->takenAway(new MoneyTakenAway(attempt: $attempt, kind: $kind, key: $reference, amount: $amount, at: CarbonImmutable::parse('2026-12-05 12:00:00'), reference: $reference));
    }

    protected function look(): int
    {
        return app(StatementsBesidePayments::class)->look(self::SOURCE);
    }

    protected function assertMoney(string $expected, mixed $real, string $message = ''): void
    {
        $this->assertNotNull($real, $message);
        $this->assertSame(bcadd($expected, '0', 6), bcadd((string) $real, '0', 6), $message);
    }
}
