<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\PaymentChannel;
use App\Exceptions\GatewayAccountRefusedException;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentCollectionMandate;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Routing\GatewayStops;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Engine\Sellers\SellerAppointments;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\Panel\Engine\AccountsOfTheEngine;
use DomainException;
use Tests\Support\Payments\FakeConnector;

/** docs/payments/PROGRAM.md, rules 1 to 4: what is offered, through which account, and why everything else is not. */
final class OneAccountServesSeveralMarketsTest extends PaymentEngineTestCase
{
    public function test_one_account_serves_three_shops_of_one_company_and_stopping_one_leaves_the_others(): void
    {
        $company = $this->aCompanyIn('AE');
        $account = $this->aMerchant(company: $company);
        foreach (['AE' => 'AED', 'SA' => 'SAR', 'KW' => 'KWD'] as $market => $currency) {
            $this->anAssignment($account, $market, $company, $currency);
            $this->isOffered($market);
            if ($market !== 'AE') {
                $this->appoint($company->id, $market);
            }
        }
        PaymentAccountAssignment::query()->where('market', 'SA')->update(['is_on' => false]);

        self::assertSame([$account->id], array_column($this->decide($this->aContext('AE', $company, 'AED'))->offers, 'accountId'));
        self::assertSame([$account->id], array_column($this->decide($this->aContext('KW', $company, 'KWD'))->offers, 'accountId'));
        $saudi = $this->decide($this->aContext('SA', $company, 'SAR'));
        self::assertSame([], $saudi->offers);
        self::assertSame([$account->id => 'not_in_force'], $this->reasons($saudi));
        self::assertSame((int) $company->id, app(WhoSells::class)->in('KW'));
    }

    public function test_an_account_in_the_country_is_not_offered_where_nobody_assigned_it(): void
    {
        $company = $this->aCompanyIn('AE');
        $this->aMerchant(company: $company);
        $this->isOffered('AE');

        $decision = $this->decide($this->aContext('AE', $company, 'AED'));
        self::assertSame([], $decision->offers);
        self::assertSame([FakeConnector::KEY => 'no_assignment'], $this->reasons($decision));
        self::assertSame([FakeConnector::KEY => 'market_off'], $this->reasons($this->decide($this->aContext('KW', $company, 'KWD'))));
    }

    public function test_another_company_collects_only_under_an_approved_mandate_the_provider_allows(): void
    {
        $seller = $this->aCompanyIn('SA');
        $account = $this->aMerchant(company: $this->aCompanyIn('AE'));
        $this->anAssignment($account, 'SA', $seller, 'SAR');
        $this->isOffered('SA');
        $context = $this->aContext('SA', $seller, 'SAR');
        $mandates = app(CollectionMandates::class);

        self::assertSame([$account->id => 'another_company'], $this->reasons($this->decide($context)));

        $written = $mandates->write(accountId: $account->id, sellingCompanyId: $seller->id, market: 'SA', from: now()->subDay(), until: null, document: 'Contract 1', providerConfirmation: null, by: 1);
        try {
            $mandates->approve($written, by: 2);
            self::fail('A mandate the provider has not allowed was approved.');
        } catch (DomainException) {
        }
        self::assertSame([], $this->decide($context)->offers);

        $written->forceFill(['provider_confirmation' => 'Letter 7'])->save();
        $mandates->approve($written, by: 2);
        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($context)));

        $mandates->revoke(PaymentCollectionMandate::query()->findOrFail($written->id), by: 2);
        self::assertSame([], $this->decide($context)->offers);
    }

    public function test_an_appointment_counts_only_from_its_day_and_two_on_one_day_are_refused(): void
    {
        $first = $this->aCompanyIn('AE');
        $second = $this->aCompanyIn('QA');
        $appointments = app(SellerAppointments::class);
        $this->appoint($first->id, 'KW');
        self::assertSame((int) $first->id, $appointments->companyOf('KW'));
        self::assertNull($appointments->companyOf('KW', now()->subYear()));

        $other = $appointments->write(companyId: $second->id, market: 'KW', from: now(), until: null, document: 'Another', by: 1);
        self::assertSame((int) $first->id, $appointments->companyOf('KW'), 'What nobody approved is not in force.');
        $this->expectException(DomainException::class);
        $appointments->approve($other, by: 2);
    }

    public function test_two_accounts_of_one_gateway_take_two_currencies_of_one_market(): void
    {
        $company = $this->aCompanyIn('AE');
        $dirhams = $this->aMerchant(company: $company);
        $dinars = $this->aMerchant(company: $company);
        $this->anAssignment($dirhams, 'AE', $company, 'AED');
        $this->anAssignment($dinars, 'AE', $company, 'KWD');
        $this->isOffered('AE');

        self::assertSame($dirhams->id, $this->decide($this->aContext('AE', $company, 'AED'))->offers[0]->accountId);
        self::assertSame($dinars->id, $this->decide($this->aContext('AE', $company, 'KWD'))->offers[0]->accountId);
        self::assertSame(['currency', 'currency'], array_values($this->reasons($this->decide($this->aContext('AE', $company, 'QAR')))));
    }

    public function test_the_narrower_one_wins_then_the_smaller_priority_and_two_alike_are_both_set_aside(): void
    {
        $company = $this->aCompanyIn('AE');
        [$general, $forTheApp, $forSmall] = [$this->aMerchant($company), $this->aMerchant($company), $this->aMerchant($company)];
        $this->anAssignment($general, 'AE', $company, 'AED', ['priority' => 1]);
        $this->anAssignment($forTheApp, 'AE', $company, 'AED', ['channels' => ['ios'], 'priority' => 900]);
        $small = $this->anAssignment($forSmall, 'AE', $company, 'AED', ['max_amount' => '50', 'priority' => 900]);
        $this->isOffered('AE');

        $inTheApp = $this->decide($this->aContext('AE', $company, 'AED', channel: PaymentChannel::IOS))->offers[0];
        self::assertSame([$forTheApp->id, 'narrower_channel'], [$inTheApp->accountId, $inTheApp->because]);
        $web = $this->decide($this->aContext('AE', $company, 'AED'));
        self::assertSame([$general->id, 'only_one'], [$web->offers[0]->accountId, $web->offers[0]->because]);
        self::assertSame([$forTheApp->id => 'channel', $forSmall->id => 'amount_above'], $this->reasons($web));
        $ofFifty = $this->decide($this->aContext('AE', $company, 'AED', amount: '50.00'))->offers[0];
        self::assertSame([$forSmall->id, 'narrower_amount'], [$ofFifty->accountId, $ofFifty->because]);

        $small->forceFill(['max_amount' => null, 'priority' => 1])->save();
        $alike = $this->decide($this->aContext('AE', $company, 'AED'));
        self::assertSame([], $alike->offers);
        self::assertSame('two_accounts_alike', $this->reasons($alike)[$general->id]);
        self::assertSame('two_accounts_alike', $this->reasons($alike)[$forSmall->id]);
    }

    public function test_an_amount_the_provider_has_no_unit_for_is_not_rounded(): void
    {
        $this->connectors($this->fake = new FakeConnector(['currencies' => ['KWD' => ['places' => 3, 'step' => 10]]]));
        $this->aShopThatCollects('KW', 'KWD');
        $company = LegalEntity::query()->firstOrFail();

        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($this->aContext('KW', $company, 'KWD', amount: '1.230'))));
        self::assertSame(['amount_not_exact'], array_values($this->reasons($this->decide($this->aContext('KW', $company, 'KWD', amount: '1.234')))));
    }

    public function test_a_stop_ends_new_payments_at_once_and_where_it_was_said(): void
    {
        $account = $this->aShopThatCollects('AE', 'AED');
        $context = $this->aContext('AE', (int) $account->legal_entity_id, 'AED');
        $stops = app(GatewayStops::class);

        $stops->stop(gateway: FakeConnector::KEY, reason: 'Declines everything', by: 1, market: 'SA');
        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($context)));
        $stops->stop(gateway: FakeConnector::KEY, reason: 'Declines everything', by: 1, market: 'AE');
        self::assertSame([FakeConnector::KEY => 'stopped_by_safety'], $this->reasons($this->decide($context)));
        $stops->lift(gateway: FakeConnector::KEY, by: 1, market: 'AE');
        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($context)));
    }

    public function test_an_account_with_new_keys_waits_for_a_check_and_one_of_another_mode_is_never_used(): void
    {
        $account = $this->aShopThatCollects('AE', 'AED');
        $context = $this->aContext('AE', (int) $account->legal_entity_id, 'AED');
        $accounts = app(MerchantAccounts::class);

        $accounts->renewKeys(account: $account, secrets: [FakeConnector::SECRET => 'another-made-up-key']);
        self::assertSame([$account->id => 'account_not_verified'], $this->reasons($this->decide($context)));
        self::assertSame(2, $account->refresh()->credentials_version);
        $accounts->verify(account: $account, by: 1, check: $accounts->check(account: $account));
        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($context)));

        PaymentGatewayOffer::query()->update(['environment' => 'live']);
        self::assertSame([$account->id => 'environment'], $this->reasons($this->decide($context)));
        self::assertSame(1, $this->fake->provider->timesCalled('check'), 'Deciding asks no provider.');
        self::assertCount(1, $this->fake->provider->calls);
    }

    public function test_keys_the_provider_says_are_of_another_merchant_are_not_stored_over_the_keys_of_this_one(): void
    {
        $this->connectors(new class() extends FakeConnector {
            public function check(AccountInUse $account): ConnectionCheck
            {
                $merchant = $account->secret(self::SECRET) === 'key-of-another' ? 'M-OTHER' : $account->externalMerchant;

                return new ConnectionCheck(asked: true, passed: $merchant === $account->externalMerchant, words: 'answered', externalMerchant: $merchant);
            }
        });
        $account = $this->aShopThatCollects('AE', 'AED');
        $before = app(MerchantAccounts::class)->open(account: $account->refresh())->secret(FakeConnector::SECRET);
        $panel = app(AccountsOfTheEngine::class);

        try {
            $panel->write(id: $account->id, label: 'AE', isSharedOutside: false, secrets: [FakeConnector::SECRET => 'key-of-another'], adminId: 1);
            self::fail('The keys of another merchant were stored.');
        } catch (GatewayAccountRefusedException) {
            $now = PaymentGatewayAccount::query()->findOrFail($account->id);
            self::assertSame($before, app(MerchantAccounts::class)->open(account: $now)->secret(FakeConnector::SECRET), 'Open payments and refunds are asked about with these.');
            self::assertSame([1, true], [$now->credentials_version, $now->verified_at !== null]);
        }

        $panel->write(id: $account->id, label: 'AE', isSharedOutside: false, secrets: [FakeConnector::SECRET => 'a-newer-key'], adminId: 1);
        self::assertNull(PaymentGatewayAccount::query()->findOrFail($account->id)->verified_at, 'New keys of this merchant still wait for a check somebody asks for.');
    }

    private function appoint(int $company, string $market): void
    {
        $appointments = app(SellerAppointments::class);
        $appointments->approve($appointments->write(companyId: $company, market: $market, from: now()->subDay(), until: null, document: 'Paper', by: 1), by: 2);
    }
}
