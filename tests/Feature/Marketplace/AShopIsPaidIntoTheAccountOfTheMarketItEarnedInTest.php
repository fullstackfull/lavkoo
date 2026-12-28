<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\Marketplace\PayoutController as AdminPayoutController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\LegalEntity;
use App\Models\Seller;
use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Services\Marketplace\AccountsPerMarket;
use App\Services\Marketplace\PayoutDestinations;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerVerificationService;
use App\Services\Marketplace\VendorLedger;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerApiWorld;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\TestCase;

/**
 * The money of one country's company is sent to the shop's account of that country, and whoever answers for one country looks after that account and no
 * other (K-V2, k:451). Through the real routes of the seller app and of the browser panel.
 */
class AShopIsPaidIntoTheAccountOfTheMarketItEarnedInTest extends TestCase
{
    use BuildsSellerApiWorld;
    use BuildsSellerLedgerWorld;

    private const MIGRATION = 'migrations/2027_03_15_100000_let_a_shops_accounts_and_papers_name_their_market.php';

    private const PAYOUTS = 'seller-center/payouts';

    /** Each country's company pays through a bank of its own, so an account names the way of its country. */
    private const SAUDI_BANK = 1;

    private const KUWAITI_BANK = 2;

    private const PAPERS = 'seller-center/verification';

    private const REFUSED_FOR_THE_WHOLE_SHOP = 'market_scope';

    private int $saudi;

    private int $kuwaiti;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fakeExcept([CacheFlushed::class]);
        $this->buildSellerApiWorld();
        $this->createTheShopsTables();
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.legal_entities.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.ledgers.keyed_by_entity_and_currency' => true,
            SellerMarketScope::SWITCH => true,
            AccountsPerMarket::SWITCH => true,
        ]);
        $this->saudi = $this->companyOf('SA', 'SAR');
        $this->kuwaiti = $this->companyOf('KW', 'KWD');
        app(LegalEntityRegistry::class)->flush();
        Cache::flush();

        session(['setup_guide_requirements_for_vendor_' . self::SELLER => ['payment_information' => true]]);
        $this->withoutMiddleware([
            SellerMiddleware::class, SellerStaffAccessMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class,
            MaintenanceModeMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    public function test_each_payout_says_the_account_of_the_market_it_was_earned_in(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('General', 'G-1');
        $this->save('Kuwait', 'KW-1', 'KW');
        $this->assertSame(['KW'], $this->changesOfAccount(), 'the dinars went to the general account until now');
        $this->theWaitIsOver();

        $this->assertSame('KW-1', $this->draw(5, 'KWD-' . $this->kuwaiti)->method_details['iban']);
        $riyals = $this->draw(5, 'SAR-' . $this->saudi);
        $this->assertSame(['SA', 'G-1'], [$riyals->country, $riyals->method_details['iban']], 'a market with no account of its own is paid into the general one');

        $this->save('Riyadh', 'SA-1', 'SA');
        $this->theWaitIsOver();
        $this->assertSame('SA-1', $this->draw(5, 'SAR-' . $this->saudi)->method_details['iban']);
        $this->assertSame('KW-1', VendorPayoutRequest::query()->where('country', 'KW')->sole()->method_details['iban']);
    }

    /** The older bank details of the shop's own record are the general account of a shop that never saved another. */
    public function test_a_shop_that_saved_no_account_is_paid_into_the_one_on_its_record(): void
    {
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        DB::table('sellers')->where('id', self::SELLER)->update(['bank_name' => 'Riyad Bank', 'account_no' => 'R-77']);

        $this->assertSame(['bank_name' => 'Riyad Bank', 'account_no' => 'R-77'], $this->draw(5)->method_details);
    }

    public function test_a_change_of_one_markets_account_holds_up_that_market_alone(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('Riyadh', 'SA-1', 'SA');
        $this->save('Kuwait', 'KW-1', 'KW');
        $this->assertSame([], $this->changesOfAccount(), 'a first account sends no money anywhere new');

        $this->change('Kuwait', 'KW-2');

        $this->assertSame(['KW'], $this->changesOfAccount());
        $this->sellerApi('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'KWD-' . $this->kuwaiti])->assertForbidden();
        $this->assertSame('SA-1', $this->draw(5, 'SAR-' . $this->saudi)->method_details['iban']);
        $this->sellerApi('GET', self::PAYOUTS)->assertOk()
            ->assertJsonPath('in_cooling_period', false)
            ->assertJsonPath('accounts.*.in_cooling_period', [true, false]);
    }

    /** A payout and a change of account wait for each other, so what the payout read before it waited is read again. */
    public function test_an_account_changed_while_a_payout_waits_for_its_turn_holds_that_payout_up(): void
    {
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('Kuwait', 'KW-1', 'KW');
        $changed = false;
        DB::listen(function (QueryExecuted $query) use (&$changed): void {
            if (!$changed && DB::transactionLevel() > 0 && preg_match('/^select [`"]id[`"] from [`"]sellers[`"]/', $query->sql) === 1) {
                $changed = true;
                app(PayoutService::class)->recordBankChange(sellerId: self::SELLER, previous: ['iban' => 'KW-1'], current: ['iban' => 'KW-2'], country: 'KW');
            }
        });

        $answer = app(PayoutService::class)->requestPayout(sellerId: self::SELLER, amount: 5);

        $this->assertTrue($changed, 'the payout never waited for its turn');
        $this->assertSame(['ok' => false, 'reason' => 'bank_details_recently_changed_payouts_are_temporarily_paused'], $answer);
        $this->assertSame(0, VendorPayoutRequest::query()->count());
    }

    /** @return iterable<string, array{string}> */
    public static function acts(): iterable
    {
        yield 'another account is made the one in use' => ['default'];
        yield 'the one in use is switched off' => ['status'];
        yield 'the one in use is deleted' => ['delete'];
        yield 'the one in use is given to another market' => ['moved'];
    }

    #[DataProvider('acts')]
    public function test_every_act_that_sends_a_markets_money_elsewhere_is_a_change_of_its_account(string $act): void
    {
        $this->save('General', 'G-1');
        $this->save('Kuwait', 'KW-1', 'KW');
        $this->theWaitIsOver();
        $this->save('Kuwait two', 'KW-2', 'KW');
        $this->assertSame([], $this->changesOfAccount(), 'an account nobody uses yet changes nothing');

        match ($act) {
            'default' => $this->sellerApi('POST', 'payment-information/default', ['id' => $this->numberOf('Kuwait two')])->assertOk(),
            'status' => $this->sellerApi('POST', 'payment-information/status', ['id' => $this->numberOf('Kuwait'), 'status' => 0])->assertOk(),
            'delete' => $this->sellerApi('GET', 'payment-information/delete?id=' . $this->numberOf('Kuwait'))->assertOk(),
            'moved' => $this->change('Kuwait', 'KW-1', ['market' => 'SA']),
        };

        $this->assertContains('KW', $this->changesOfAccount());
        $this->assertSame($act === 'default' ? 'KW-2' : 'G-1', app(PayoutDestinations::class)->of(sellerId: self::SELLER, country: 'KW')['iban']);
        $this->assertSame('G-1', app(PayoutDestinations::class)->of(sellerId: self::SELLER, country: null)['iban'], 'the general one is where it was');
    }

    /** The account that names no market pays every market that has none of its own, so its change holds up each. */
    public function test_a_change_of_the_general_account_holds_up_every_market(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('General', 'G-1');
        $this->change('General', 'G-2');

        $this->assertSame([null], $this->changesOfAccount());

        foreach (['SAR-' . $this->saudi, 'KWD-' . $this->kuwaiti] as $balance) {
            $this->sellerApi('POST', self::PAYOUTS, ['amount' => 5, 'account' => $balance])->assertForbidden();
        }
        $this->sellerApi('GET', self::PAYOUTS)->assertJsonPath('in_cooling_period', true);
    }

    public function test_one_account_of_each_market_is_in_use(): void
    {
        $this->save('General', 'G-1');
        $this->save('Kuwait', 'KW-1', 'KW');
        $this->save('Kuwait two', 'KW-2', 'KW');
        $this->sellerApi('POST', 'payment-information/default', ['id' => $this->numberOf('Kuwait two')])->assertOk();

        $this->assertSame(['General', 'Kuwait two'], DB::table(AccountsPerMarket::ACCOUNTS)->where('is_default', 1)->orderBy('id')->pluck('method_name')->all());
    }

    /** @return iterable<string, array{string}> */
    public static function surfaces(): iterable
    {
        yield 'the seller app' => ['app'];
        yield 'the browser' => ['panel'];
    }

    #[DataProvider('surfaces')]
    public function test_the_owner_of_a_one_market_shop_looks_after_the_account_that_names_it_and_no_other(string $surface): void
    {
        $this->save('General', 'G-1');
        $this->save('Riyadh', 'SA-1', 'SA');
        $this->grant('KW');

        $this->saveOn($surface, 'Kuwait', 'KW-1', ['market' => 'KW'])->assertOk()->assertJsonMissingPath('errors');
        $this->assertSame('KW', DB::table(AccountsPerMarket::ACCOUNTS)->where('method_name', 'Kuwait')->value('country'));
        $this->theWaitIsOver();

        $this->assertRefused($this->saveOn($surface, 'Theirs', 'X-1', ['market' => 'SA']));
        $this->assertRefused($this->saveOn($surface, 'Everybodys', 'X-2', []));
        $this->assertRefused($this->saveOn($surface, 'Everybodys', 'X-2', ['market' => '']));

        foreach (['General', 'Riyadh'] as $notTheirs) {
            foreach ([[], ['market' => 'KW']] as $named) {
                $this->assertRefused($this->act($surface, 'update', $this->form($notTheirs, 'X-3', ['id' => $this->numberOf($notTheirs)] + $named)));
            }
            $this->assertRefused($this->act($surface, 'default', ['id' => $this->numberOf($notTheirs)]));
            $this->assertRefused($this->act($surface, 'status', ['id' => $this->numberOf($notTheirs), 'status' => 0]));
            $this->assertRefused($this->act($surface, 'delete', ['id' => $this->numberOf($notTheirs)]));
        }
        $this->assertRefused($this->act($surface, 'update', $this->form('Kuwait', 'KW-1', ['id' => $this->numberOf('Kuwait'), 'market' => 'SA'])));

        $this->assertSame(['G-1', 'SA-1', 'KW-1'], $this->ibans());
        $this->assertSame([], $this->changesOfAccount());
        $this->act($surface, 'update', $this->form('Kuwait', 'KW-9', ['id' => $this->numberOf('Kuwait')]));
        $this->assertSame(['G-1', 'SA-1', 'KW-9'], $this->ibans());
        $this->assertSame(['KW'], $this->changesOfAccount());
    }

    #[DataProvider('surfaces')]
    public function test_a_way_of_being_paid_that_the_shop_is_not_offered_is_refused_and_not_an_error_of_the_server(string $surface): void
    {
        $this->grant('KW');

        $answer = $this->act($surface, 'add', ['withdraw_method_id' => self::SAUDI_BANK] + $this->form('Kuwait', 'KW-1', ['market' => 'KW']));

        $answer->assertStatus($surface === 'app' ? 404 : 422);
        $this->assertNotNull($answer->json('errors'));
        $this->assertSame([], $this->ibans());
    }

    public function test_the_account_of_another_market_is_not_there_to_be_read(): void
    {
        $this->save('General', 'G-1');
        $this->save('Riyadh', 'SA-1', 'SA');
        $this->save('Kuwait', 'KW-1', 'KW');
        $this->sellerApi('GET', 'payment-information/list')->assertJsonPath('markets', array_keys(config('gcc.storefronts.countries')))->assertJsonPath('may_serve_every_market', true);
        $this->grant('KW');

        $this->sellerApi('GET', 'payment-information/list')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('markets', ['KW'])
            ->assertJsonPath('may_serve_every_market', false)
            ->assertDontSee('SA-1');
        $this->panel('GET', 'vendor/shop/payment-information/edit/' . $this->numberOf('Riyadh'))->assertDontSee('SA-1');
    }

    /** What is one act over the whole shop stays with whoever holds the whole shop, and the browser, which asked nobody, asks now. */
    public function test_the_team_and_the_shops_own_bank_details_stay_behind_the_gate_in_the_browser_too(): void
    {
        DB::table('sellers')->where('id', self::SELLER)->update(['account_no' => 'R-77']);
        $this->grant('KW');

        $this->assertRefused($this->panel('POST', 'vendor/profile/update-bank-info/' . self::SELLER, ['bank_name' => 'X', 'branch' => 'X', 'holder_name' => 'X', 'account_no' => 'X']));
        $this->assertRefused($this->panel('POST', 'vendor/business-settings/staff', ['name' => 'X']));
        $this->assertRefused($this->panel('DELETE', 'vendor/business-settings/staff/1'));
        $this->assertRefused($this->panel('POST', 'vendor/business-settings/staff/roles', ['name' => 'X', 'market' => 'KW']));
        $this->assertSame('R-77', DB::table('sellers')->where('id', self::SELLER)->value('account_no'));

        config([AccountsPerMarket::SWITCH => false]);
        $this->assertNotSame(403, $this->panel('POST', 'vendor/profile/update-bank-info/' . self::SELLER, [])->getStatusCode(), 'as shipped the browser asks nobody');
    }

    public function test_a_payout_of_a_market_they_do_not_hold_is_neither_seen_nor_asked_for(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->draw(5, 'SAR-' . $this->saudi);
        $riyals = VendorPayoutRequest::query()->sole()->id;
        $this->grant('KW');

        $this->sellerApi('GET', self::PAYOUTS)->assertOk()
            ->assertJsonPath('accounts.*.market', ['KW'])
            ->assertJsonPath('total_size', 0);
        $this->sellerApi('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'SAR-' . $this->saudi])->assertForbidden();
        $this->sellerApi('POST', self::PAYOUTS . '/' . $riyals . '/cancel')->assertForbidden();
        $this->sellerApi('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'KWD-' . $this->kuwaiti])->assertOk();
    }

    public function test_the_papers_of_one_market_open_the_payouts_of_that_market(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->setting('require_kyc_for_payout', '1');
        $this->setting('kyc_required_documents', json_encode(['identity']));

        $this->sellerApi('POST', self::PAPERS . '/submit', ['document_type' => 'identity', 'document_number' => 'K-1', 'market' => 'KW'])->assertOk();
        DB::table(AccountsPerMarket::PAPERS)->update(['status' => 'approved']);

        $this->sellerApi('GET', self::PAPERS)->assertOk()
            ->assertJsonPath('overall_status', SellerVerificationService::STATUS_UNVERIFIED)
            ->assertJsonPath('status_by_market.KW', SellerVerificationService::STATUS_VERIFIED)
            ->assertJsonPath('status_by_market.SA', SellerVerificationService::STATUS_UNVERIFIED);
        $this->sellerApi('GET', self::PAYOUTS)->assertJsonPath('accounts.*.payout_eligible', [true, false])->assertJsonPath('payout_eligible', true);
        $this->sellerApi('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'SAR-' . $this->saudi])->assertForbidden();
        $this->draw(5, 'KWD-' . $this->kuwaiti);

        $this->sellerApi('POST', self::PAPERS . '/submit', ['document_type' => 'identity', 'document_number' => 'ALL-1'])->assertOk();
        DB::table(AccountsPerMarket::PAPERS)->update(['status' => 'approved']);
        $this->draw(5, 'SAR-' . $this->saudi);
    }

    #[DataProvider('surfaces')]
    public function test_a_paper_that_names_their_market_is_theirs_to_hand_in(string $surface): void
    {
        $this->setting('kyc_required_documents', json_encode(['identity']));
        $this->paper('SA', 'S-1');
        $this->paper(null, 'G-1');
        $this->grant('KW');
        $handIn = fn (array $named): TestResponse => $surface === 'app'
            ? $this->sellerApi('POST', self::PAPERS . '/submit', ['document_type' => 'identity'] + $named)
            : $this->panel('POST', 'vendor/business-settings/seller-verification', ['document_type' => 'identity'] + $named);

        $handIn(['market' => 'KW', 'document_number' => 'K-1']);
        $this->assertRefused($handIn(['market' => 'SA', 'document_number' => 'X']));
        $this->assertRefused($handIn(['document_number' => 'X']));

        $this->assertSame(['S-1', 'G-1', 'K-1'], DB::table(AccountsPerMarket::PAPERS)->orderBy('id')->pluck('document_number')->all());
        $this->sellerApi('GET', self::PAPERS)->assertOk()->assertJsonCount(2, 'documents')->assertDontSee('S-1');
        $this->sellerApi('GET', self::PAPERS . '/document/1')->assertStatus(403);
    }

    public function test_a_market_nobody_serves_is_refused(): void
    {
        $this->assertNotEmpty($this->saveOn('app', 'Nowhere', 'X-1', ['market' => 'ZZ'])->json('errors'));
        $this->saveOn('panel', 'Nowhere', 'X-1', ['market' => 'ZZ'])->assertStatus(422);
        $this->assertSame([], $this->ibans());
    }

    public function test_the_pages_of_the_shop_offer_the_markets_its_owner_holds(): void
    {
        $this->withoutExceptionHandling();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->save('General', 'G-1');
        $this->paper('KW', 'K-1');
        $offered = fn (string $country): string => '<option value="' . $country . '" >' . StorefrontChoice::nameOf(country: $country) . '</option>';

        foreach (['vendor/shop/payment-information', 'vendor/business-settings/seller-verification'] as $page) {
            $everyMarket = '<option value="">' . translate('every_market') . '</option>';
            $this->panelPage($page)->assertOk()->assertSee($everyMarket, false)->assertSee($offered('SA'), false);
            $this->grant('KW');
            $this->panelPage($page)->assertOk()->assertDontSee($everyMarket, false)->assertDontSee($offered('SA'), false)->assertSee($offered('KW'), false);
            DB::table(SellerMarketScope::TABLE)->delete();

            config([AccountsPerMarket::SWITCH => false]);
            $this->panelPage($page)->assertOk()->assertDontSee('name="' . AccountsPerMarket::FIELD . '"', false);
            config([AccountsPerMarket::SWITCH => true]);
        }
    }

    /** The way to the bank account of the whole shop is shown to whoever may take it, and to the others the reason why not. */
    public function test_the_card_of_the_bank_says_beforehand_what_the_server_would_refuse(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $reason = translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not');
        $way = 'vendor/profile/update-bank-info/' . self::SELLER;

        $this->panelPage('vendor/profile/index')->assertOk()->assertSee($way)->assertDontSee($reason);
        $this->grant('KW');
        $this->panelPage('vendor/profile/index')->assertOk()->assertDontSee($way)->assertSee($reason);

        config([AccountsPerMarket::SWITCH => false]);
        $this->panelPage('vendor/profile/index')->assertOk()->assertSee($way)->assertDontSee($reason);
    }

    /** As shipped, and before the migration has run: one account, one wait, one standing, and nothing new in any answer. */
    #[DataProvider('waysOfBeingOff')]
    public function test_without_it_everything_is_as_it_was(bool $switchedOn, bool $migrated): void
    {
        config([AccountsPerMarket::SWITCH => $switchedOn]);
        if (!$migrated) {
            (require database_path(self::MIGRATION))->down();
        }
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('General', 'G-1');
        $this->save('Kuwait', 'KW-1', 'KW');
        $this->sellerApi('POST', 'payment-information/default', ['id' => $this->numberOf('Kuwait')])->assertOk();
        $this->change('Kuwait', 'KW-2');

        $this->assertSame(['Kuwait'], DB::table(AccountsPerMarket::ACCOUNTS)->where('is_default', 1)->pluck('method_name')->all());
        $this->assertSame([], $this->changesOfAccount());
        $list = $this->sellerApi('GET', 'payment-information/list')->assertOk()->assertJsonMissingPath('markets')->assertJsonMissingPath('data.0.country');
        $this->assertSame(['data', 'total_size', 'limit', 'offset'], array_keys($list->json()));
        $this->sellerApi('GET', self::PAPERS)->assertOk()->assertJsonMissingPath('status_by_market')->assertJsonMissingPath('markets');

        $payout = $this->draw(5, 'KWD-' . $this->kuwaiti);
        $this->assertSame([[], null], [$payout->method_details, $payout->getAttribute('country')]);

        $this->grant('KW');
        $this->assertRefused($this->saveOn('app', 'Mine', 'X-1', ['market' => 'KW']));
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function waysOfBeingOff(): iterable
    {
        yield 'as shipped' => [false, true];
        yield 'switched on before the migration' => [true, false];
    }

    public function test_the_payer_reads_the_account_and_a_list_hides_it(): void
    {
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('Kuwait', 'KW81CBKU0000000000001234', 'KW');
        $payout = $this->draw(5);
        $account = app(PayoutDestinations::class)->asWrittenOn($payout);

        $this->assertSame(['Method name' => 'Kuwait', 'Iban' => 'KW81CBKU0000000000001234'], $account);
        $this->assertSame(['Method name' => '••••', 'Iban' => '••••1234'], PayoutDestinations::hidden($account));

        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $page = static fn (): string => app(AdminPayoutController::class)->index(request())->render();
        $this->assertStringContainsString('••••1234', $page());
        $this->assertStringNotContainsString('KW81CBKU0000000000001234', $page(), 'nothing is about to be sent');

        $payout->forceFill(['status' => VendorPayoutRequest::STATUS_APPROVED])->save();
        $this->assertStringContainsString('KW81CBKU0000000000001234', $page());
    }

    /** A transfer the bank sent back is sent again to the account as it stands by then. */
    public function test_a_payout_sent_again_goes_to_the_account_in_use_by_then(): void
    {
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->save('Kuwait', 'KW-WRONG', 'KW');
        $payout = $this->draw(5);
        DB::table('vendor_payout_requests')->update(['status' => VendorPayoutRequest::STATUS_PAID]);
        $this->assertTrue(app(PayoutService::class)->markFailed($payout->refresh()));
        $this->change('Kuwait', 'KW-RIGHT');
        $this->assertFalse(app(PayoutService::class)->reissue($payout->refresh())['ok'], 'not before the days of waiting are over');

        $this->theWaitIsOver();
        $again = app(PayoutService::class)->reissue($payout->refresh());

        $this->assertTrue($again['ok'], json_encode($again));
        $this->assertSame(['KW', 'KW-RIGHT'], [$again['request']->country, $again['request']->method_details['iban']]);
        $this->assertSame('KW-WRONG', $payout->refresh()->method_details['iban'], 'and the first one says where it went');
    }

    private function draw(float $amount, ?string $balance = null): VendorPayoutRequest
    {
        $answer = $this->sellerApi('POST', self::PAYOUTS, ['amount' => $amount] + ($balance === null ? [] : ['account' => $balance]));
        $answer->assertOk();

        return VendorPayoutRequest::query()->findOrFail($answer->json('request.id'));
    }

    private function save(string $label, string $iban, ?string $market = null): void
    {
        $this->saveOn('app', $label, $iban, $market === null ? [] : ['market' => $market])->assertOk()->assertJsonMissingPath('errors');
        DB::table(AccountsPerMarket::ACCOUNTS)->where('method_name', $label)->update(['is_active' => 1]);
    }

    /** @param array<string, mixed> $more */
    private function change(string $label, string $iban, array $more = []): void
    {
        $this->act('app', 'update', $this->form($label, $iban, ['id' => $this->numberOf($label)] + $more))->assertOk()->assertJsonMissingPath('errors');
    }

    /** @param array<string, mixed> $more */
    private function saveOn(string $surface, string $label, string $iban, array $more): TestResponse
    {
        return $this->act($surface, 'add', $this->form($label, $iban, $more));
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(string $label, string $iban, array $more): array
    {
        $isOfKuwait = ($more['market'] ?? null) === 'KW' || DB::table(SellerMarketScope::TABLE)->pluck('country')->all() === ['KW'];

        return ['withdraw_method_id' => $isOfKuwait ? self::KUWAITI_BANK : self::SAUDI_BANK, 'method_name' => $label, 'method_info' => ['iban' => $iban], 'is_active' => 1, 'status' => 1] + $more;
    }

    /** @param array<string, mixed> $form */
    private function act(string $surface, string $act, array $form): TestResponse
    {
        if ($surface === 'app') {
            return $this->sellerApi($act === 'delete' ? 'GET' : 'POST', 'payment-information/' . $act . ($act === 'delete' ? '?id=' . $form['id'] : ''), $form);
        }

        return $act === 'delete'
            ? $this->panel('POST', 'vendor/shop/payment-information/delete/' . $form['id'])
            : $this->panel('POST', 'vendor/shop/payment-information/' . $act, $form);
    }

    /** @param array<string, mixed> $form */
    private function panel(string $verb, string $address, array $form = []): TestResponse
    {
        return $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller')->json($verb, '/' . $address, $form);
    }

    private function panelPage(string $address): TestResponse
    {
        return $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller')->get('/' . $address);
    }

    private function assertRefused(TestResponse $answer): void
    {
        $answer->assertStatus(403);
        $this->assertTrue(
            $answer->json('errors.0.code') === self::REFUSED_FOR_THE_WHOLE_SHOP || $answer->json('message') === translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not'),
            'refused for another reason: ' . $answer->getContent(),
        );
    }

    private function grant(string $market): void
    {
        DB::table(SellerMarketScope::TABLE)->insert(['seller_id' => self::SELLER, 'staff_id' => SellerMarketScope::OWNER_STAFF_ID, 'country' => $market, 'created_at' => now(), 'updated_at' => now()]);
        app()->forgetInstance(SellerMarketScope::class);
    }

    private function numberOf(string $label): int
    {
        return (int) DB::table(AccountsPerMarket::ACCOUNTS)->where('method_name', $label)->value('id');
    }

    /** @return list<string> */
    private function ibans(): array
    {
        return DB::table(AccountsPerMarket::ACCOUNTS)->orderBy('id')->pluck('method_info')->map(static fn (string $info): string => json_decode($info, true)['iban'])->all();
    }

    /** @return list<string|null> the market of each change that opened days of waiting */
    private function changesOfAccount(): array
    {
        return DB::table(AccountsPerMarket::CHANGES)->where('cooling_until', '>', now())->orderBy('id')->get()->map(static fn (object $change): ?string => $change->country ?? null)->all();
    }

    private function theWaitIsOver(): void
    {
        DB::table(AccountsPerMarket::CHANGES)->update(['cooling_until' => now()->subDay()]);
    }

    private function paper(?string $market, string $number): void
    {
        DB::table(AccountsPerMarket::PAPERS)->insert(['seller_id' => self::SELLER, 'document_type' => 'identity', 'document_number' => $number, 'status' => 'approved', 'country' => $market]);
    }

    private function setting(string $type, string $value): void
    {
        DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        Cache::flush();
    }

    private function companyOf(string $country, string $currency): int
    {
        return LegalEntity::query()->create([
            'country' => $country, 'legal_name' => 'Lavkoo ' . $country, 'trade_name' => 'Lavkoo ' . $country, 'commercial_register' => 'CR-' . $country, 'currency' => $currency,
        ])->id;
    }

    private function sold(float $amount, string $currency, int $company): void
    {
        $line = DB::table('vendor_ledger_entries')->count() + 1;
        DB::table('orders')->insert([
            'id' => $line, 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'storefront_country' => $company === $this->kuwaiti ? 'KW' : 'SA', 'currency_code' => $currency,
        ]);
        DB::table('order_details')->insert(['id' => $line, 'order_id' => $line, 'seller_id' => self::SELLER]);
        $this->recordTheCommissionOf(self::SELLER, orderId: $line, orderLine: $line, currency: $currency, sale: $amount, commission: 0);
        app(VendorLedger::class)->record(
            sellerId: self::SELLER,
            entryType: VendorLedgerEntry::TYPE_ORDER_EARNING,
            credit: $amount,
            status: VendorLedgerEntry::STATUS_AVAILABLE,
            referenceType: 'order_details',
            referenceId: $line,
            currency: $currency,
            legalEntityId: $company,
        );
    }

    /** The shop's tables, as the installation has them, and the columns this programme adds by its own migrations. */
    private function createTheShopsTables(): void
    {
        foreach (['vendor_ledger_entries', 'order_item_commissions', 'legal_entities', SellerMarketScope::TABLE, 'commission_rules', 'orders', 'audit_logs'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('sellers', static function (Blueprint $table): void {
            array_map(static fn (string $column) => $table->string($column)->nullable(), ['bank_name', 'branch', 'holder_name', 'account_no', 'phone', 'email']);
        });
        $this->createSellerApiTable('currencies', static function (Blueprint $table): void {
            $table->string('name')->nullable();
            $table->string('symbol', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('exchange_rate')->default('1');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        $this->createSellerApiTable('shops', static function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('name')->nullable();
            $table->string('image')->nullable();
            $table->string('image_storage_type', 10)->default('public')->nullable();
            $table->json('setup_guide')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('withdrawal_methods', static function (Blueprint $table): void {
            $table->string('method_name');
            $table->text('method_fields');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('vendor_status')->default(true);
            $table->char('storefront_country', 2)->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('orders', static function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->string('storefront_country', 2)->nullable();
            $table->string('currency_code', 8)->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('order_details', static function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->timestamps();
        });
        $this->createTheBankChangeLogsTable();
        $this->createTheVerificationDocumentsTable();
        Schema::dropIfExists(AccountsPerMarket::ACCOUNTS);
        $this->createSellerLedgerTables();
        $this->createThePayoutRequestsTable();

        foreach ([
            '2025_05_27_202411_create_vendor_withdraw_method_infos_table',
            '2026_11_27_100000_create_legal_entities_table',
            '2026_11_27_100300_add_legal_entity_to_vendor_ledger_entries_table',
            '2026_12_10_100000_create_seller_market_scopes_table',
            '2027_03_14_100000_add_legal_entity_to_settlements_and_payouts',
        ] as $migration) {
            (require database_path('migrations/' . $migration . '.php'))->up();
        }
        (require database_path(self::MIGRATION))->up();

        DB::table('shops')->insert(['id' => 12, 'seller_id' => self::SELLER, 'name' => 'Seller 1 shop']);
        $fields = json_encode([['input_name' => 'iban', 'input_type' => 'string', 'placeholder' => 'IBAN', 'is_required' => 1]]);
        DB::table('withdrawal_methods')->insert([
            ['id' => self::SAUDI_BANK, 'method_name' => 'Bank', 'method_fields' => $fields, 'storefront_country' => null],
            ['id' => self::KUWAITI_BANK, 'method_name' => 'Bank', 'method_fields' => $fields, 'storefront_country' => 'KW'],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'SAR', 'symbol' => 'SR', 'exchange_rate' => '1'],
            ['id' => 2, 'code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => '0.082'],
        ]);
        DB::table('business_settings')->insert([['type' => 'system_default_currency', 'value' => '1'], ['type' => 'currency_model', 'value' => 'single_currency']]);
    }
}
