<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\AuditLog;
use App\Models\PaymentSettingsDraft;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Staff\DoorsOfTheRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\OpensThePaymentPages;
use Tests\TestCase;

class ThePagesOfTheGatewaysTest extends TestCase
{
    use OpensThePaymentPages;

    private const PAGES = '/admin/payments/gateways';

    private const OLD_PAGE_ONLY = 32;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheShop();
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_the_list_tells_the_place_in_every_market_and_finds_by_any_of_the_questions(): void
    {
        $all = $this->page('');
        $this->assertStringContainsString('حساب الخليج', $all);
        $this->assertMatchesRegularExpression('~AE.*?<b class="k-num">2</b>.*?SA.*?<b class="k-num">3</b>.*?KW.*?<b class="k-num">1</b>~s', $this->shelfOf(gateway: 'ziina', html: $all));

        foreach (['?market=KW' => ['ziina'], '?currency=SAR' => ['stripe', 'ziina'], '?search=حساب السعودية' => ['stripe'], '?state=not_connected' => ['hyper_pay'], '?search=nothing-of-the-kind' => []] as $question => $expected) {
            $found = array_diff($this->shelves($this->page($question)), ['cash_on_delivery']);
            sort($found);
            $this->assertSame($expected, array_values($found), $question);
        }
    }

    public function test_no_page_shows_a_key_and_a_form_asks_only_for_what_its_provider_wants(): void
    {
        foreach (['', '/ziina?section=accounts', '/ziina?section=review', '/preview', '/draft', '/history'] as $page) {
            $this->assertStringNotContainsString('the-secret-of-ziina', $this->get(self::PAGES . $page)->assertOk()->getContent());
        }

        $ziina = $this->page('/ziina?section=accounts');
        $this->assertStringContainsString('name="keys[access_token]"', $ziina);
        $this->assertStringNotContainsString('name="keys[secret_key]"', $ziina);
        $this->assertStringNotContainsString('name="keys[access_token]"', $this->page('/paymob_accept?section=accounts'));
    }

    public function test_a_section_is_kept_in_the_draft_and_published_after_it_was_looked_at(): void
    {
        $this->post(self::PAGES . '/ziina/currencies', ['rows' => ['1|KW|3|KWD' => ['on' => '1', 'min' => '0.250', 'max' => '399.500', 'from' => '', 'until' => '', 'priority' => '10']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->settings->inForce()->version);

        $draft = $this->page('/draft');
        $this->assertStringContainsString('<del>400.5</del>', $draft);
        $this->assertStringContainsString('<ins>399.5</ins>', $draft);
        preg_match('~name="seen" value="([^"]+)"~', $draft, $seen);

        $this->post(self::PAGES . '/draft/publish', ['seen' => $seen[1], 'words' => 'less'])->assertRedirect();
        $this->assertSame([2, '399.5'], [$this->settings->inForce()->version, $this->settings->inForce()->content->assignments['1|KW|3|KWD']['max']]);

        $this->post(self::PAGES . '/draft/publish', ['seen' => $seen[1]])->assertRedirect();
        $this->assertSame(2, $this->settings->inForce()->version, 'pressed twice, published once');
    }

    public function test_an_amount_the_currency_does_not_know_is_refused(): void
    {
        $row = ['on' => '1', 'min' => '', 'max' => '', 'priority' => '10'];
        $this->post(self::PAGES . '/ziina/currencies', ['rows' => ['1|AE|1|AED' => ['min' => '1.005'] + $row]])->assertSessionHasErrors();
        $this->post(self::PAGES . '/ziina/currencies', ['rows' => ['1|KW|3|KWD' => ['min' => '9', 'max' => '3'] + $row]])->assertSessionHasErrors();
        $this->assertSame(0, PaymentSettingsDraft::query()->count());

        $this->post(self::PAGES . '/ziina/currencies', ['rows' => ['1|KW|3|KWD' => ['min' => '1.250'] + $row]])->assertSessionHasNoErrors();
        $this->assertSame(1, PaymentSettingsDraft::query()->count());
    }

    public function test_an_employee_of_one_market_sees_it_and_changes_nothing_another_market_shares(): void
    {
        $this->signInAsStaff(adminId: self::NOUR);

        $accounts = $this->page('/ziina?section=accounts');
        $this->assertStringNotContainsString('id="account-1-access_token"', $accounts, 'the account serves the Emirates and Saudi Arabia too');
        $this->assertStringNotContainsString('accounts/1/stop"', $accounts);
        $this->assertSame([], preg_grep('~حساب السعودية|حساب الإمارات~', [$this->page(''), $this->page('/preview')]));

        $this->post(self::PAGES . '/accounts/1', ['label' => 'mine', 'keys' => ['access_token' => 'mine']])->assertForbidden();
        $this->post(self::PAGES . '/accounts/1/stop', ['version' => 1, 'even_without_a_way' => '1']);
        $this->post(self::PAGES . '/ziina/accounts', ['rows' => [1 => '0']]);
        $this->post(self::PAGES . '/ziina/order', ['rows' => ['AE' => '9']]);
        $this->assertSame([1, 0], [$this->settings->inForce()->version, PaymentSettingsDraft::query()->count()]);
        $this->assertSame('the-secret-of-ziina', $this->accounts->secrets[1]['access_token']);

        $this->post(self::PAGES . '/ziina/order', ['rows' => ['KW' => '3']])->assertSessionHasNoErrors();
        $this->assertSame(1, PaymentSettingsDraft::query()->count(), 'the order of their own market is theirs');
    }

    #[DataProvider('whatEachWriteAsksFor')]
    public function test_every_write_asks_for_its_own_permission(string $address, array $sent, array $asks): void
    {
        foreach (array_keys(May::all()) as $place => $permission) {
            if (in_array($permission, $asks, true)) {
                continue;
            }
            $this->insertStaffEmployee(id: 900 + $place, modules: [$permission]);
            $this->signInAsStaff(adminId: 900 + $place);
            $this->post(self::PAGES . $address, $sent);
            $this->assertSame([1, 0], [$this->settings->inForce()->version, PaymentSettingsDraft::query()->count()], "$address with $permission");
            $this->assertSame([3, 'the-secret-of-ziina'], [count($this->accounts->cards), $this->accounts->secrets[1]['access_token']], "$address with $permission");
        }
    }

    public static function whatEachWriteAsksFor(): array
    {
        $order = [May::ORDER_AND_SWITCH];

        return [
            'an account' => ['/accounts', ['gateway' => 'ziina', 'label' => 'x', 'market' => 'AE', 'environment' => 'test', 'region' => 'mandate', 'keys' => ['access_token' => 'x']], [May::CHANGE_KEYS]],
            'its keys' => ['/accounts/1', ['label' => 'x', 'keys' => ['access_token' => 'x']], [May::CHANGE_KEYS]],
            'a stop' => ['/accounts/1/stop', ['version' => 1, 'even_without_a_way' => '1'], $order],
            'the order' => ['/places', ['market' => 'AE', 'rows' => ['ziina' => ['position' => '9']]], $order],
            'a copy' => ['/copy', ['from' => 'AE', 'to' => 'SA'], $order],
            'the markets' => ['/ziina/markets', ['rows' => [1 => ['AE']]], [May::APPROVE_LINKS]],
            'the names' => ['/ziina/running', ['rows' => ['AE' => ['name_en' => 'x']]], $order],
        ];
    }

    public function test_whoever_only_sets_up_other_services_finds_everything_as_it_was(): void
    {
        $this->insertStaffEmployee(id: self::OLD_PAGE_ONLY, modules: ['3rd_party_setup']);
        $this->signInAsStaff(adminId: self::OLD_PAGE_ONLY);

        $this->get(self::PAGES);
        $this->assertStringNotContainsString('payments/gateways', view('admin-views.third-party._third-party-payment-method-menu')->render());
        $this->post(self::PAGES . '/switch', ['on' => '0']);
        $this->assertSame('1', DB::table('business_settings')->where('type', 'payment_gateways_panel')->value('value'));
    }

    public function test_switched_off_nothing_is_asked_written_or_shown(): void
    {
        $this->turnThePanel(on: false);
        $this->settings->askedAbout = [];

        $off = $this->page('');
        $this->assertStringNotContainsString('حساب الخليج', $off);
        foreach (['/ziina', '/places', '/preview', '/draft', '/history', '/copy', '/accounts/1/stop'] as $page) {
            $this->get(self::PAGES . $page)->assertRedirect(route('admin.payments.gateways.index'));
        }
        foreach (['/ziina/accounts' => ['rows' => [1 => '0']], '/accounts/1/stop' => ['version' => 1], '/draft/publish' => ['seen' => 'x']] as $address => $sent) {
            $this->post(self::PAGES . $address, $sent)->assertRedirect(route('admin.payments.gateways.index'));
        }

        $this->assertSame([[], 1, 0], [$this->settings->askedAbout, $this->settings->inForce()->version, PaymentSettingsDraft::query()->count()]);
        $this->assertSame(0, DB::table('payment_account_checks')->count());
        $this->assertStringNotContainsString('data-item="payment-gateways"', $this->get(self::PAGES)->getContent());
    }

    public function test_a_shop_of_one_market_is_asked_for_none(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $this->app->forgetScopedInstances();

        foreach (['', '/places', '/preview', '/ziina?section=accounts'] as $page) {
            $html = $this->page($page);
            $this->assertStringNotContainsString('<select class="form-select" id="gateways-market"', $html, $page);
            $this->assertStringNotContainsString('id="preview-market"', $html, $page);
            $this->assertStringNotContainsString('id="new-market"', $html, $page);
            $this->assertStringNotContainsString('k-pay-markets', $html, $page);
            $this->assertStringNotContainsString(self::PAGES . '/copy', $html, $page);
        }
    }

    public function test_the_preview_shows_the_customers_list_and_why_each_other_is_left_out_and_calls_nobody(): void
    {
        Http::fake();
        $this->settings->byHand = ['cash_on_delivery' => PaymentMethodKind::CASH_ON_DELIVERY];

        $kuwait = $this->page('/preview?market=KW&amount=75.500');
        $this->assertSame(1, preg_match('~الدفع بالبطاقة|Ziina~u', $kuwait));
        $this->assertSame(2, substr_count($kuwait, 'class="k-counter__way'));
        $this->assertStringContainsString(translate('why_left_out_no_assignment'), $kuwait);
        $this->assertStringContainsString(translate('not_known'), $kuwait);
        $this->assertStringContainsString(translate('why_left_out_amount_above'), $this->page('/preview?market=KW&amount=400.501'));
        Http::assertNothingSent();
    }

    public function test_a_stop_takes_the_account_from_one_market_or_from_all_of_them_and_says_when_it_was_the_last(): void
    {
        $this->assertStringContainsString(translate('this_takes_the_last_way_to_pay_away'), $this->page('/accounts/1/stop?market=KW'));
        $this->post(self::PAGES . '/accounts/1/stop', ['market' => 'KW', 'version' => 1]);
        $this->assertSame(1, $this->settings->inForce()->version, 'nobody said that they know');

        $this->post(self::PAGES . '/accounts/1/stop', ['market' => 'KW', 'version' => 1, 'even_without_a_way' => '1'])->assertSessionHasNoErrors();
        $ties = $this->settings->inForce()->content->assignments;
        $this->assertSame([false, true, true], [$ties['1|KW|3|KWD']['on'], $ties['1|AE|1|AED']['on'], $ties['1|SA|2|SAR']['on']]);

        $this->post(self::PAGES . '/accounts/1/stop', ['version' => 2, 'even_without_a_way' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($this->settings->inForce()->content->accounts[1]['on']);
    }

    public function test_the_order_of_one_market_is_written_by_number_and_leaves_the_others(): void
    {
        $this->post(self::PAGES . '/places', ['market' => 'AE', 'default' => 'ziina', 'rows' => ['ziina' => ['position' => '1', 'on' => ''], 'paymob_accept' => ['position' => '2', 'on' => ''], 'cash_on_delivery' => ['position' => '3', 'on' => '0']]])->assertSessionHasNoErrors();

        $offers = app(SettingsDesk::class)->draft()->content->offers;
        $this->assertSame([1, 2, false], [$offers['ziina|AE|*|*']['position'], $offers['paymob_accept|AE|*|*']['position'], $offers['cash_on_delivery|AE|*|*']['on']]);
        $this->assertSame([3, 1], [$offers['ziina|SA|*|*']['position'], $offers['ziina|KW|*|*']['position']]);
        $this->assertStringContainsString(translate('this_rule_says_more_and_wins'), $this->page('/places?market=AE'));
    }

    public function test_somebody_who_published_meanwhile_is_told_of_on_every_page(): void
    {
        $desk = app(SettingsDesk::class);
        $desk->write(static fn (SettingsContent $content): SettingsContent => $content->with(section: 'assignments', key: '1|AE|1|AED', row: ['max' => '4000']));
        $seen = $desk->draft()->fingerprint();
        $this->settings->publish(content: $this->settings->inForce()->content->with(section: 'assignments', key: '3|SA|2|SAR', row: ['min' => '7']), basedOn: 1, adminId: 1);

        $this->assertStringContainsString(translate('somebody_else_published_since_you_began'), $this->page(''));
        $this->post(self::PAGES . '/draft/publish', ['seen' => $seen]);
        $this->assertSame(2, $this->settings->inForce()->version);

        $this->post(self::PAGES . '/draft/bring-over')->assertSessionHasNoErrors();
        $this->post(self::PAGES . '/draft/publish', ['seen' => $desk->draft()->fingerprint()]);
        $this->assertSame(['4000', '7'], [$this->settings->inForce()->content->assignments['1|AE|1|AED']['max'], $this->settings->inForce()->content->assignments['3|SA|2|SAR']['min']]);
    }

    public function test_what_was_done_to_an_account_is_kept_without_a_key_in_it(): void
    {
        $this->post(self::PAGES . '/accounts/1', ['label' => 'حساب الخليج', 'keys' => ['access_token' => 'a-new-secret']])->assertSessionHasNoErrors();
        $this->assertSame('a-new-secret', $this->accounts->secrets[1]['access_token']);
        $this->post(self::PAGES . '/accounts/1/check')->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('payment_account_checks')->count());
        $this->assertStringNotContainsString('a-new-secret', json_encode([DB::table('payment_account_checks')->get(), DB::table('payment_settings_drafts')->get()]));
    }

    public function test_a_version_whose_line_in_the_audit_cannot_be_written_is_not_put_in_force(): void
    {
        $this->post(self::PAGES . '/places', ['market' => 'AE', 'rows' => ['ziina' => ['position' => '9']]]);
        preg_match('~name="seen" value="([^"]+)"~', $this->page('/draft'), $seen);
        $table = (new AuditLog())->getTable();
        Schema::rename($table, $table . '_away');

        $this->post(self::PAGES . '/draft/publish', ['seen' => $seen[1]]);

        $this->assertSame(1, $this->settings->inForce()->version);
        $this->assertSame(1, PaymentSettingsDraft::query()->count(), 'what was written is not lost');

        Schema::rename($table . '_away', $table);
        $this->post(self::PAGES . '/draft/publish', ['seen' => $seen[1]]);
        $this->assertSame([2, 0], [$this->settings->inForce()->version, PaymentSettingsDraft::query()->count()]);
    }

    public function test_keys_and_publishing_ask_for_the_password_and_a_stop_never_waits(): void
    {
        $asks = static fn (string $name): array => array_values(array_intersect(['admin_step_up', 'second_approver:credential_change'], Route::getRoutes()->getByName('admin.payments.gateways.' . $name)->gatherMiddleware()));

        $this->assertSame(['admin_step_up', 'second_approver:credential_change'], $asks('accounts.store'));
        $this->assertSame(['admin_step_up', 'second_approver:credential_change'], $asks('accounts.update'));
        $this->assertSame(['admin_step_up'], $asks('draft.publish'));
        foreach (['accounts.confirm', 'papers.approve', 'move.do', 'move.back'] as $decision) {
            $this->assertSame(['admin_step_up'], $asks($decision), $decision);
            $this->assertContains('module:' . May::APPROVE_LINKS, Route::getRoutes()->getByName("admin.payments.gateways.$decision")->gatherMiddleware(), $decision);
        }
        $this->assertSame([], $asks('papers.revoke'), 'a paper is taken back at once');
        $this->assertSame([], $asks('accounts.stop'));
    }

    public function test_the_form_of_a_role_asks_about_paying_once_it_is_on(): void
    {
        $this->assertTrue(DoorsOfTheRoles::isAskedAbout(room: 'payments'));
        $this->post(self::PAGES . '/switch', ['on' => '0']);
        $this->assertFalse(DoorsOfTheRoles::isAskedAbout(room: 'payments'));
    }

    private function page(string $address): string
    {
        return $this->inside($this->get(self::PAGES . $address)->assertOk()->getContent());
    }

    /** @return list<string> */
    private function shelves(string $html): array
    {
        preg_match_all('~<h2><a href="[^"]*/gateways/([a-z_]+)"~', $html, $found);

        return $found[1];
    }

    private function shelfOf(string $gateway, string $html): string
    {
        $shelf = collect(preg_split('~<li class="k-paygate ~', $html))->first(static fn (string $part): bool => str_contains($part, "/gateways/$gateway\""));

        return str_replace(['ae.svg', 'sa.svg', 'kw.svg'], ['AE', 'SA', 'KW'], (string) $shelf);
    }
}
