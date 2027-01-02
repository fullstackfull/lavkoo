<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\AccountStanding;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\ApprovalRequest;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentCountryProposal;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayAbility;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\SecondApprover;
use App\Services\Payments\Panel\CountriesOfAGateway;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Payments\Panel\SettingsDesk;
use Illuminate\Support\Facades\DB;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** A contract from its first step to the word it is given in each shop, and the countries of its provider, by the forms of the pages. */
class AContractIsWrittenAndTestedTest extends TestCase
{
    use DrivesASecondApprover;
    use OpensThePaymentPagesOnTheEngine;

    private const GATEWAYS = '/admin/payments/gateways';

    private const ANOTHER_PERSON = 32;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOnTheEngine(known: [new FakeConnector(['regions' => ['uae' => 'https://uae.provider.test', 'ksa' => 'https://ksa.provider.test']])]);
        $this->insertStaffEmployee(id: self::ANOTHER_PERSON, modules: array_keys(PaymentPanelPermissionService::all()));
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_a_contract_is_opened_in_steps_and_says_how_it_stands_in_each_shop(): void
    {
        $page = $this->get(self::GATEWAYS . '/' . FakeConnector::KEY . '/contract?market=AE')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="AE" selected>', $page, 'the country of the shop is suggested');

        $this->send('/accounts', [
            'gateway' => FakeConnector::KEY, 'label' => 'Gulf', 'market' => 'AE', 'environment' => 'test', 'region' => 'uae', 'external_merchant' => 'M-1', 'keys' => [FakeConnector::SECRET => 'a-made-up-key'],
            'contract' => $this->contract(),
        ]);
        $account = PaymentGatewayAccount::query()->sole();
        $this->assertSame(['AE', 'AE', 'C-77', 'B-2'], [$account->contract_country, $account->merchant_country, $account->contract_reference, $account->branch_code]);
        $this->assertSame(['AED'], array_keys($account->agreed_currencies), 'a currency without a mark is not in the contract');
        $this->assertSame(['AE', 'OM'], $account->contract()->orderCountries);

        $this->anAssignment(account: $account, market: 'AE', company: $this->companyOf('AE'), currency: 'AED');
        $this->anAssignment(account: $account, market: 'KW', company: $this->companyOf('KW'), currency: 'KWD');
        $shown = $this->page("/accounts/$account->id/contract");
        $this->assertStringContainsString(translate(AccountStanding::WAITS_FOR_THE_COMPANY->value), $shown);
        $this->assertStringContainsString('C-77', $shown);
        $this->assertStringNotContainsString('a-made-up-key', $shown);
        $this->assertStringContainsString(translate(AccountStanding::WAITS_FOR_THE_COMPANY->value), $this->page('/' . FakeConnector::KEY . '?section=accounts'));
    }

    public function test_a_contract_is_changed_with_a_trace_and_refused_whole_where_it_is_not_right(): void
    {
        $account = $this->aGulfAccount();
        $this->send("/accounts/$account->id/contract", ['contract' => $this->contract()]);
        $this->assertSame('C-77', $account->refresh()->contract_reference);
        $written = DB::table('audit_logs')->where('action', 'payments.contract_written')->get();
        $this->assertCount(1, $written);
        $this->assertStringContainsString('approved_alone', json_encode($written->first()), 'nobody was asked beside the one who wrote it');

        $this->send("/accounts/$account->id/contract", ['contract' => ['reference' => 'C-88', 'confirmed_by' => ''] + $this->contract()]);
        $this->assertSame('C-77', $account->refresh()->contract_reference, 'nobody confirmed the currency, so nothing of it is written');

        $this->signInAsStaff(adminId: self::NOUR);
        $this->get(self::GATEWAYS . "/accounts/$account->id/contract")->assertNotFound();
        $this->post(self::GATEWAYS . "/accounts/$account->id/contract", ['contract' => $this->contract()])->assertNotFound();
    }

    public function test_a_contract_waits_for_a_second_person_as_keys_do_and_that_person_reads_it(): void
    {
        $account = $this->aGulfAccount();
        $this->buildTheApprovalTables();
        $this->theShopSets('second_approver_for_credentials', 1);
        $contract = "/accounts/$account->id/contract";
        $this->assertStringContainsString('name="' . SecondApprover::REASON_FIELD . '"', $this->page($contract));

        $form = ['contract' => $this->contract(), SecondApprover::REASON_FIELD => 'The bank sent a new contract'];
        $this->withoutMiddleware([EnsureAdminStepUp::class])->post(self::GATEWAYS . $contract, $form)->assertRedirect();
        $this->assertNull($account->refresh()->contract_reference, 'one person alone writes no contract');
        $request = ApprovalRequest::query()->sole();
        $this->assertStringContainsString('reference: C-77', $request->payload['shown']['contract']);
        $this->assertStringContainsString('currencies.AED.maximum: 5000', $request->payload['shown']['contract']);

        $request->forceFill(['status' => ApprovalRequest::STATUS_APPROVED])->save();
        $this->post(self::GATEWAYS . $contract, $form)->assertRedirect();
        $this->assertSame('C-77', $account->refresh()->contract_reference);
        $this->assertStringNotContainsString('approved_alone', json_encode(DB::table('audit_logs')->where('action', 'payments.contract_written')->get()));

        $this->dropTheApprovalTables();
    }

    public function test_a_new_account_and_new_keys_wait_for_a_second_person_and_what_was_typed_is_not_written_down(): void
    {
        $account = $this->aGulfAccount();
        $kept = DB::table($account->getTable())->where('id', $account->id)->value('credentials');
        $this->buildTheApprovalTables();
        $this->theShopSets('second_approver_for_credentials', 1);
        $keys = ['label' => 'Another name', 'keys' => [FakeConnector::SECRET => 'a-key-nobody-reads'], SecondApprover::REASON_FIELD => 'The bank sent new keys'];

        $this->withoutMiddleware([EnsureAdminStepUp::class])->post(self::GATEWAYS . '/accounts', $keys + ['gateway' => FakeConnector::KEY, 'market' => 'AE', 'environment' => 'test', 'region' => 'uae'])->assertSessionHasNoErrors();
        $this->assertSame(1, PaymentGatewayAccount::query()->count(), 'one person alone opens no account');
        $this->post(self::GATEWAYS . "/accounts/$account->id", $keys)->assertSessionHasNoErrors();
        $this->assertSame([$account->label, $kept], [$account->refresh()->label, DB::table($account->getTable())->where('id', $account->id)->value('credentials')]);

        $this->assertSame([GuardedAction::CredentialChange->workflow(), GuardedAction::CredentialChange->workflow()], ApprovalRequest::query()->pluck('workflow')->all());
        $this->assertStringNotContainsString('a-key-nobody-reads', DB::table('approval_requests')->get()->toJson());

        $this->dropTheApprovalTables();
    }

    public function test_an_account_is_checked_by_whoever_may_write_its_keys_and_by_nobody_else(): void
    {
        $account = $this->aGulfAccount();
        DB::table($account->getTable())->where('id', $account->id)->update(['verified_at' => null]);
        $this->insertStaffEmployee(id: 33, modules: [PaymentPanelPermissionService::SEE_ACCOUNTS]);
        $this->signInAsStaff(adminId: 33);

        $this->assertStringNotContainsString("/accounts/$account->id/check", $this->page('/' . FakeConnector::KEY . '?section=accounts'));
        $this->post(self::GATEWAYS . "/accounts/$account->id/check")->assertRedirect(route('admin.dashboard.index'));
        $this->assertNull($account->refresh()->verified_at);

        $this->signInAsStaff(adminId: self::LAYLA);
        $this->assertStringContainsString("/accounts/$account->id/check", $this->page('/' . FakeConnector::KEY . '?section=accounts'));
        $this->send("/accounts/$account->id/check");
        $this->assertNotNull($account->refresh()->verified_at);
    }

    public function test_the_test_tells_the_connection_the_merchant_and_the_basket_apart(): void
    {
        $account = $this->aGulfAccount();
        $this->isOffered(market: 'AE');
        $this->anAssignment(account: $account, market: 'AE', company: $this->companyOf('AE'), currency: 'AED', instead: ['max_amount' => '500']);

        $fits = $this->page("/accounts/$account->id/contract?market=AE&channel=web&amount=100");
        $this->assertSame([translate('never_checked'), true, true], [$this->saidOf($fits, 'the_connection_to_the_provider'), $this->isGood($fits, 'the_approval_of_the_merchant'), $this->isGood($fits, 'paying_for_this_basket')]);
        $this->assertStringContainsString('uae.provider.test', $fits);

        $tooMuch = $this->page("/accounts/$account->id/contract?market=AE&channel=web&amount=501");
        $this->assertFalse($this->isGood($tooMuch, 'paying_for_this_basket'));
        $this->assertStringContainsString(translate('why_left_out_amount_above'), $tooMuch);

        $account->update(['status' => false]);
        $this->assertTrue($this->isGood($this->page("/accounts/$account->id/contract?market=AE&channel=web&amount=100"), 'paying_for_this_basket'), 'it is asked as if it were on');
        $this->assertFalse((bool) $account->refresh()->status);
        $this->assertSame(0, DB::table('payment_attempts')->count());
    }

    public function test_what_narrows_an_assignment_is_written_by_its_form_and_kept_by_every_other_publishing(): void
    {
        $account = $this->aGulfAccount();
        $this->isOffered(market: 'AE');
        $this->anAssignment(account: $account, market: 'AE', company: $this->companyOf('AE'), currency: 'AED', instead: ['branch_code' => 'B-9']);
        $key = "$account->id|AE|{$this->companyOf('AE')->id}|AED";

        $this->send('/' . FakeConnector::KEY . '/currencies', ['rows' => [$key => ['on' => '1', 'priority' => '10', 'countries' => 'ae, OM', 'products' => 'four_parts', 'closed' => ['', '7']]]]);
        $this->publish();
        $this->send('/' . FakeConnector::KEY . '/order', ['rows' => ['AE' => '4']]);
        $this->publish();

        $tie = PaymentAccountAssignment::query()->where('account_id', $account->id)->latest('id')->firstOrFail();
        $this->assertSame([['AE', 'OM'], ['four_parts'], [7], 'B-9'], [$tie->order_countries, $tie->products, $tie->closed_categories, $tie->branch_code]);

        $this->withoutMiddleware([EnsureAdminStepUp::class])->post(self::GATEWAYS . '/' . FakeConnector::KEY . '/currencies', ['rows' => [$key => ['on' => '1', 'priority' => '10', 'countries' => 'Oman']]])->assertSessionHasErrors("rows.$key.countries");
    }

    public function test_a_country_counts_only_after_another_person_agreed_and_is_closed_at_once(): void
    {
        $form = ['country' => 'SA', 'region' => 'ksa', 'order_countries' => 'sa bh', 'currencies' => 'SAR', 'channels' => ['web'], 'protocol' => '1', 'source' => 'the guide of the provider, page 4', 'proved_on' => now()->toDateString()];
        $address = '/' . FakeConnector::KEY . '/countries';
        $this->send($address, $form);
        $proposal = PaymentCountryProposal::query()->sole();
        $this->assertSame(1, DB::table('payment_country_proposals')->whereNull('decided_at')->count());
        $this->assertSame(0, PaymentGatewayAbility::query()->count(), 'nothing counts yet');

        $this->send("/countries/$proposal->id/approve");
        $this->assertSame(0, PaymentGatewayAbility::query()->count(), 'nobody approves what they wrote');

        $this->signInAsStaff(adminId: self::ANOTHER_PERSON);
        $this->assertStringContainsString(route('admin.payments.gateways.countries.approve', ['proposal' => $proposal->id]), $this->page($address));
        $this->send("/countries/$proposal->id/approve");
        $known = $this->app->make(CountriesOfAGateway::class)->known(gateway: FakeConnector::KEY)[0];
        $this->assertSame(['SA', 'ksa', ['SA', 'BH'], true, 1], [$known->country, $known->region, $known->orderCountries, $known->isProved(), $known->version]);

        $this->send("$address/close", ['country' => 'SA', 'region' => 'ksa']);
        $this->assertTrue($this->app->make(CountriesOfAGateway::class)->known(gateway: FakeConnector::KEY)[0]->isWithdrawn);
        $this->assertStringContainsString(translate('this_country_is_closed'), $this->page($address));

        $this->signInAsStaff(adminId: self::NOUR);
        $this->post(self::GATEWAYS . $address, $form)->assertForbidden();
    }

    public function test_a_server_address_is_taken_for_no_region_and_an_overtaken_country_is_not_approved(): void
    {
        $form = ['country' => 'SA', 'region' => 'https://evil.example', 'order_countries' => 'SA', 'currencies' => 'SAR', 'channels' => ['web'], 'protocol' => '1', 'source' => 'page 4', 'proved_on' => now()->toDateString()];
        $address = '/' . FakeConnector::KEY . '/countries';
        $this->post(self::GATEWAYS . $address, $form)->assertSessionHasErrors('region');

        $this->send($address, ['region' => 'ksa'] + $form);
        $this->send($address, ['region' => 'ksa', 'currencies' => 'SAR USD'] + $form);
        [$first, $second] = PaymentCountryProposal::query()->orderBy('id')->pluck('id')->all();
        $this->signInAsStaff(adminId: self::ANOTHER_PERSON);
        $this->send("/countries/$second/approve");
        $this->send("/countries/$first/approve");
        $this->assertSame([2, true], [PaymentGatewayAbility::query()->count() + 1, PaymentCountryProposal::query()->find($first)->decided_at === null], 'it was written on what no longer stands');
        $this->send("/countries/$first/drop");
        $this->assertSame([], $this->app->make(CountriesOfAGateway::class)->waiting(gateway: FakeConnector::KEY));
    }

    public function test_an_account_no_shop_fits_says_so_and_the_way_to_its_test_stands_beside_the_log(): void
    {
        $this->connectors(new FakeConnector(['currencies' => ['EGP' => ['places' => 2, 'step' => 1]]]));
        $none = $this->aMerchant(company: $this->companyOf('AE'));
        $ties = PaymentAccountAssignment::query()->count();
        $address = '/' . FakeConnector::KEY;

        $this->assertStringContainsString(route('admin.payments.gateways.accounts.contract', ['account' => $none->id]) . '#test', $this->page("$address?section=review"));
        $this->assertStringContainsString(translate('no_shop_fits_this_account_and_nothing_was_made'), $this->page("$address?section=markets"));
        $this->assertSame($ties, PaymentAccountAssignment::query()->count());
    }

    /** @return array<string, mixed> */
    private function contract(): array
    {
        return [
            'contract_country' => 'AE', 'merchant_country' => 'AE', 'reference' => 'C-77', 'branch' => 'B-2', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => '',
            'confirmed_by' => 'the contact at the provider', 'confirmed_on' => now()->toDateString(),
            'currencies' => ['AED' => ['on' => '1', 'minimum' => '5', 'maximum' => '5000'], 'KWD' => ['minimum' => '', 'maximum' => '']],
            'terms' => ['markets' => ['AE', 'KW'], 'channels' => ['web', 'ios'], 'order_countries' => ['ae, om'], 'domains' => 'https://www.shop.example', 'app_ids' => '', 'products' => ''],
        ];
    }

    private function aGulfAccount(): PaymentGatewayAccount
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        DB::table($account->getTable())->where('id', $account->id)->update(['region' => 'uae']);

        return $account->refresh();
    }

    private function publish(): void
    {
        $this->send('/draft/publish', ['seen' => $this->app->make(SettingsDesk::class)->draft()->fingerprint(), 'even_without_a_way' => '1']);
    }

    private function page(string $address): string
    {
        return $this->get(self::GATEWAYS . $address)->assertOk()->getContent();
    }

    /** @param array<string, mixed> $form */
    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::GATEWAYS . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function isGood(string $page, string $answer): bool
    {
        return preg_match('~<li class="is-good">\s*<b>' . preg_quote(translate($answer), '~') . '</b>~', $page) === 1;
    }

    private function saidOf(string $page, string $answer): ?string
    {
        return preg_match('~<b>' . preg_quote(translate($answer), '~') . '</b>\s*<span>([^<]*)</span>~', $page, $said) === 1 ? html_entity_decode($said[1]) : null;
    }
}
