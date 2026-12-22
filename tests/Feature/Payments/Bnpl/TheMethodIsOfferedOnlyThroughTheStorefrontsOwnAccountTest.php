<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\GatewayAccountRegistry;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * "Only where the STOREFRONT'S ACCOUNT has it enabled" (D2-09, first criterion, its first half).
 *
 * The amounts and the currency are {@see ARecordedAmountRangeDecidesWhatIsOfferedTest}'s. This is about whose account the money of a sale would go
 * into: a market is offered the method through a merchant account of its own, active, in the environment the shop runs in, and a provider's written
 * word about the market does not stand in for one. The accounts are rows of the real table and the figures are nobody's.
 */
class TheMethodIsOfferedOnlyThroughTheStorefrontsOwnAccountTest extends TestCase
{
    use DrivesABnplPayment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTheAccountsWithTheProvider();
        $this->buyNowPayLaterIsPrepared();
        foreach (['KW' => 'KWD', 'SA' => 'SAR'] as $country => $currency) {
            $this->theProviderConfirmed(country: $country, currency: $currency, minimum: '10', maximum: '500');
        }
        $this->aProvider();
    }

    protected function tearDown(): void
    {
        $this->dropTheAccountsWithTheProvider();

        parent::tearDown();
    }

    private function refusalIn(string $country): ?string
    {
        // Built again for each question, as a request builds it: the switches a case turns are read when it is.
        app(GatewayAccountRegistry::class)->flush();

        return app(BnplEligibility::class)->refusalFor('tabby', $country, $country === 'KW' ? 'KWD' : 'SAR', '100');
    }

    public function test_a_storefront_with_an_active_account_of_its_own_is_offered_it_and_its_neighbour_is_not(): void
    {
        $this->anAccountWithTheProvider('KW');

        $this->assertNull($this->refusalIn('KW'));
        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->refusalIn('SA'), 'the provider confirmed both markets, and one of them has an account');
    }

    /** @return array<string, array{string}> */
    public static function accountsThatDoNotCount(): array
    {
        return [
            'none at all' => ['none'],
            'one that is switched off' => ['off'],
            'one for the other environment' => ['live'],
            'one with another provider' => ['tamara'],
            'accounts of companies are off on this platform' => ['accounts-off'],
            'the gateway is not on the list of those that have accounts' => ['not-listed'],
        ];
    }

    #[DataProvider('accountsThatDoNotCount')]
    public function test_anything_less_than_its_own_active_account_is_no_account(string $case): void
    {
        match ($case) {
            'none' => $this->anAccountWithTheProvider('SA'),
            'off' => $this->anAccountWithTheProvider('KW', active: false),
            'live' => $this->anAccountWithTheProvider('KW', environment: 'live'),
            'tamara' => $this->anAccountWithTheProvider('KW', gateway: 'tamara'),
            'accounts-off', 'not-listed' => $this->anAccountWithTheProvider('KW'),
        };
        if ($case === 'accounts-off') {
            config(['gcc.storefronts.payment_accounts.enabled' => false]);
        }
        if ($case === 'not-listed') {
            config(['gcc.storefronts.payment_accounts.gateways' => ['paymob_accept']]);
        }

        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->refusalIn('KW'));
    }

    public function test_the_account_of_the_environment_the_shop_runs_in_is_the_one_that_counts(): void
    {
        $this->anAccountWithTheProvider('KW', environment: 'live');
        config(['gcc.payments.bnpl.environment' => 'live']);

        $this->assertNull($this->refusalIn('KW'));
    }

    /** `addon_settings` holds the platform's own credentials for the other gateways, and there is nobody a provider would pay behind them here. */
    public function test_the_platforms_own_gateway_settings_never_stand_in_for_an_account(): void
    {
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->refusalIn('KW'));

        $this->assertSame([], array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'addon_settings')));
    }

    public function test_without_an_adapter_an_account_is_not_enough(): void
    {
        $this->anAccountWithTheProvider('KW');
        app()->forgetInstance('bnpl.provider.tabby');

        $this->assertSame(BnplEligibility::NO_ADAPTER, $this->refusalIn('KW'));
    }

    public function test_an_account_that_belongs_to_another_company_is_not_the_storefronts_own_where_the_owner_says_so(): void
    {
        $account = $this->anAccountWithTheProvider('KW');
        foreach (['SA' => 1, 'KW' => 2] as $country => $id) {
            DB::table('legal_entities')->insert([
                'id' => $id, 'country' => $country, 'legal_name' => "The {$country} company", 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('payment_gateway_accounts')->where('id', $account->id)->update(['legal_entity_id' => 1]);

        config(['gcc.storefronts.legal_entities.enabled' => true]);
        $this->assertNull($this->refusalIn('KW'), 'whose account a market sells through is the owner\'s rule, which ships off');

        config(['gcc.storefronts.payment_accounts.account_belongs_to_the_selling_company' => true]);
        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->refusalIn('KW'));
    }

    public function test_the_readiness_report_names_the_market_that_has_no_account_yet(): void
    {
        $this->anAccountWithTheProvider('KW');
        $this->theProviderConfirmed(country: 'SA', currency: 'KWD', minimum: '10', maximum: '500');

        $rows = array_column(
            array_filter(app(BnplEligibility::class)->readiness(currency: 'KWD', amount: '100'), static fn (array $row): bool => $row['gateway'] === 'tabby'),
            'refusal',
            'country',
        );

        $this->assertNull($rows['KW']);
        $this->assertSame(BnplEligibility::NO_ACCOUNT, $rows['SA']);
    }
}
