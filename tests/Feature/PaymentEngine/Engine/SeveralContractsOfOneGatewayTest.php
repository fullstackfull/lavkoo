<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AccountStanding;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAbility;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Abilities\GatewayAbilities;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Accounts\StandingOfAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\KnowsAbilities;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;

/** Two gateways that let a customer pay later, each with a contract in two countries, one with a server for each region and one with the same for all. All of it is invented. */
final class SeveralContractsOfOneGatewayTest extends PaymentEngineTestCase
{
    private const REGIONAL = 'later_by_region';

    private const COMMON = 'later_for_all';

    private LegalEntity $saudi;

    private LegalEntity $emirati;

    protected function setUp(): void
    {
        parent::setUp();
        $proves = ['protocols' => ['v2'], 'provesItsCountries' => true];
        $this->connectors(
            $this->fake = new FakeConnector(['key' => self::REGIONAL, 'regions' => ['sa' => 'https://sa.example.invalid', 'others' => 'https://ae.example.invalid'], ...$proves]),
            new FakeConnector(['key' => self::COMMON, ...$proves]),
            new FakeConnector(),
        );
        $this->knows(
            $this->ability(self::REGIONAL, 'SA', 'sa', 'SAR'),
            $this->ability(self::REGIONAL, 'AE', 'others', 'AED'),
            $this->ability(self::COMMON, 'SA', null, 'SAR'),
            $this->ability(self::COMMON, 'AE', null, 'AED'),
        );
        [$this->saudi, $this->emirati] = [$this->aCompanyIn('SA'), $this->aCompanyIn('AE')];
    }

    public function test_four_contracts_work_side_by_side_and_none_stands_in_for_another(): void
    {
        $accounts = [];
        foreach ([self::REGIONAL, self::COMMON] as $gateway) {
            $accounts[$gateway] = ['SA' => $this->aContract($gateway, 'SA'), 'AE' => $this->aContract($gateway, 'AE')];
        }

        foreach ($accounts as $gateway => $ofAShop) {
            foreach (['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD'] as $market => $itsMoney) {
                foreach (['SAR', 'AED', 'KWD'] as $currency) {
                    foreach ([PaymentChannel::WEB, PaymentChannel::IOS, PaymentChannel::ANDROID, PaymentChannel::TILL] as $channel) {
                        $decision = $this->decide($this->aContext($market, $this->sellerIn($market), $currency, channel: $channel, gateway: $gateway));
                        $expected = $currency === $itsMoney && $channel !== PaymentChannel::TILL && isset($ofAShop[$market]) ? [$ofAShop[$market]->id] : [];
                        self::assertSame($expected, array_column($decision->offers, 'accountId'), "$gateway $market $currency $channel->value");
                        self::assertSame($expected === [], $decision->excluded !== [], 'What is not offered has a reason.');
                    }
                }
            }
        }

        $accounts[self::REGIONAL]['SA']->forceFill(['status' => false])->save();
        self::assertSame([self::COMMON], $this->offered($this->decide($this->aContext('SA', $this->saudi, 'SAR'))));
        self::assertEqualsCanonicalizing([self::REGIONAL, self::COMMON], $this->offered($this->decide($this->aContext('AE', $this->emirati, 'AED'))), 'One that stopped stops no other.');
    }

    public function test_a_contract_of_another_country_serves_a_shop_only_when_every_paper_says_so(): void
    {
        $account = $this->aContract(self::REGIONAL, 'AE');
        $this->anAssignment($account, 'SA', $this->saudi, 'SAR');
        $this->isOffered('SA', self::REGIONAL);
        $why = fn (): array => $this->reasons($this->decide($this->aContext('SA', $this->saudi, 'SAR', gateway: self::REGIONAL)));

        self::assertSame([$account->id => 'another_company'], $why());
        $mandates = app(CollectionMandates::class);
        $mandates->approve($mandates->write(accountId: $account->id, sellingCompanyId: $this->saudi->id, market: 'SA', from: now()->subDay(), until: null, document: 'Paper 1', providerConfirmation: 'Letter 1', by: 1), by: 2);
        self::assertSame([$account->id => 'market_not_in_contract'], $why());
        app(MerchantAccounts::class)->change(account: $account, facts: ['contract_terms' => ['markets' => ['AE', 'SA']]]);
        self::assertSame([$account->id => 'currency_not_in_contract'], $why());
        app(MerchantAccounts::class)->change(account: $account, facts: ['agreed_currencies' => ['AED' => $this->confirmed(), 'SAR' => $this->confirmed()]]);
        self::assertSame([$account->id => 'order_country'], $why());
        $this->abilities()->write($this->ability(self::REGIONAL, 'AE', 'others', 'AED', countries: ['AE', 'SA']), by: 1, approvedBy: 2);
        self::assertSame([$account->id => 'currency'], $why());
        $this->abilities()->write($this->ability(self::REGIONAL, 'AE', 'others', 'AED', 'SAR', countries: ['AE', 'SA']), by: 1, approvedBy: 2);

        $offer = $this->decide($this->aContext('SA', $this->saudi, 'SAR'))->offers[0];
        self::assertSame([$account->id, 'AE/others/v2'], [$offer->accountId, $offer->ability]);
    }

    /** A gateway that proves nothing of its countries needs the same papers as soon as a contract crosses a border. */
    public function test_a_foreign_contract_of_any_gateway_waits_for_what_the_provider_proved(): void
    {
        $account = $this->aMerchant(company: $this->emirati, facts: ['contract_country' => 'AE', 'contract_terms' => ['markets' => ['SA']]]);
        $this->anAssignment($account, 'SA', $this->emirati, 'SAR');
        $this->isOffered('SA');
        $context = $this->aContext('SA', $this->emirati, 'SAR', gateway: FakeConnector::KEY);

        self::assertSame([$account->id => 'not_proved'], $this->reasons($this->decide($context)));
        $this->abilities()->write($this->ability(FakeConnector::KEY, 'AE', null, 'SAR', countries: ['SA'], protocol: 'the only one'), by: 1, approvedBy: 2);
        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($context)));
    }

    public function test_two_contracts_of_one_shop_are_told_apart_by_channel_currency_and_country_of_the_order(): void
    {
        $this->abilities()->write($this->ability(self::COMMON, 'AE', null, 'AED', 'SAR', countries: ['AE', 'OM']), by: 1, approvedBy: 2);
        $site = $this->aContract(self::COMMON, 'AE', assigned: ['channels' => ['web']]);
        $app = $this->aContract(self::COMMON, 'AE', assigned: ['channels' => ['ios', 'android']], offered: false);
        $abroad = $this->aContract(self::COMMON, 'AE', assigned: ['channels' => ['web'], 'order_countries' => ['OM']], offered: false);
        $otherMoney = $this->aContract(self::COMMON, 'AE', money: 'SAR', offered: false);
        $takes = fn (string $currency, PaymentChannel $channel, ?string $to = null): array => array_column(
            $this->decide($this->aContext('AE', $this->emirati, $currency, channel: $channel, deliverTo: $to))->offers,
            'accountId',
        );

        self::assertSame([$site->id], $takes('AED', PaymentChannel::WEB));
        self::assertSame([$app->id], $takes('AED', PaymentChannel::IOS));
        self::assertSame([$abroad->id], $takes('AED', PaymentChannel::WEB, 'Oman'));
        self::assertSame([$otherMoney->id], $takes('SAR', PaymentChannel::WEB));
        self::assertSame([], $takes('AED', PaymentChannel::WEB, 'KW'), 'Nobody proved that an order may go there.');
        self::assertSame('narrower_country', $this->decide($this->aContext('AE', $this->emirati, 'AED', deliverTo: 'OM'))->offers[0]->because);
    }

    public function test_two_that_would_take_one_payment_are_refused_on_saving_and_set_aside_when_it_happens_later(): void
    {
        $first = $this->aContract(self::COMMON, 'AE', facts: ['contract_ends_at' => now()->addMonth()]);
        $second = $this->aContract(self::COMMON, 'AE', facts: ['contract_starts_at' => now()->addMonth()], offered: false);
        $versions = app(SettingsVersions::class);
        $versions->publish(draft: $versions->draft(by: 1), by: 1);
        self::assertSame([$first->id], array_column($this->decide($this->aContext('AE', $this->emirati, 'AED'))->offers, 'accountId'));
        self::assertSame(AccountStanding::CONTRACT_NOT_IN_FORCE, $this->standing($second));

        app(MerchantAccounts::class)->change(account: $second, facts: ['contract_starts_at' => now()->subDay()]);

        $decision = $this->decide($this->aContext('AE', $this->emirati, 'AED', gateway: self::COMMON));
        self::assertSame([], $decision->offers);
        self::assertSame([$first->id => 'two_accounts_alike', $second->id => 'two_accounts_alike'], $this->reasons($decision));
        self::assertSame([AccountStanding::TWO_ACCOUNTS_CLASH, AccountStanding::TWO_ACCOUNTS_CLASH], [$this->standing($first), $this->standing($second)]);
        $this->expectException(PaymentSettingsRefusedException::class);
        $versions->publish(draft: $versions->draft(by: 1), by: 1);
    }

    public function test_a_proved_country_is_added_from_the_panel_and_only_what_the_connector_can_speak_is_opened(): void
    {
        $company = $this->aCompanyIn('KW');
        $account = $this->aContract(self::REGIONAL, 'KW', company: $company);
        $why = fn (): array => $this->reasons($this->decide($this->aContext('KW', $company, 'KWD', gateway: self::REGIONAL)));
        self::assertSame([$account->id => 'not_proved'], $why());

        $this->abilities()->write($this->ability(self::REGIONAL, 'KW', 'others', 'KWD', proved: null), by: 1);
        self::assertSame([$account->id => 'not_proved'], $why(), 'It was only announced.');
        $this->abilities()->write($this->ability(self::REGIONAL, 'KW', 'others', 'KWD', protocol: 'v3'), by: 1, approvedBy: 2);
        self::assertSame([$account->id => 'connector_too_old'], $why());
        self::assertSame(AccountStanding::CONNECTOR_NEEDS_AN_UPDATE, $this->standing($account));
        $written = $this->abilities()->write($this->ability(self::REGIONAL, 'KW', 'others', 'KWD'), by: 1, approvedBy: 2);
        self::assertSame([3, [self::REGIONAL]], [$written->version, $this->offered($this->decide($this->aContext('KW', $company, 'KWD')))]);

        $this->abilities()->write($this->ability(self::REGIONAL, 'KW', 'others', 'KWD', isWithdrawn: true), by: 1);
        self::assertSame([$account->id => 'not_proved'], $why());
        self::assertSame([4, 3, 2, 1], array_column($this->abilities()->versions(self::REGIONAL, 'KW', 'others'), 'version'));
    }

    #[DataProvider('peopleWhoAreNotTwo')]
    public function test_a_proof_counts_when_two_people_read_it(?int $by, ?int $approvedBy): void
    {
        $proof = $this->ability(self::REGIONAL, 'KW', 'others', 'KWD');

        try {
            $this->abilities()->write($proof, by: $by, approvedBy: $approvedBy);
            self::fail('One person opened a country.');
        } catch (DomainException $refused) {
            self::assertSame('another_person_approves_what_you_wrote', $refused->getMessage());
        }
        self::assertSame([], $this->abilities()->versions(self::REGIONAL, 'KW', 'others'));
        self::assertSame('KWD', array_key_first($this->abilities()->checked($proof)->currencies), 'A page can look at it before it asks the other person.');

        $this->abilities()->write($proof, by: 1, approvedBy: 2);
        $row = PaymentGatewayAbility::query()->sole();
        self::assertSame([1, 2, true], [$row->written_by, $row->approved_by, $row->toAbility()->isProved()]);
    }

    /** @return array<string, array{?int, ?int}> */
    public static function peopleWhoAreNotTwo(): array
    {
        return ['nobody else' => [1, null], 'the same person twice' => [1, 1], 'a writer nobody knows' => [null, 2]];
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function whatIsNoAbility(): array
    {
        return [
            'an address for a region' => [['region' => 'https://api.example.invalid'], 'a_region_is_a_short_name_and_not_an_address'],
            'no source' => [['source' => ' '], 'say_where_the_provider_says_so'],
            'a day to come' => [['provedOn' => '2999-01-01'], 'the_day_it_was_proved_is_not_right'],
            'no country of an order' => [['orderCountries' => []], 'name_the_countries_by_their_two_letters'],
            'a currency with its limits turned round' => [['currencies' => ['AED' => ['least' => '10', 'greatest' => '5']]], 'name_the_currencies_and_their_limits_rightly'],
            'a gateway nobody knows' => [['gateway' => 'nobody'], 'no_payment_can_be_started_with_this_gateway'],
        ];
    }

    /** @param array<string, mixed> $instead */
    #[DataProvider('whatIsNoAbility')]
    public function test_what_nobody_can_check_is_not_written_down(array $instead, string $words): void
    {
        $facts = [...get_object_vars($this->ability(self::REGIONAL, 'AE', 'others', 'AED')), ...$instead];

        $this->expectExceptionObject(new DomainException($words));
        $this->abilities()->write(new GatewayAbility(...$facts), by: 1, approvedBy: 2);
    }

    public function test_an_attempt_keeps_what_the_contract_said_and_is_followed_and_given_back_by_it(): void
    {
        $account = $this->aContract(self::REGIONAL, 'AE', facts: ['contract_reference' => 'C-1', 'branch_code' => 'DXB'], assigned: ['branch_code' => 'DXB-2']);
        $attempt = $this->begun();
        $route = $attempt->route;
        self::assertSame(
            ['AE', 'AE', 'others', 'test', 'C-1', 'DXB-2', 'AE', 'AE/others/v0'],
            [$route->contractCountry, $route->merchantCountry, $route->region, $route->environment, $route->contractReference, $route->branchCode, $route->orderCountry, $route->ability],
        );

        $next = $this->aContract(self::REGIONAL, 'AE', offered: false, assigned: ['priority' => 1]);
        $this->abilities()->write($this->ability(self::REGIONAL, 'AE', 'others', 'AED', isWithdrawn: true), by: 1);
        app(MerchantAccounts::class)->change(account: $account, facts: ['contract_reference' => 'C-2', 'contract_ends_at' => now()->subHour(), 'contract_terms' => ['markets' => ['KW']]]);
        app(MerchantAccounts::class)->switch(account: $account, on: false);
        $this->fake->provider->collect($attempt->id);
        app(AsksTheProvider::class)->hearANotice(account: $account, notice: new Notice(event: 'payment', eventId: 'e-1', providerReference: $attempt->providerReference));

        $row = $this->rowOf($attempt);
        self::assertSame([PaymentState::COLLECTED, $account->id, 'C-1', 'DXB-2'], [$row->state, $row->account_id, $row->contract_reference, $row->branch_code]);
        self::assertNotSame($next->external_merchant, $account->external_merchant);
        $refund = app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $row, amount: '40', askedAs: 'one line came back'));
        self::assertSame([RefundState::GIVEN_BACK, $account->external_merchant], [$refund->state, $this->fake->provider->refunds[$refund->id]['merchant']]);
    }

    public function test_one_number_at_two_contracts_is_two_payments(): void
    {
        $this->fake->provider->numbersPerMerchant = true;
        $saudi = $this->aContract(self::REGIONAL, 'SA');
        $emirati = $this->aContract(self::REGIONAL, 'AE');
        $one = $this->begun(market: 'SA', currency: 'SAR');
        $other = $this->begun();
        self::assertSame($one->providerReference, $other->providerReference);

        $this->fake->provider->collect($one->id);
        foreach ([$emirati, $saudi] as $account) {
            app(AsksTheProvider::class)->hearANotice(account: $account, notice: new Notice(event: 'payment', eventId: 'same', providerReference: $one->providerReference));
        }

        self::assertSame([PaymentState::COLLECTED, PaymentState::WAITING], [$this->rowOf($one)->state, $this->rowOf($other)->state]);
    }

    public function test_one_merchant_number_in_two_regions_is_two_merchants(): void
    {
        $saudi = $this->aContract(self::REGIONAL, 'SA', facts: ['region' => 'sa'], merchant: 'SAME');
        $emirati = $this->aContract(self::REGIONAL, 'AE', merchant: 'SAME');
        $accounts = app(MerchantAccounts::class);

        self::assertSame(['sa:SAME', 'others:SAME'], [$accounts->referenceScope($saudi), $accounts->referenceScope($emirati)]);
        $this->expectExceptionObject(new DomainException('this_merchant_has_an_account_already_so_assign_that_one'));
        $this->aContract(self::REGIONAL, 'AE', merchant: 'SAME');
    }

    public function test_the_contract_narrows_money_amount_page_products_and_goods(): void
    {
        $this->aTableOfProducts([11 => 5, 12 => 6]);
        $this->knows(new GatewayAbility(...[...get_object_vars($this->ability(self::COMMON, 'AE', null, 'AED')), 'currencies' => ['AED' => ['least' => '20']], 'products' => ['four', 'six']]));
        $account = $this->aContract(self::COMMON, 'AE', assigned: ['closed_categories' => [6], 'products' => ['four']], facts: [
            'agreed_currencies' => ['AED' => $this->confirmed(['maximum' => '500'])],
            'contract_terms' => ['domains' => ['https://www.Shop.example/'], 'display_currencies' => ['AED'], 'products' => ['four', 'twelve']],
        ]);
        $ask = fn (mixed ...$more): array => $this->reasons($this->decide(new PaymentContext(...[
            ...get_object_vars($this->aContext('AE', $this->emirati, 'AED', gateway: self::COMMON)), 'goods' => [11], 'site' => 'shop.example', ...$more,
        ])));

        self::assertSame([], $ask());
        self::assertSame([$account->id => 'amount_below'], $ask(amount: '19.99'));
        self::assertSame([$account->id => 'amount_above'], $ask(amount: '500.01'));
        self::assertSame([$account->id => 'site'], $ask(site: 'another.example'));
        self::assertSame([$account->id => 'currency_not_in_contract'], $ask(displayCurrency: 'USD'));
        self::assertSame([$account->id => 'goods'], $ask(goods: [11, 12]));
        self::assertSame([$account->id => 'goods'], $ask(goods: null), 'Nobody said what is paid for.');
        self::assertSame([$account->id => 'goods'], $ask(goods: [999]), 'Nobody knows where it stood.');
        self::assertSame([], $ask(goods: []), 'Money for a wallet is no price of goods.');
        $decision = $this->decide(new PaymentContext(market: 'AE', company: $this->emirati->id, currency: 'AED', amount: '100', channel: PaymentChannel::IOS, goods: [11]));
        self::assertSame([['four'], 'AE/-/v0'], [$decision->offers[0]->products, $decision->offers[0]->ability]);
        PaymentAccountAssignment::query()->update(['products' => json_encode(['six'])]);
        self::assertSame([$account->id => 'product'], $ask());
    }

    public function test_every_account_says_in_one_word_how_it_stands(): void
    {
        $account = $this->aContract(self::REGIONAL, 'AE', facts: ['region' => null], isReady: false);
        $accounts = app(MerchantAccounts::class);
        self::assertSame(AccountStanding::REGION_NOT_SET, $this->standing($account));
        $accounts->change(account: $account, facts: ['region' => 'others']);
        self::assertSame(AccountStanding::READY_TO_TEST, $this->standing($account), 'It is off and nobody tried it.');
        $accounts->change(account: $account, facts: ['agreed_currencies' => ['SAR' => $this->confirmed()]]);
        self::assertSame(AccountStanding::CURRENCY_NOT_IN_CONTRACT, $this->standing($account));
        $accounts->change(account: $account, facts: ['agreed_currencies' => null, 'contract_terms' => ['markets' => ['KW']]]);
        self::assertSame(AccountStanding::MARKET_NOT_ALLOWED, $this->standing($account));
        $accounts->change(account: $account, facts: ['contract_terms' => null]);
        PaymentAccountAssignment::query()->update(['company_id' => $this->saudi->id]);
        self::assertSame(AccountStanding::WAITS_FOR_THE_COMPANY, $this->standing($account));
        PaymentAccountAssignment::query()->delete();
        self::assertSame(AccountStanding::NOT_ASSIGNED, $this->standing($account));
        foreach (ExclusionReason::cases() as $reason) {
            self::assertNotSame('', AccountStanding::of($reason)->value);
        }
    }

    public function test_a_gateway_that_asks_for_a_branch_is_not_started_without_one(): void
    {
        $this->connectors(new FakeConnector(['asksForABranch' => true]));
        $account = $this->aShopThatCollects();

        self::assertSame([$account->id => 'missing_credentials'], $this->reasons($this->decide($this->aContext('AE', $account->legal_entity_id, 'AED'))));
        PaymentAccountAssignment::query()->update(['branch_code' => 'AE-1']);
        self::assertSame('AE-1', $this->anAttempt()->route->branchCode);
    }

    public function test_a_payment_through_a_contract_that_does_not_allow_it_is_not_stored(): void
    {
        $account = $this->aContract(self::REGIONAL, 'AE', facts: ['contract_terms' => ['domains' => ['elsewhere.example']]]);

        try {
            $this->anAttempt(gateway: self::REGIONAL);
            self::fail('A payment began on a page its contract does not name.');
        } catch (PaymentWayNotOfferedException $refusal) {
            self::assertSame(ExclusionReason::SITE, $refusal->reason);
        }
        self::assertSame([0, 1], [PaymentAttempt::query()->count(), PaymentGatewayAccount::query()->whereKey($account->id)->count()]);
    }

    /**
     * @param array<string, mixed> $facts of the account
     * @param array<string, mixed> $assigned of the assignment
     */
    private function aContract(
        string $gateway,
        string $country,
        ?LegalEntity $company = null,
        array $facts = [],
        array $assigned = [],
        ?string $money = null,
        ?string $merchant = null,
        bool $offered = true,
        bool $isReady = true,
    ): PaymentGatewayAccount {
        $company ??= $this->sellerIn($country);
        $money ??= ['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD'][$country];
        $facts = [
            'contract_country' => $country, 'merchant_country' => $country, 'region' => $gateway === self::REGIONAL ? ($country === 'SA' ? 'sa' : 'others') : null,
            'agreed_currencies' => [$money => $this->confirmed()], ...$facts,
        ];
        $account = $isReady
            ? $this->aMerchant(company: $company, country: $country, gateway: $gateway, merchant: $merchant, facts: $facts)
            : app(MerchantAccounts::class)->add(gateway: $gateway, environment: 'test', country: $country, companyId: $company->id, externalMerchant: 'M-off', secrets: [FakeConnector::SECRET => 'x'], facts: $facts);
        $this->anAssignment($account, $country, $company, $money, $assigned);
        if ($offered) {
            $this->isOffered($country, $gateway);
        }

        return $account;
    }

    private function begun(string $market = 'AE', string $currency = 'AED'): Attempt
    {
        $attempt = $this->anAttempt(market: $market, currency: $currency, gateway: self::REGIONAL);
        app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.example.invalid/back', notifyAt: 'https://shop.example.invalid/told');

        return $this->rowOf($attempt)->toAttempt();
    }

    private function sellerIn(string $market): ?LegalEntity
    {
        return ['SA' => $this->saudi, 'AE' => $this->emirati][$market] ?? null;
    }

    /** @param array<string, mixed> $instead @return array<string, mixed> */
    private function confirmed(array $instead = []): array
    {
        return ['minimum' => null, 'maximum' => null, 'confirmed_by' => 'A made-up person', 'confirmed_on' => now()->toDateString(), 'reference' => null, ...$instead];
    }

    private function standing(PaymentGatewayAccount $account): AccountStanding
    {
        return app(StandingOfAccounts::class)->of($account->refresh())[0]->standing;
    }

    private function abilities(): GatewayAbilities
    {
        return app(GatewayAbilities::class);
    }

    /** @param list<string>|null $countries */
    private function ability(
        string $gateway,
        string $country,
        ?string $region,
        string $currency,
        ?string $another = null,
        ?array $countries = null,
        string $protocol = 'v2',
        ?string $proved = '2026-12-31',
        bool $isWithdrawn = false,
    ): GatewayAbility {
        return new GatewayAbility(
            gateway: $gateway,
            country: $country,
            region: $region,
            orderCountries: $countries ?? [$country],
            currencies: array_fill_keys(array_filter([$currency, $another]), []),
            channels: ['web', 'android', 'ios'],
            protocol: $protocol,
            source: 'A page that was made up',
            provedOn: $proved,
            isWithdrawn: $isWithdrawn,
        );
    }

    /** What the code ships of these gateways, and nothing else. */
    private function knows(GatewayAbility ...$shipped): void
    {
        $this->app->forgetInstance(GatewayAbilities::class);
        $this->connectors(...array_map(fn (string $key): FakeConnector => $this->app->make(PaymentConnectors::class)->connector($key), array_keys(array_filter(
            $this->app->make(PaymentConnectors::class)->all(),
            fn (mixed $one, string $key): bool => $this->app->make(PaymentConnectors::class)->connector($key) !== null,
            ARRAY_FILTER_USE_BOTH,
        ))));
        $this->app->instance(GatewayAbilities::class, new GatewayAbilities(
            shipped: [new class (array_values($shipped)) implements KnowsAbilities {
                public function __construct(private readonly array $shipped)
                {
                }

                public function abilities(): array
                {
                    return $this->shipped;
                }
            }],
            connectors: $this->app->make(PaymentConnectors::class),
            tables: $this->app->make(EngineTables::class),
        ));
    }

    /** @param array<int, int> $shelves product => category */
    private function aTableOfProducts(array $shelves): void
    {
        Schema::dropIfExists('products');
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            foreach (['category_id', 'sub_category_id', 'sub_sub_category_id'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('category_ids');
        });
        foreach ($shelves as $product => $category) {
            DB::table('products')->insert(['id' => $product, 'category_id' => 1, 'category_ids' => json_encode([['id' => (string) $category, 'position' => 1]])]);
        }
    }
}
