<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Models\PaymentGatewayAccount;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\PanelChange;
use App\Services\AuditLogger;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Staff\AdminStepUp;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The page of the panel where a company's own account at a payment gateway is opened, changed and switched on and off (D2-08).
 *
 * An account belongs to the company of its country (docs/gcc/DECISIONS.md), so who may do what here is asked twice: whether the employee holds the
 * account's COUNTRY, and whether they hold the COMPANY it is filed under. Everything is driven through the page's own routes, as an employee whose role
 * carries `3rd_party_setup` and nothing else, and what was written is read from the table.
 *
 * What the page must never do is show a credential, so its words are the names of the ones an account holds. What it must not need is a credential typed
 * twice, so an empty field keeps the stored one.
 *
 * The admin shell and the licence check are stood down, as every page test of this panel stands them down: they need the installed database. The
 * permission, the staff scope and the step-up are the route's own and are left standing.
 */
class TheGatewayAccountsOfTheCompaniesTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const PAGE = '/admin/third-party/payment-method/accounts';

    /** Three employees with the third-party setup and no other module: one of Kuwait, one of Saudi Arabia, one no scope row restricts. */
    private const KUWAITI_STAFF = 71;

    private const SAUDI_STAFF = 72;

    private const UNRESTRICTED_STAFF = 73;

    private const CATALOG_STAFF = 2;

    private const KUWAITI_SECRET = 'kuwait-company-secret-canary';

    private const SAUDI_SECRET = 'saudi-company-secret-canary';

    private const NEW_SECRET = 'typed-on-the-page-canary';

    /** What an employee types from a provider's letter. */
    private const CONFIRMED = ['confirmed_by' => 'The account manager at Paymob', 'confirmed_on' => '2026-11-01', 'reference' => 'LETTER-118'];

    private int $kuwaitiCompany;

    private int $saudiCompany;

    private PaymentGatewayAccount $kuwait;

    private PaymentGatewayAccount $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->installTheCompanyAndAccountTables();
        $this->installTheCurrencies();
        AuditLogger::forget();

        DB::table('admin_roles')->insert(['id' => 70, 'name' => 'Third-party setup', 'module_access' => json_encode(['3rd_party_setup']), 'status' => 1]);
        foreach ([self::KUWAITI_STAFF, self::SAUDI_STAFF, self::UNRESTRICTED_STAFF] as $id) {
            DB::table('admins')->insert(['id' => $id, 'name' => "Hand {$id}", 'email' => "hand{$id}@example.test", 'admin_role_id' => 70]);
        }

        $this->turnCompanyAccountsOn();
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.default_country' => 'SA', 'gcc.storefronts.payment_accounts.gateways' => $this->shippedGatewayList]);
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);

        $this->saudiCompany = (int) $this->aCompanyIn('SA')->id;
        $this->kuwaitiCompany = (int) $this->aCompanyIn('KW')->id;
        $this->kuwait = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::KUWAITI_SECRET], company: $this->kuwaitiCompany);
        $this->saudi = $this->anAccountFor(country: 'SA', secrets: ['secret_key' => self::SAUDI_SECRET], company: $this->saudiCompany);
        DB::table('audit_logs')->delete();

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([AdminMiddleware::class, ActivationCheckMiddleware::class]);
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();
        Schema::dropIfExists('currencies');
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    /* ------------------------------------------------------------ whose accounts they are */

    /** G-14: who may agree to new keys is asked of the country the account is for, whether it is opened or changed. */
    public function test_a_change_of_an_account_names_the_country_whose_people_may_agree_to_it(): void
    {
        $changes = [
            [Request::create('/admin/third-party/payment-method/accounts', 'POST', ['country' => 'SA', 'secrets' => ['secret_key' => 'typed-in-the-form']]), 'SA'],
            [Request::create("/admin/third-party/payment-method/accounts/{$this->kuwait->id}", 'PUT', ['secrets' => ['secret_key' => 'typed-in-the-form']]), 'KW'],
            [Request::create("/admin/third-party/payment-method/accounts/{$this->kuwait->id}/status", 'PUT', ['status' => 0]), 'KW'],
        ];

        foreach ($changes as [$request, $country]) {
            $request->setRouteResolver(static fn (): RoutingRoute => Route::getRoutes()->match($request));
            $change = app(PanelChange::class)->of(request: $request, action: GuardedAction::CredentialChange);

            $this->assertSame($country, $change->country);
            $this->assertStringNotContainsString('typed-in-the-form', (string) json_encode($change->facts));
        }
    }

    public function test_the_page_lists_the_accounts_of_the_countries_the_employee_holds_and_no_other(): void
    {
        $this->assertSame([$this->kuwait->id], $this->accountsShownTo(self::KUWAITI_STAFF));
        $this->assertSame([$this->saudi->id], $this->accountsShownTo(self::SAUDI_STAFF));
        $this->assertSame([$this->kuwait->id, $this->saudi->id], $this->accountsShownTo(self::UNRESTRICTED_STAFF));
        $this->assertSame([$this->kuwait->id, $this->saudi->id], $this->accountsShownTo(1), 'and the master account reads every one');

        $page = $this->openAs(self::KUWAITI_STAFF);
        $this->assertStringContainsString('Lavkoo KW Trading Co.', $page);
        preg_match_all('/id="gateway-account-' . $this->kuwait->id . '-[a-z_]+" name="secrets\[([a-z_]+)\]"/', $page, $fields);
        $this->assertSame([...GatewayAccountSecrets::NAMES, GatewayAccountSecrets::WEBHOOK_SECRET], $fields[1], 'one field for every name an account may hold');
        $this->assertStringNotContainsString('Lavkoo SA Trading Co.', $page, 'nor is the other company so much as named');
        $this->assertSame(['KW'], $this->countriesOffered($page), 'a new account is offered for the employee\'s own country');
        $this->assertContains('SA', $this->countriesOffered($this->openAs(self::UNRESTRICTED_STAFF)));
    }

    public function test_an_employee_opens_an_account_for_a_country_they_hold_and_for_no_other(): void
    {
        $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'KW', environment: 'live'))->assertRedirect();

        $opened = $this->theAccountOf(country: 'KW', environment: 'live');
        $this->assertNotNull($opened, 'Kuwait has its live account now');
        $this->assertSame($this->kuwaitiCompany, $opened->legal_entity_id, 'filed under the company registered for Kuwait, which nobody had to name');
        $this->assertFalse($opened->status, 'and switched off until somebody turns it on');
        $this->assertSame(48, strlen((string) $opened->webhook_path_token));
        $this->assertSame(self::NEW_SECRET, app(GatewayAccountSecrets::class)->read(account: $opened, name: 'secret_key'));
        $this->assertStringNotContainsString(self::NEW_SECRET, (string) $opened->getRawOriginal('credentials'), 'the credential is stored encrypted');

        foreach (['SA', 'AE', 'kw', ''] as $country) {
            $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $this->aNewAccount(country: $country, environment: 'live'));
        }
        $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'SA', environment: 'live'))->assertNotFound();
        $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, ['country' => ['KW']] + $this->aNewAccount(country: 'KW', environment: 'live'))->assertNotFound();
        $this->assertSame(3, PaymentGatewayAccount::query()->count(), 'no account of any other country was opened');

        $this->actAs(self::UNRESTRICTED_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'SA', environment: 'live'))->assertRedirect();
        $this->assertSame($this->saudiCompany, $this->theAccountOf(country: 'SA', environment: 'live')?->legal_entity_id);
    }

    public function test_an_employee_changes_and_switches_the_account_of_their_country_and_no_other(): void
    {
        $before = $this->storedRow($this->saudi);

        $this->change($this->saudi, self::KUWAITI_STAFF, ['label' => 'Mine now', 'secrets' => ['secret_key' => self::NEW_SECRET]])->assertNotFound();
        $this->switchTo($this->saudi, self::KUWAITI_STAFF, on: false)->assertNotFound();
        $this->assertSame($before, $this->storedRow($this->saudi), 'Saudi Arabia\'s account is what it was');

        $this->change($this->kuwait, self::KUWAITI_STAFF, [
            'label' => 'Kuwait at Paymob',
            'secrets' => ['secret_key' => self::NEW_SECRET, 'public_key' => 'pk', 'integration_id' => '2222', 'hmac' => 'signs'],
        ])->assertRedirect();
        $this->assertSame('Kuwait at Paymob', $this->kuwait->refresh()->label);
        $this->assertSame(self::NEW_SECRET, app(GatewayAccountSecrets::class)->read(account: $this->kuwait, name: 'secret_key'));

        $this->switchTo($this->kuwait, self::KUWAITI_STAFF, on: false)->assertRedirect();
        $this->assertFalse($this->kuwait->refresh()->status);
        $this->switchTo($this->kuwait, self::KUWAITI_STAFF, on: true)->assertRedirect();
        $this->assertTrue($this->kuwait->refresh()->status);

        $this->change($this->saudi, self::UNRESTRICTED_STAFF, ['label' => 'Riyadh'])->assertRedirect();
        $this->assertSame('Riyadh', $this->saudi->refresh()->label, 'an employee the scopes do not restrict reaches every account');
        $this->put(self::PAGE . '/999999', ['label' => 'x'])->assertNotFound();
        $this->put(self::PAGE . '/999999/status', ['status' => 1])->assertNotFound();
    }

    /**
     * The country is half of the question. An account of Kuwait that was filed under the Saudi company holds the Saudi company's credentials, so the
     * employee of Kuwait is not given it -- and neither is the employee of Saudi Arabia, whose country it is not.
     */
    public function test_an_account_filed_under_another_countrys_company_is_neither_countrys_to_open(): void
    {
        $misfiled = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::SAUDI_SECRET], environment: 'live', company: $this->saudiCompany);

        foreach ([self::KUWAITI_STAFF, self::SAUDI_STAFF] as $adminId) {
            $this->assertNotContains($misfiled->id, $this->accountsShownTo($adminId));
            $this->change($misfiled, $adminId, ['label' => 'x'])->assertNotFound();
            $this->switchTo($misfiled, $adminId, on: false)->assertNotFound();
        }
        $this->assertTrue($misfiled->refresh()->status);

        $this->assertContains($misfiled->id, $this->accountsShownTo(self::UNRESTRICTED_STAFF));
    }

    /** With the staff scopes off a scope row restricts nobody, so the page is every account to whoever holds the module: what each of its neighbours is. */
    public function test_with_the_staff_scopes_off_no_account_is_kept_from_anybody_with_the_module(): void
    {
        config(['gcc.staff.country_scopes' => false]);

        $this->assertSame([$this->kuwait->id, $this->saudi->id], $this->accountsShownTo(self::KUWAITI_STAFF));
        $this->change($this->saudi, self::KUWAITI_STAFF, ['label' => 'Riyadh'])->assertRedirect();
        $this->assertSame('Riyadh', $this->saudi->refresh()->label);
    }

    /** The accounts are one for each country, so a shop of one country has none of them: the page says whose settings take its money and names no country (DEF-PORT-61). */
    public function test_the_page_of_a_shop_of_one_country_names_no_country(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $page = $this->openAs(self::UNRESTRICTED_STAFF);

        $this->assertStringContainsString(e(translate('its_payments_go_through_the_platforms_own_gateway_settings')), $page);
        $this->assertSame([], $this->countriesOffered($page));
        foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM'] as $country) {
            $this->assertStringNotContainsString(StorefrontChoice::nameOf(country: $country), $page);
        }
    }

    public function test_the_page_asks_for_the_third_party_permission(): void
    {
        foreach ([['get', self::PAGE], ['post', self::PAGE], ['put', self::PAGE . '/' . $this->kuwait->id], ['put', self::PAGE . '/' . $this->kuwait->id . '/status']] as [$verb, $address]) {
            $this->actAs(self::CATALOG_STAFF)->{$verb}($address, ['status' => 0])->assertRedirect(route('admin.dashboard.index'));
        }

        $this->assertTrue($this->kuwait->refresh()->status);
    }

    /* ---------------------------------------------------------------------- what may be written */

    /** The rule of docs/gcc/DECISIONS.md on the page: an account is filed under the company of its country, and under no other whoever asks. */
    public function test_no_company_but_the_countrys_own_is_taken_from_the_page(): void
    {
        $this->change($this->kuwait, self::UNRESTRICTED_STAFF, ['company' => $this->saudiCompany, 'label' => 'x'])->assertRedirect();

        $this->assertSame($this->kuwaitiCompany, $this->kuwait->refresh()->legal_entity_id);
        $this->assertNotSame('x', $this->kuwait->label, 'and nothing else of the refused change was written');
        $this->assertToastSays(translate('a_gateway_account_belongs_to_the_company_registered_for_its_country'));
    }

    public function test_an_account_of_another_company_is_only_switched_off_until_it_is_filed_under_its_own(): void
    {
        $misfiled = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::SAUDI_SECRET], environment: 'live', company: $this->saudiCompany);
        $page = $this->openAs(self::UNRESTRICTED_STAFF);
        $this->assertStringContainsString(e(translate('this_gateway_account_is_filed_under_the_company_of_another_country')), $page);

        $this->change($misfiled, self::UNRESTRICTED_STAFF, ['label' => 'x'])->assertRedirect();
        $this->assertToastSays(translate('this_gateway_account_is_filed_under_the_company_of_another_country'));
        $this->assertNotSame('x', $misfiled->refresh()->label);

        $this->switchTo($misfiled, self::UNRESTRICTED_STAFF, on: false)->assertRedirect();
        $this->assertFalse($misfiled->refresh()->status, 'stopping it is never refused');
        $this->assertSame($this->saudiCompany, $misfiled->legal_entity_id);
        $this->switchTo($misfiled, self::UNRESTRICTED_STAFF, on: true)->assertRedirect();
        $this->assertFalse($misfiled->refresh()->status, 'and it is not started again as it is');

        $this->change($misfiled, self::UNRESTRICTED_STAFF, ['company' => $this->kuwaitiCompany, 'secrets' => ['secret_key' => self::NEW_SECRET]])->assertRedirect();
        $this->assertSame($this->kuwaitiCompany, $misfiled->refresh()->legal_entity_id);
        $this->assertStringNotContainsString(
            e(translate('this_gateway_account_is_filed_under_the_company_of_another_country')),
            $this->openAs(self::UNRESTRICTED_STAFF),
        );
    }

    /** A stored credential is named and never shown, not even a part of it; an empty field keeps it, and a field that is filled in replaces that one alone. */
    public function test_a_stored_credential_is_never_shown_and_an_empty_field_keeps_it(): void
    {
        app(GatewayAccountSecrets::class)->put(account: $this->kuwait, secrets: ['hmac' => 'kuwait-hmac-canary']);
        $page = $this->openAs(self::KUWAITI_STAFF);

        foreach ([self::KUWAITI_SECRET, 'kuwait-hmac-canary'] as $secret) {
            foreach ([$secret, substr($secret, 0, 6), substr($secret, -6)] as $shown) {
                $this->assertStringNotContainsString($shown, $page);
            }
        }
        $this->assertStringNotContainsString((string) $this->kuwait->getRawOriginal('credentials'), $page, 'nor the ciphertext of them');
        $this->assertSame(['hmac', 'secret_key'], $this->credentialsSaidToBeSaved($page, $this->kuwait));

        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'Kuwait', 'secrets' => ['secret_key' => '', 'hmac' => null, 'public_key' => self::NEW_SECRET]])->assertRedirect();

        $this->kuwait->refresh();
        $secrets = app(GatewayAccountSecrets::class);
        $this->assertSame(self::KUWAITI_SECRET, $secrets->read(account: $this->kuwait, name: 'secret_key'));
        $this->assertSame('kuwait-hmac-canary', $secrets->read(account: $this->kuwait, name: 'hmac'));
        $this->assertSame(self::NEW_SECRET, $secrets->read(account: $this->kuwait, name: 'public_key'));
    }

    /** A country whose account is on takes its payments through it and through nothing else, so it goes on when it can take one, and not before. */
    public function test_an_account_is_not_switched_on_before_it_holds_what_a_payment_needs_and_the_page_names_what_is_missing(): void
    {
        $needed = ['secret_key' => self::NEW_SECRET, 'public_key' => 'pk', 'integration_id' => '2222', 'hmac' => 'signs'];
        $names = [translate('secret_key'), translate('public_key'), translate('integration_id'), translate('hmac')];
        $refusal = translate('this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold');
        $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, ['secrets' => ['secret_key' => '', 'webhook_secret' => self::NEW_SECRET]] + $this->aNewAccount(country: 'KW', environment: 'live'));
        $account = $this->theAccountOf(country: 'KW', environment: 'live');
        $this->assertNotNull($account);

        while ($needed !== []) {
            $this->switchTo($account, self::KUWAITI_STAFF, on: true)->assertRedirect();
            $this->assertFalse($account->refresh()->status);
            $this->assertToastSays($refusal . ': ' . implode(', ', $names));

            $this->change($account, self::KUWAITI_STAFF, ['secrets' => array_splice($needed, 0, 1)])->assertRedirect();
            array_shift($names);
        }

        $this->switchTo($account, self::KUWAITI_STAFF, on: true)->assertRedirect();
        $this->assertTrue($account->refresh()->status);
    }

    /** Whoever opens a second account of the same country, gateway and mode has not seen the credentials it would replace. */
    public function test_an_account_that_is_there_is_not_written_over_by_opening_it_again(): void
    {
        $before = $this->storedRow($this->kuwait);

        $answer = $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'KW', environment: 'test'));

        $answer->assertRedirect();
        $this->assertToastSays(translate('this_country_already_has_an_account_for_this_gateway_and_mode'));
        $this->assertSame($before, $this->storedRow($this->kuwait));
        $this->assertSame('KW', session()->getOldInput('country'), 'what was asked for goes back to the form');
        $this->assertNull(session()->getOldInput('secrets'), 'and the credential does not');
    }

    public function test_only_a_configured_country_gateway_and_mode_has_an_account(): void
    {
        foreach ([['country' => 'EG'], ['gateway' => 'stripe'], ['environment' => 'sandbox'], ['secrets' => ['anything' => 'x']], ['label' => str_repeat('x', 192)]] as $wrong) {
            $this->actAs(self::UNRESTRICTED_STAFF)->post(self::PAGE, $wrong + $this->aNewAccount(country: 'AE', environment: 'live'))
                ->assertSessionHasErrors(key($wrong));
        }

        $this->assertSame(2, PaymentGatewayAccount::query()->count());
    }

    /** What is typed on the page reaches the session of nobody: neither a gateway's credential nor the employee's own password. */
    public function test_a_form_that_fails_puts_no_credential_and_no_password_in_the_session(): void
    {
        $this->actAs(self::KUWAITI_STAFF)->from(self::PAGE)->put(self::PAGE . '/' . $this->kuwait->id, [
            'label' => str_repeat('x', 192),
            'secrets' => ['secret_key' => self::NEW_SECRET],
            AdminStepUp::PASSWORD_FIELD => 'my-own-password',
        ])->assertSessionHasErrors('label');

        $this->assertStringNotContainsString(self::NEW_SECRET, json_encode(session()->all()));
        $this->assertStringNotContainsString('my-own-password', json_encode(session()->all()));
    }

    /* ------------------------------------------------------------- what the provider confirmed */

    /** Decision 2 of the owner: a provider is offered by what it agreed to with this country's company, and that is kept and changed on the page. */
    public function test_what_the_provider_confirmed_is_recorded_replaced_and_taken_off_the_account_on_the_page(): void
    {
        $this->assertNull($this->kuwait->agreed_currencies, 'an account starts with nothing on record');

        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD')->assertRedirect()->assertSessionHasNoErrors();
        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'USD', with: ['reference' => ''])->assertRedirect()->assertSessionHasNoErrors();

        $dinars = ['minimum' => null, 'maximum' => null] + self::CONFIRMED;
        $this->assertSame(['KWD' => $dinars, 'USD' => array_replace($dinars, ['reference' => null])], $this->agreedBy($this->kuwait));
        $page = $this->openAs(self::KUWAITI_STAFF);
        foreach (['KWD', 'USD', self::CONFIRMED['confirmed_by'], self::CONFIRMED['confirmed_on'], self::CONFIRMED['reference']] as $shown) {
            $this->assertStringContainsString($shown, $this->agreementsOn($page, $this->kuwait));
        }

        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD', with: ['reference' => 'LETTER-240'])->assertRedirect();
        $this->assertSame('LETTER-240', $this->agreedBy($this->kuwait)['KWD']['reference'], 'the new letter takes the place of the old one');
        $this->assertCount(2, $this->agreedBy($this->kuwait));

        $this->takeOffRecord($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD')->assertRedirect();
        $this->assertSame(['USD'], array_keys($this->agreedBy($this->kuwait)));
        $this->takeOffRecord($this->kuwait, self::KUWAITI_STAFF, currency: 'USD')->assertRedirect();
        $this->assertNull($this->kuwait->refresh()->agreed_currencies, 'and the account is what it was before anything was recorded');
        $this->assertNull($this->saudi->refresh()->agreed_currencies, 'the account of the other country was never touched');
    }

    /** The form offers the money of the account's own country first, and then what the platform prices in. A currency that is switched off is neither. */
    public function test_the_form_offers_the_countrys_own_currency_first_and_none_the_platform_does_not_price_in(): void
    {
        preg_match('#<select[^>]*id="gateway-account-agreement-' . $this->kuwait->id . '-currency".*?</select>#s', $this->openAs(self::KUWAITI_STAFF), $select);
        preg_match_all('#<option value="([A-Z]{3})"#', $select[0] ?? '', $offered);

        $this->assertSame(['KWD', 'AED', 'SAR', 'USD'], $offered[1]);
    }

    public function test_an_agreement_that_does_not_say_who_confirmed_it_and_when_is_not_recorded(): void
    {
        $wrongs = [
            ['currency' => 'EGP'], ['currency' => 'XXX'], ['currency' => ''], ['currency' => ['KWD']],
            ['confirmed_by' => ''], ['confirmed_by' => str_repeat('x', 192)],
            ['confirmed_on' => ''], ['confirmed_on' => '01/11/2026'], ['confirmed_on' => now()->addDays(2)->toDateString()],
            ['reference' => str_repeat('x', 192)],
            ['status' => ''],
        ];

        foreach ($wrongs as $wrong) {
            $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD', with: $wrong)->assertRedirect()->assertSessionHasErrors(key($wrong));
        }
        $this->assertNull($this->kuwait->refresh()->agreed_currencies);
    }

    /** The checkout offers no method of an ordinary gateway by the amount of the order, so a limit typed for one would be a limit that nothing keeps. */
    public function test_an_amount_is_asked_of_a_pay_later_provider_alone_and_in_the_places_of_its_currency(): void
    {
        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD', with: ['minimum_amount' => '10', 'maximum_amount' => '100'])->assertRedirect();
        $this->assertSame([null, null], [$this->agreedBy($this->kuwait)['KWD']['minimum'], $this->agreedBy($this->kuwait)['KWD']['maximum']]);

        $payLater = $this->aPayLaterAccountOf(country: 'KW');
        $wrongs = [
            ['minimum_amount' => ''], ['minimum_amount' => '0'], ['minimum_amount' => '-1'], ['minimum_amount' => 'ten'], ['minimum_amount' => '1e2'],
            ['minimum_amount' => '10.0001'], ['maximum_amount' => ''], ['maximum_amount' => '9.999'], ['maximum_amount' => '10000000'],
        ];
        foreach ($wrongs as $wrong) {
            $this->agree($payLater, self::KUWAITI_STAFF, currency: 'KWD', with: $wrong + ['minimum_amount' => '10', 'maximum_amount' => '100'])->assertSessionHasErrors(key($wrong));
        }
        $this->agree($payLater, self::KUWAITI_STAFF, currency: 'SAR', with: ['minimum_amount' => '10.005', 'maximum_amount' => '100'])->assertSessionHasErrors('minimum_amount');
        $this->assertNull($payLater->refresh()->agreed_currencies);

        $this->agree($payLater, self::KUWAITI_STAFF, currency: 'KWD', with: ['minimum_amount' => '10.005', 'maximum_amount' => '100'])->assertSessionHasNoErrors();
        $this->agree($payLater, self::KUWAITI_STAFF, currency: 'SAR', with: ['minimum_amount' => '100', 'maximum_amount' => '100'])->assertSessionHasNoErrors();
        $this->assertSame(
            ['KWD' => ['10.005', '100.000'], 'SAR' => ['100.00', '100.00']],
            array_map(static fn (array $agreed): array => [$agreed['minimum'], $agreed['maximum']], $this->agreedBy($payLater)),
        );
        $this->assertStringContainsString('10.005 – 100.000', $this->agreementsOn($this->openAs(self::KUWAITI_STAFF), $payLater));
    }

    public function test_an_employee_records_what_was_confirmed_for_the_account_of_their_country_and_no_other(): void
    {
        $misfiled = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::SAUDI_SECRET], environment: 'live', company: $this->saudiCompany);

        $this->agree($this->saudi, self::KUWAITI_STAFF, currency: 'SAR')->assertNotFound();
        $this->takeOffRecord($this->saudi, self::KUWAITI_STAFF, currency: 'SAR')->assertNotFound();
        $this->agree($misfiled, self::KUWAITI_STAFF, currency: 'KWD')->assertNotFound();
        $this->agree($this->kuwait, self::CATALOG_STAFF, currency: 'KWD')->assertRedirect(route('admin.dashboard.index'));
        $this->actAs(self::UNRESTRICTED_STAFF)->put(self::PAGE . '/999999/agreement', ['status' => 0, 'currency' => 'KWD'])->assertNotFound();
        $this->assertSame([null, null, null], PaymentGatewayAccount::query()->pluck('agreed_currencies')->all());

        $this->agree($this->saudi, self::UNRESTRICTED_STAFF, currency: 'SAR')->assertRedirect();
        $this->assertSame(['SAR'], array_keys($this->agreedBy($this->saudi)));

        $this->agree($misfiled, self::UNRESTRICTED_STAFF, currency: 'KWD')->assertRedirect();
        $this->assertToastSays(translate('this_gateway_account_is_filed_under_the_company_of_another_country'));
        $this->assertNull($misfiled->refresh()->agreed_currencies, 'its provider confirmed nothing for the company that would sell through it');
        $misfiled->forceFill(['agreed_currencies' => ['KWD' => self::CONFIRMED]])->save();
        $this->takeOffRecord($misfiled, self::UNRESTRICTED_STAFF, currency: 'KWD')->assertRedirect();
        $this->assertNull($misfiled->refresh()->agreed_currencies, 'and taking one off is never refused');
    }

    /** Nobody has confirmed anything for the merchant that took over, so its account starts with nothing and the old one's is not carried to it. */
    public function test_the_account_of_another_merchant_starts_with_nothing_on_record(): void
    {
        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD')->assertRedirect();
        $typed = ['secret_key' => self::NEW_SECRET, 'public_key' => 'public', 'integration_id' => '2222', 'hmac' => 'signing'];
        $this->change($this->kuwait, self::KUWAITI_STAFF, ['secrets' => $typed, 'merchant' => 'another'])->assertRedirect();

        $new = PaymentGatewayAccount::query()->where('storefront_country', 'KW')->whereKeyNot($this->kuwait->id)->sole();
        $this->assertNull($new->agreed_currencies);
        $this->assertSame(['KWD'], array_keys($this->agreedBy($this->kuwait)), 'what the old one took its payments under stays with it');

        $page = $this->openAs(self::KUWAITI_STAFF);
        $this->assertStringNotContainsString(self::PAGE . '/' . $this->kuwait->id . '/agreement"', $page);
        $this->assertStringContainsString(self::PAGE . '/' . $new->id . '/agreement"', $page);
        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'USD')->assertRedirect();
        $this->assertSame(['KWD'], array_keys($this->agreedBy($this->kuwait)));
    }

    public function test_the_person_who_agrees_to_it_reads_everything_that_would_be_recorded(): void
    {
        $facts = $this->factsOf(['status' => 1] + $this->whatWasConfirmed(currency: 'KWD', with: ['minimum_amount' => '10', 'maximum_amount' => '100']));

        $this->assertEquals(self::CONFIRMED + [
            'currency' => 'KWD', 'minimum_amount' => '10', 'maximum_amount' => '100', 'the_provider_takes_this_currency_through_this_account' => true,
        ], $facts);
        $this->assertFalse($this->factsOf(['status' => 0, 'currency' => 'KWD'])['the_provider_takes_this_currency_through_this_account']);
    }

    /** Every shop there is runs this code before the migration that adds the column has. */
    public function test_before_its_column_is_there_the_page_is_what_it_was(): void
    {
        Schema::table('payment_gateway_accounts', static fn (Blueprint $table) => $table->dropColumn('agreed_currencies'));

        $this->assertStringNotContainsString('/agreement"', $this->openAs(self::UNRESTRICTED_STAFF));
        foreach (['agree', 'takeOffRecord'] as $act) {
            $this->{$act}($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD')->assertRedirect();
            $this->assertToastSays(translate('the_gateway_accounts_of_the_companies_are_not_installed_yet'));
        }
        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'Kuwait'])->assertRedirect();
        $this->assertSame('Kuwait', $this->kuwait->refresh()->label);
    }

    /* --------------------------------------------------------------- the account that pays later */

    /** The card says what the checkout would answer, one missing thing at a time and in the order they are asked. */
    public function test_the_card_of_a_pay_later_account_says_whether_the_method_is_offered_and_if_not_why(): void
    {
        config(['gcc.payments.bnpl.mode' => 'off', 'gcc.payments.bnpl.environment' => 'live']);
        $account = $this->aPayLaterAccountOf(country: 'SA');
        $says = fn (): array => array_keys(array_filter([
            'offered' => translate('yes_for_orders_within_the_recorded_amounts'),
            'off on the server' => translate('no_because_paying_later_is_switched_off_on_the_server'),
            'the other mode' => translate('no_because_the_server_takes_pay_later_payments_in_the_other_mode'),
            'the account is off' => translate('no_because_this_account_is_switched_off'),
            'not on record' => translate('no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record'),
        ], fn (string $sentence): bool => str_contains($this->openAs(self::SAUDI_STAFF), e($sentence))));

        $this->assertSame(['off on the server'], $says());
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $this->assertSame(['the other mode'], $says());
        config(['gcc.payments.bnpl.environment' => 'test']);
        $this->assertSame(['the account is off'], $says());

        $this->switchTo($account, self::SAUDI_STAFF, on: true)->assertRedirect();
        $this->assertSame(['not on record'], $says());
        $amounts = ['minimum_amount' => '100', 'maximum_amount' => '5000'];
        $this->agree($account, self::SAUDI_STAFF, currency: 'AED', with: $amounts)->assertRedirect();
        $this->assertSame(['not on record'], $says(), 'dirhams pay for nothing in Saudi Arabia');
        $this->agree($account, self::SAUDI_STAFF, currency: 'SAR', with: $amounts)->assertRedirect();
        $this->assertSame(['offered'], $says());
    }

    public function test_the_card_of_a_pay_later_account_asks_for_what_that_provider_gives_and_names_the_address_it_tells(): void
    {
        $account = $this->aPayLaterAccountOf(country: 'SA', switchedOn: false);
        $card = $this->cardOf($this->openAs(self::SAUDI_STAFF), $account);

        preg_match_all('/id="gateway-account-' . $account->id . '-[a-z_]+" name="secrets\[([a-z_]+)\]"/', $card, $fields);
        $this->assertSame(['secret_key', 'merchant_id', GatewayAccountSecrets::WEBHOOK_SECRET], $fields[1]);
        $this->assertStringContainsString(route('payments.bnpl.notification', ['provider' => 'tabby']), $card);
        $this->assertStringContainsString('<code>X-Webhook-Secret</code>', $card);

        $other = $this->cardOf($this->openAs(self::SAUDI_STAFF), $this->saudi);
        $this->assertStringContainsString(e(translate('what_the_provider_confirmed_for_this_account')), $other);
        $this->assertStringNotContainsString(e(translate('offered_at_the_checkout_of_this_country')), $other, 'an account of any other gateway is asked no such thing');
        $this->assertStringNotContainsString('minimum_amount', $other);
    }

    /* ----------------------------------------------------------------- step-up and the trail */

    /** The writes ask the employee to prove who they are again while that is switched on, as the platform's own gateway credentials do. */
    public function test_every_write_asks_for_the_employees_password_while_step_up_is_on(): void
    {
        config(['gcc.staff.step_up.enabled' => true]);
        $this->giveThePasswordTo(self::KUWAITI_STAFF, password: 'my-own-password');
        $before = $this->storedRow($this->kuwait);

        $page = $this->openAs(self::KUWAITI_STAFF);
        $this->assertSame(4, substr_count($page, 'name="' . AdminStepUp::PASSWORD_FIELD . '"'), 'each of the four forms carries the field');

        foreach ([[], [AdminStepUp::PASSWORD_FIELD => 'not-my-password']] as $proof) {
            $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'x'] + $proof)->assertRedirect();
            $this->switchTo($this->kuwait, self::KUWAITI_STAFF, on: false, with: $proof)->assertRedirect();
            $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD', with: $proof)->assertRedirect();
            $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $proof + $this->aNewAccount(country: 'KW', environment: 'live'))->assertRedirect();
        }
        $this->assertSame($before, $this->storedRow($this->kuwait), 'without the password nothing is written');
        $this->assertNull($this->theAccountOf(country: 'KW', environment: 'live'));

        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'Kuwait', AdminStepUp::PASSWORD_FIELD => 'my-own-password'])->assertRedirect();
        $this->assertSame('Kuwait', $this->kuwait->refresh()->label);

        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD', with: [AdminStepUp::PASSWORD_FIELD => 'my-own-password'])->assertRedirect();
        $this->assertSame(5, substr_count($this->openAs(self::KUWAITI_STAFF), 'name="' . AdminStepUp::PASSWORD_FIELD . '"'), 'and so does the one that takes a currency off');
    }

    public function test_every_change_leaves_a_line_that_names_the_market_and_never_the_credential(): void
    {
        $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'KW', environment: 'live'));
        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'Kuwait', 'secrets' => ['secret_key' => self::NEW_SECRET]]);
        $this->switchTo($this->kuwait, self::KUWAITI_STAFF, on: false);
        $this->agree($this->kuwait, self::KUWAITI_STAFF, currency: 'KWD');

        $lines = DB::table('audit_logs')->orderBy('id')->get();
        $this->assertSame(
            ['payment.gateway_account_created', 'payment.gateway_account_updated', 'payment.gateway_account_updated', 'payment.gateway_account_updated'],
            $lines->pluck('action')->all(),
            'one line for each act, and not two',
        );

        foreach ($lines as $line) {
            $this->assertSame('KW', $line->storefront_country);
            $this->assertSame($this->kuwaitiCompany, (int) $line->legal_entity_id);
            $this->assertSame(self::KUWAITI_STAFF, (int) $line->actor_id);
            $this->assertStringContainsString('paymob_accept', (string) $line->context);
        }

        $written = json_encode($lines);
        foreach ([self::NEW_SECRET, self::KUWAITI_SECRET, (string) $this->kuwait->getRawOriginal('credentials'), (string) $this->kuwait->refresh()->getRawOriginal('credentials'), (string) $this->kuwait->webhook_path_token] as $kept) {
            $this->assertStringNotContainsString($kept, $written);
        }
        $this->assertStringContainsString('Kuwait', (string) $lines[1]->after, 'and what did change is there to read');
        $this->assertStringContainsString(self::CONFIRMED['reference'], (string) $lines[3]->after);
    }

    /**
     * The company goes over to another merchant: the page asks whose the typed credentials are, and shows both accounts afterwards.
     *
     * Each account the act changed has a line of its own in the trail, and the person who has to agree to new keys is told whose they are said to be.
     */
    public function test_a_replaced_merchant_keeps_an_account_the_page_shows_and_offers_only_what_it_may_take(): void
    {
        $typed = ['secret_key' => self::NEW_SECRET, 'public_key' => 'public', 'integration_id' => '2222', 'hmac' => 'typed-signing-canary'];
        $this->assertSame(['same', 'another'], $this->answersOffered($this->openAs(self::KUWAITI_STAFF), $this->kuwait));

        $this->change($this->kuwait, self::KUWAITI_STAFF, ['secrets' => $typed, 'merchant' => 'another'])->assertRedirect();

        $new = PaymentGatewayAccount::query()->where('storefront_country', 'KW')->whereKeyNot($this->kuwait->id)->sole();
        $this->assertSame([[false, null], [true, true]], [
            [$this->kuwait->refresh()->status, $this->kuwait->in_use],
            [$new->status, $new->in_use],
        ]);
        $this->assertSame($this->kuwaitiCompany, (int) $new->legal_entity_id);

        $lines = DB::table('audit_logs')->orderBy('id')->get();
        $this->assertSame(['payment.gateway_account_updated', 'payment.gateway_account_created'], $lines->pluck('action')->all());
        foreach ([self::NEW_SECRET, self::KUWAITI_SECRET, 'typed-signing-canary'] as $credential) {
            $this->assertStringNotContainsString($credential, (string) json_encode($lines));
        }

        $page = $this->openAs(self::KUWAITI_STAFF);
        $note = e(translate('another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took'));
        $this->assertSame(1, substr_count($page, $note));
        $this->assertSame(['same'], $this->answersOffered($page, $this->kuwait), 'a replaced account is not replaced again');
        $this->assertSame(['same', 'another'], $this->answersOffered($page, $new));
        $this->assertStringNotContainsString(self::PAGE . '/' . $this->kuwait->id . '/status"', $page, 'nor is it turned on');
        $this->assertStringContainsString(self::PAGE . '/' . $new->id . '/status"', $page);

        DB::table('payment_gateway_accounts')->where('id', $this->kuwait->id)->update(['credentials' => null]);
        $this->assertSame(['same'], $this->answersOffered($this->openAs(self::KUWAITI_STAFF), $this->kuwait), 'it takes none without an answer, so it always asks');

        $this->artisan('gcc:payment-account:list')->expectsOutputToContain('no, merchant replaced')->assertSuccessful()->run();
    }

    /** The form sends the name of the account it shows with every save, and that one is the old merchant's. A name the employee typed is the new one's. */
    public function test_the_account_of_another_merchant_is_called_what_the_employee_typed_for_it_and_never_what_the_old_one_is(): void
    {
        $typed = ['secret_key' => self::NEW_SECRET, 'public_key' => 'public', 'integration_id' => '2222', 'hmac' => 'signing'];
        $names = static fn (): array => PaymentGatewayAccount::query()->where('storefront_country', 'KW')->orderBy('id')->pluck('label')->all();
        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'KNET - merchant A'])->assertRedirect();

        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => ' KNET - merchant A ', 'secrets' => $typed, 'merchant' => 'another'])->assertRedirect();
        $this->assertSame(['KNET - merchant A', null], $names());

        $second = PaymentGatewayAccount::query()->where('storefront_country', 'KW')->latest('id')->first();
        $this->change($second, self::KUWAITI_STAFF, ['label' => 'KNET - merchant C', 'secrets' => ['secret_key' => 'third'] + $typed, 'merchant' => 'another'])->assertRedirect();
        $this->assertSame(['KNET - merchant A', null, 'KNET - merchant C'], $names());
    }

    public function test_the_person_who_agrees_to_new_keys_reads_whose_they_are_said_to_be(): void
    {
        $request = Request::create(self::PAGE . "/{$this->kuwait->id}", 'PUT', ['secrets' => ['secret_key' => self::NEW_SECRET], 'merchant' => 'another']);
        $request->setRouteResolver(static fn (): RoutingRoute => Route::getRoutes()->match($request));

        $facts = (string) json_encode(app(PanelChange::class)->of(request: $request, action: GuardedAction::CredentialChange)->facts);

        $this->assertStringContainsString('"merchant":"another"', $facts);
        $this->assertStringNotContainsString(self::NEW_SECRET, $facts);
    }

    /** With the trail made obligatory, a change nobody could trace is a change that did not happen. */
    public function test_a_change_whose_line_cannot_be_written_is_taken_back_where_the_line_is_obligatory(): void
    {
        config(['gcc.staff.sensitive_actions.recorded' => true]);
        Schema::drop('audit_logs');
        AuditLogger::forget();

        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'x'])->assertServerError();

        $this->assertNotSame('x', $this->kuwait->refresh()->label);
    }

    /* --------------------------------------------------------------------------------- dormancy */

    /** As it ships: the page says that accounts per company are off, lists none, takes none, and no page of the panel links to it. */
    public function test_while_accounts_per_company_are_off_the_page_says_so_and_writes_nothing(): void
    {
        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        $this->forgetWhatWasRemembered();
        $before = $this->storedRow($this->kuwait);

        foreach ([self::KUWAITI_STAFF, self::UNRESTRICTED_STAFF] as $adminId) {
            $page = $this->openAs($adminId);
            $this->assertStringContainsString(e(translate('gateway_accounts_of_the_companies_are_switched_off')), $page);
            $this->assertStringNotContainsString('<form', $page);
            $this->assertStringNotContainsString('Trading Co.', $page);
        }

        $this->change($this->kuwait, self::UNRESTRICTED_STAFF, ['label' => 'x'])->assertNotFound();
        $this->switchTo($this->kuwait, self::UNRESTRICTED_STAFF, on: false)->assertNotFound();
        $this->actAs(self::UNRESTRICTED_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'AE', environment: 'live'))->assertRedirect();
        $this->assertToastSays(translate('gateway_accounts_of_the_companies_are_switched_off'));

        $this->assertSame($before, $this->storedRow($this->kuwait));
        $this->assertSame(2, PaymentGatewayAccount::query()->count());
        $this->assertNull(app(GatewayAccountRegistry::class)->forStorefront(country: 'KW', gateway: self::PAYMOB, environment: 'test'), 'and checkout is offered none');
    }

    /** Both ways in: the tab of the payment pages and the side menu, as an employee with the third-party setup and nothing else sees them. */
    public function test_the_page_is_linked_only_while_accounts_per_company_are_on(): void
    {
        $link = 'href="' . route('admin.third-party.payment-method.accounts.index') . '"';
        $menus = ['admin-views.third-party._third-party-payment-method-menu', 'layouts.admin.partials.v2._side-bar'];
        $this->actAs(self::KUWAITI_STAFF);

        foreach ($menus as $menu) {
            $this->assertStringContainsString($link, view($menu)->render(), $menu);
        }

        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        foreach ($menus as $menu) {
            $this->assertStringNotContainsString($link, view($menu)->render(), $menu);
        }
    }

    public function test_before_its_table_is_there_the_page_says_that_it_is_not_installed(): void
    {
        Schema::drop('payment_gateway_accounts');
        $this->forgetWhatWasRemembered();

        $this->assertStringContainsString(e(translate('the_gateway_accounts_of_the_companies_are_not_installed_yet')), $this->openAs(self::KUWAITI_STAFF));
        $this->actAs(self::KUWAITI_STAFF)->post(self::PAGE, $this->aNewAccount(country: 'KW', environment: 'live'))->assertRedirect();
        $this->assertToastSays(translate('the_gateway_accounts_of_the_companies_are_not_installed_yet'));
        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'x'])->assertNotFound();
    }

    public function test_the_demo_shop_changes_no_account(): void
    {
        config(['app.mode' => 'demo']);

        $this->change($this->kuwait, self::KUWAITI_STAFF, ['label' => 'x'])->assertRedirect();
        $this->switchTo($this->kuwait, self::KUWAITI_STAFF, on: false)->assertRedirect();

        $this->assertNotSame('x', $this->kuwait->refresh()->label);
        $this->assertTrue($this->kuwait->status);
    }

    /* ------------------------------------------------------------------------------------ helpers */

    /** @return array<string, mixed> */
    private function aNewAccount(string $country, string $environment): array
    {
        return ['country' => $country, 'gateway' => self::PAYMOB, 'environment' => $environment, 'label' => 'New', 'secrets' => ['secret_key' => self::NEW_SECRET]];
    }

    private function actAs(int $adminId): static
    {
        $this->forgetWhatWasRemembered();

        return $this->signInAsStaff(adminId: $adminId);
    }

    private function openAs(int $adminId): string
    {
        return (string) $this->actAs($adminId)->get(self::PAGE)->assertOk()->getContent();
    }

    /** @param array<string, mixed> $fields */
    private function change(PaymentGatewayAccount $account, int $adminId, array $fields): TestResponse
    {
        return $this->actAs($adminId)->put(self::PAGE . '/' . $account->id, $fields);
    }

    /** @param array<string, mixed> $with */
    private function switchTo(PaymentGatewayAccount $account, int $adminId, bool $on, array $with = []): TestResponse
    {
        return $this->actAs($adminId)->put(self::PAGE . '/' . $account->id . '/status', ['status' => $on ? 1 : 0] + $with);
    }

    /**
     * @param array<string, mixed> $with
     *
     * @return array<string, mixed>
     */
    private function whatWasConfirmed(string $currency, array $with = []): array
    {
        return $with + ['status' => 1, 'currency' => $currency] + self::CONFIRMED;
    }

    /** @param array<string, mixed> $with */
    private function agree(PaymentGatewayAccount $account, int $adminId, string $currency, array $with = []): TestResponse
    {
        return $this->actAs($adminId)->put(self::PAGE . '/' . $account->id . '/agreement', $this->whatWasConfirmed(currency: $currency, with: $with));
    }

    private function takeOffRecord(PaymentGatewayAccount $account, int $adminId, string $currency): TestResponse
    {
        return $this->actAs($adminId)->put(self::PAGE . '/' . $account->id . '/agreement', ['status' => 0, 'currency' => $currency]);
    }

    /** @return array<string, array<string, ?string>> */
    private function agreedBy(PaymentGatewayAccount $account): array
    {
        return $account->refresh()->agreed_currencies;
    }

    private function aPayLaterAccountOf(string $country, bool $switchedOn = false): PaymentGatewayAccount
    {
        return $this->anAccountFor(
            country: $country,
            secrets: ['secret_key' => 'sk', 'merchant_id' => 'shop', 'webhook_secret' => 'tells-us'],
            gateway: 'tabby',
            active: $switchedOn,
            company: $country === 'SA' ? $this->saudiCompany : $this->kuwaitiCompany,
        );
    }

    /**
     * @param array<string, mixed> $typed
     *
     * @return array<string, mixed> what the person who decides reads of it
     */
    private function factsOf(array $typed): array
    {
        $request = Request::create(self::PAGE . "/{$this->kuwait->id}/agreement", 'PUT', $typed);
        $request->setRouteResolver(static fn (): RoutingRoute => Route::getRoutes()->match($request));

        return app(PanelChange::class)->of(request: $request, action: GuardedAction::CredentialChange)->facts['shown'];
    }

    /** Everything the page draws of one account, from its first form to the first of the next one. */
    private function cardOf(string $page, PaymentGatewayAccount $account): string
    {
        preg_match('#' . preg_quote(self::PAGE, '#') . '/' . $account->id . '".*?(?=' . preg_quote(self::PAGE, '#') . '/\d+"|\z)#s', $page, $card);

        return $card[0] ?? '';
    }

    private function agreementsOn(string $page, PaymentGatewayAccount $account): string
    {
        return (string) strstr($this->cardOf($page, $account), e(translate('what_the_provider_confirmed_for_this_account')));
    }

    private function installTheCurrencies(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 8);
            $table->boolean('status')->default(true);
        });

        foreach (['USD' => true, 'SAR' => true, 'EGP' => false, 'AED' => true] as $code => $isActive) {
            DB::table('currencies')->insert(['code' => $code, 'status' => $isActive]);
        }
    }

    /** @return list<int> the accounts the page has a form for, in the order it shows them */
    private function accountsShownTo(int $adminId): array
    {
        preg_match_all('#' . preg_quote(self::PAGE, '#') . '/(\d+)"#', $this->openAs($adminId), $found);

        return array_map('intval', $found[1]);
    }

    /** @return list<string> */
    private function countriesOffered(string $page): array
    {
        preg_match('#<select[^>]*name="country".*?</select>#s', $page, $select);
        preg_match_all('#<option value="([A-Z]{2})"#', $select[0] ?? '', $found);

        return $found[1];
    }

    /** @return list<string> the credentials the form of this account says it holds, by the name of the field */
    private function credentialsSaidToBeSaved(string $page, PaymentGatewayAccount $account): array
    {
        preg_match('#accounts/' . $account->id . '".*?</form>#s', $page, $form);
        preg_match_all('#<label for="gateway-account-' . $account->id . '-([a-z_]+)">[^<]*</label>\s*<span class="k-badge k-badge--success">#', $form[0] ?? '', $found);
        $names = $found[1];
        sort($names);

        return $names;
    }

    /** @return list<string> what the form of this account lets the employee say of whose the new credentials are, none of it chosen beforehand */
    private function answersOffered(string $page, PaymentGatewayAccount $account): array
    {
        preg_match('#accounts/' . $account->id . '".*?</form>#s', $page, $form);
        preg_match_all('#<input type="radio" name="merchant" value="([a-z]+)" id="[^"]*">#', $form[0] ?? '', $found);

        return $found[1];
    }

    private function theAccountOf(string $country, string $environment): ?PaymentGatewayAccount
    {
        return PaymentGatewayAccount::query()->where(['storefront_country' => $country, 'gateway' => self::PAYMOB, 'environment' => $environment])->first();
    }

    /** @return array<string, mixed> */
    private function storedRow(PaymentGatewayAccount $account): array
    {
        return (array) DB::table('payment_gateway_accounts')->where('id', $account->id)->first();
    }

    private function giveThePasswordTo(int $adminId, string $password): void
    {
        Schema::table('admins', static fn ($table) => $table->string('password')->nullable());
        DB::table('admins')->where('id', $adminId)->update(['password' => Hash::make($password)]);
    }

    private function assertToastSays(string $sentence): void
    {
        $this->assertStringContainsString(
            trim(json_encode($sentence, JSON_UNESCAPED_UNICODE), '"'),
            json_encode(session()->all(), JSON_UNESCAPED_UNICODE),
        );
    }
}
