<?php

namespace Tests\Feature\Marketplace;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\CommissionInvoice;
use App\Models\LegalEntity;
use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use App\Models\VendorWithdrawMethodInfo;
use App\Services\Marketplace\BankFileOfSettlements;
use App\Services\Marketplace\CalendarOfSettlements;
use App\Services\Marketplace\CommissionInvoices;
use App\Services\Marketplace\SettlementDays;
use App\Services\Marketplace\SettlementEngine;
use App\Services\Platform\Policy;
use App\Services\Storefront\LegalEntityRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * The days settlements are drawn on, the file for the bank and the invoice of the commission. Each ships off, none of them pays anybody, and every sum here
 * was worked out by hand.
 */
class SettlementsOnSetDaysAndTheInvoiceOfTheCommissionTest extends TestCase
{
    use BuildsWalletAndVendorLedgerSchema;
    use RestoresLanguageFiles;
    use WritesSellerLedger;

    private const A_MONDAY = '2027-06-07';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildVendorSettlementTables();
        $this->buildWhatThePapersRead();
        $this->useDefaultCurrency(code: 'SAR');
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        config(['gcc.settlements.one_currency' => true, 'gcc.storefronts.enabled' => true, 'gcc.storefronts.legal_entities.enabled' => true]);
        app(LegalEntityRegistry::class)->flush();
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function buildWhatThePapersRead(): void
    {
        Schema::table('sellers', static function (Blueprint $table): void {
            foreach (['f_name', 'l_name', 'bank_name', 'branch', 'holder_name', 'account_no'] as $column) {
                $table->string($column)->nullable();
            }
            $table->softDeletes();
        });
        Schema::create('shops', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            foreach (['name', 'image', 'image_storage_type', 'address', 'tax_identification_number'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('vendor_withdraw_method_infos', static function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('user_id');
            $table->unsignedBigInteger('withdraw_method_id')->default(1);
            $table->string('method_name')->nullable();
            $table->json('method_info')->nullable();
            $table->boolean('is_active')->default(false)->nullable();
            $table->boolean('is_default')->default(false)->nullable();
            $table->timestamps();
        });
        foreach ([
            '2026_11_27_100000_create_legal_entities_table',
            '2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices',
            '2027_05_07_100000_draw_settlements_on_a_calendar_and_invoice_the_commission',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('sellers')->insert([['id' => self::SELLER, 'f_name' => 'Sara', 'l_name' => 'Noor'], ['id' => self::ANOTHER_SELLER, 'f_name' => 'Ali', 'l_name' => 'Hadi']]);
        DB::table('shops')->insert(['seller_id' => self::SELLER, 'name' => 'Rose shop', 'address' => 'Street 4', 'tax_identification_number' => 'TIN-7']);
    }

    /** @param array<string, mixed> $rules */
    private function decide(array $rules): void
    {
        app(Policy::class)->save($rules);
    }

    private function aCompany(string $country = 'KW', string $series = 'KWT'): LegalEntity
    {
        return LegalEntity::query()->create([
            'country' => $country, 'legal_name' => "Company of {$country}", 'tax_registration_number' => 'TAX-1', 'invoice_series_key' => $series, 'address' => 'Tower 1', 'status' => true,
        ]);
    }

    private function runTheNight(string $day): void
    {
        $this->travelTo(CarbonImmutable::parse($day . ' 02:00:00'));
        Artisan::call('marketplace:settle', ['--release' => true]);
    }

    private function approved(int $sellerId = self::SELLER): VendorSettlement
    {
        $settlement = app(SettlementEngine::class)->calculate(sellerId: $sellerId);
        app(SettlementEngine::class)->approve($settlement);

        return $settlement->refresh();
    }

    // ---- the days --------------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{SettlementDays, string, string|null, string|null}> the rhythm, a day, the latest day of it up to then and the next one after */
    public static function days(): array
    {
        return [
            'every day' => [new SettlementDays('every_day'), '2027-06-09', '2027-06-09', '2027-06-10'],
            'mondays, on a wednesday' => [new SettlementDays('weekly', weekday: 1), '2027-06-09', self::A_MONDAY, '2027-06-14'],
            'mondays, on the monday' => [new SettlementDays('weekly', weekday: 1), self::A_MONDAY, self::A_MONDAY, '2027-06-14'],
            'sundays, on a wednesday' => [new SettlementDays('weekly', weekday: 7), '2027-06-09', '2027-06-06', '2027-06-13'],
            'twice a month, on the 15th' => [new SettlementDays('twice_a_month'), '2027-06-15', '2027-06-01', '2027-06-16'],
            'twice a month, on the 31st' => [new SettlementDays('twice_a_month'), '2027-12-31', '2027-12-16', '2028-01-01'],
            'the 28th, on the 27th of march' => [new SettlementDays('monthly', dayOfMonth: 28), '2027-03-27', '2027-02-28', '2027-03-28'],
            'the 28th, on the 31st of january' => [new SettlementDays('monthly', dayOfMonth: 28), '2027-01-31', '2027-01-28', '2027-02-28'],
            'by hand' => [new SettlementDays('by_hand'), '2027-06-09', null, null],
        ];
    }

    #[DataProvider('days')]
    public function test_a_rhythm_falls_on_the_days_a_calendar_shows(SettlementDays $days, string $today, ?string $latest, ?string $next): void
    {
        $this->assertSame($latest, $days->latestUpTo(CarbonImmutable::parse($today . ' 23:30'))?->toDateString());
        $this->assertSame($next, $days->nextAfter(CarbonImmutable::parse($today . ' 23:30'))?->toDateString());
    }

    public function test_while_the_calendar_is_off_every_night_draws_for_every_shop_as_before(): void
    {
        $this->earning(amount: 100);
        $this->earning(amount: 50, sellerId: self::ANOTHER_SELLER);
        $this->runTheNight('2027-06-09');

        $this->assertSame(2, VendorSettlement::query()->count());
        $this->assertSame(0, DB::table('settlement_calendars')->count());
    }

    public function test_a_shop_is_settled_on_its_day_and_on_no_other_and_is_never_paid_by_it(): void
    {
        $this->decide([CalendarOfSettlements::RULE => true]);
        $this->earning(amount: 100);

        $this->runTheNight('2027-06-09');
        $this->runTheNight('2027-06-13');
        $this->assertSame(0, VendorSettlement::query()->count());

        $this->runTheNight('2027-06-14');
        $this->runTheNight('2027-06-14');
        $settlement = VendorSettlement::query()->sole();
        $this->assertSame([VendorSettlement::STATUS_CALCULATED, 100.0, null], [$settlement->status, $settlement->net_amount, $settlement->paid_at]);

        $this->earning(amount: 30);
        $this->runTheNight('2027-06-15');
        $this->assertSame(1, VendorSettlement::query()->count());
        $this->runTheNight('2027-06-21');
        $this->assertSame(2, VendorSettlement::query()->count());
    }

    public function test_a_night_that_was_missed_is_made_up_for_and_a_shop_with_nothing_waiting_had_its_turn(): void
    {
        $this->decide([CalendarOfSettlements::RULE => true]);
        $this->earning(amount: 100);
        $this->runTheNight('2027-06-09');

        $this->runTheNight('2027-06-16');
        $this->assertSame(1, VendorSettlement::query()->count());

        $this->runTheNight('2027-06-21');
        $this->earning(amount: 30);
        $this->runTheNight('2027-06-22');
        $this->assertSame(1, VendorSettlement::query()->count());
        $this->runTheNight('2027-06-28');
        $this->assertSame(2, VendorSettlement::query()->count());
    }

    public function test_a_shop_can_have_days_of_its_own_and_the_button_still_draws_at_once(): void
    {
        $this->decide([CalendarOfSettlements::RULE => true]);
        $this->earning(amount: 100);
        $this->earning(amount: 50, sellerId: self::ANOTHER_SELLER);
        $this->earning(amount: 9, sellerId: 9);
        $this->post(route('admin.marketplace.settlements.days', self::SELLER), ['rhythm' => 'monthly', 'day_of_month' => 9])->assertSessionHasNoErrors();
        $this->post(route('admin.marketplace.settlements.days', 9), ['rhythm' => 'by_hand'])->assertSessionHasNoErrors();
        $this->post(route('admin.marketplace.settlements.days', self::SELLER), ['rhythm' => 'monthly'])->assertSessionHasErrors('day_of_month');

        $this->runTheNight('2027-06-09');
        $this->assertSame([self::SELLER], VendorSettlement::query()->pluck('seller_id')->all());
        $this->runTheNight('2027-06-14');
        $this->assertSame([self::SELLER, self::ANOTHER_SELLER], VendorSettlement::query()->pluck('seller_id')->all());

        $this->get(route('admin.marketplace.ledger', self::SELLER))->assertOk()->assertSee('id="settlement-days"', false)->assertSee('9 Jul 2027');

        $this->post(route('admin.marketplace.settlements.calculate'));
        $this->assertSame([self::SELLER, self::ANOTHER_SELLER, 9], VendorSettlement::query()->pluck('seller_id')->all());

        $this->post(route('admin.marketplace.settlements.days', self::SELLER), ['rhythm' => ''])->assertSessionHasNoErrors();
        $this->assertNull(app(CalendarOfSettlements::class)->ofShop(self::SELLER)->rhythm);
    }

    // ---- the statement and the invoice -----------------------------------------------------------------------------------------------

    /**
     * In dinars, of three decimals: a sale of 12.345 at 10% (1.2345, kept as 1.235) and one of 20.000 at 7.5% (1.500), of which half came back (10.000, and
     * 0.750 of its commission). The shop is due 12.345 - 1.235 + 20.000 - 1.500 - 10.000 + 0.750 = 20.360. The commission is 2.735 less 0.750 = 1.985, and
     * 5% contained in it is 1.985 x 5 / 105 = 0.0945..., which is 0.095 and leaves 1.890.
     */
    public function test_a_statement_in_dinars_and_its_invoice_are_what_the_hand_works_out(): void
    {
        $this->decide([CommissionInvoices::RULE => true, CommissionInvoices::TAX => 5]);
        $this->aCompany();
        $this->earning(amount: 12.345, currency: 'KWD');
        $this->charge(amount: 1.235, currency: 'KWD');
        $this->earning(amount: 20, currency: 'KWD');
        $this->charge(amount: 1.5, currency: 'KWD');
        $this->ledgerEntry(['entryType' => VendorLedgerEntry::TYPE_REFUND, 'debit' => 10.0, 'currency' => 'KWD']);
        $this->ledgerEntry(['entryType' => VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 'credit' => 0.75, 'currency' => 'KWD']);

        $settlement = $this->approved();
        $this->assertSame([33.095, 12.735, 20.36], [$settlement->total_credits, $settlement->total_debits, $settlement->net_amount]);

        app(CommissionInvoices::class)->afterApproval($settlement);
        $invoice = CommissionInvoice::query()->sole();
        $this->assertSame(['KWT-C000001', 'KWD'], [$invoice->formatted, $invoice->currency]);
        $this->assertSame([2.735, 0.75, 1.985, 0.095, 1.89], array_map(floatval(...), [$invoice->charged, $invoice->given_back, $invoice->total_amount, $invoice->tax_amount, $invoice->net_amount]));
        $this->assertSame(['Company of KW', 'Rose shop', 'TIN-7'], [$invoice->issuer['legal_name'], $invoice->recipient['name'], $invoice->recipient['tax_number']]);
        $this->assertDatabaseCount('legal_entity_commission_invoices', 1);
        $this->assertSame(20.36, $settlement->refresh()->net_amount);
        $this->assertSame(VendorSettlement::STATUS_APPROVED, $settlement->status);

        $paper = view('components.paper.commission-invoice', ['invoice' => $invoice])->render();
        foreach (['KWT-C000001', '1.985', '1.890', '0.095', '2.735', '0.750', 'Rose shop', 'Company of KW', $settlement->reference] as $said) {
            $this->assertStringContainsString($said, $paper);
        }
    }

    /** In riyals: 34.50 of commission with 15% contained is 30.00 and 4.50. Asked for twice, it is one paper; the next settlement takes the next number. */
    public function test_a_settlement_is_invoiced_once_and_the_numbers_follow_one_another(): void
    {
        $this->decide([CommissionInvoices::RULE => true, CommissionInvoices::TAX => 15]);
        $this->aCompany(country: 'SA', series: 'KSA');
        $this->earning(amount: 345);
        $this->charge(amount: 34.5);
        $first = $this->approved();
        $this->post(route('admin.marketplace.settlements.write-invoice', $first->id));
        $this->decide([CommissionInvoices::TAX => 0]);
        $this->post(route('admin.marketplace.settlements.write-invoice', $first->id));

        $this->earning(amount: 100);
        $this->charge(amount: 10);
        $second = app(SettlementEngine::class)->calculate(sellerId: self::SELLER);
        $this->post(route('admin.marketplace.settlements.approve', $second->id));

        $this->assertSame(
            [['KSA-C000001', 30.0, 4.5, 34.5], ['KSA-C000002', 10.0, 0.0, 10.0]],
            CommissionInvoice::query()->orderBy('id')->get()->map(static fn (CommissionInvoice $invoice): array => [$invoice->formatted, (float) $invoice->net_amount, (float) $invoice->tax_amount, (float) $invoice->total_amount])->all(),
        );
        $this->get(route('admin.marketplace.settlements.show', $first->id))->assertOk()->assertSee('KSA-C000001');
    }

    public function test_more_commission_given_back_than_charged_makes_a_credit_note(): void
    {
        $this->decide([CommissionInvoices::RULE => true]);
        $this->aCompany();
        $this->earning(amount: 50);
        $this->ledgerEntry(['entryType' => VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 'credit' => 4.0, 'currency' => 'SAR']);
        $invoice = app(CommissionInvoices::class)->issue($this->approved());

        $this->assertTrue($invoice->isACreditNote());
        $this->assertSame(-4.0, (float) $invoice->total_amount);
    }

    public function test_nothing_is_invoiced_while_it_is_off_or_not_approved_or_without_a_company(): void
    {
        $this->earning(amount: 100);
        $this->charge(amount: 10);
        $settlement = app(SettlementEngine::class)->calculate(sellerId: self::SELLER);
        $invoices = app(CommissionInvoices::class);

        $this->post(route('admin.marketplace.settlements.write-invoice', $settlement->id))->assertNotFound();
        $this->assertNull($invoices->issue($settlement));

        $this->decide([CommissionInvoices::RULE => true]);
        $this->assertSame('the_commission_is_invoiced_once_the_settlement_is_approved', $invoices->whyNone($settlement));
        app(SettlementEngine::class)->approve($settlement);
        $this->assertSame('write_down_your_company_and_the_name_of_its_invoice_series_first', $invoices->whyNone($settlement));
        $this->assertNull($invoices->issue($settlement));

        $this->aCompany(country: 'KW', series: 'KWT');
        $this->aCompany(country: 'SA', series: 'KSA');
        $this->assertSame('write_down_your_company_and_the_name_of_its_invoice_series_first', $invoices->whyNone($settlement), 'of two companies none is guessed');
        $this->assertSame(0, CommissionInvoice::query()->count());
    }

    // ---- the file for the bank -------------------------------------------------------------------------------------------------------

    public function test_the_file_names_each_approved_settlement_once_and_marks_nothing_as_paid(): void
    {
        $this->earning(amount: 100.5);
        $this->charge(amount: 10.05);
        $settlement = $this->approved();
        $this->earning(amount: 12.345, currency: 'KWD');
        $inDinars = $this->approved();
        $this->earning(amount: 70, sellerId: self::ANOTHER_SELLER);
        $this->approved(self::ANOTHER_SELLER);
        VendorWithdrawMethodInfo::query()->insert(['user_id' => self::SELLER, 'method_name' => 'Bank', 'method_info' => json_encode(['iban' => 'SA0380000000608010167519', 'account_holder_name' => 'Sara Noor', 'bank_name' => '=Bank']), 'is_active' => 1, 'is_default' => 1]);

        $this->decide([BankFileOfSettlements::RULE => true]);
        $ready = app(BankFileOfSettlements::class)->ready();
        $this->assertSame(['KWD', 'SAR'], array_keys($ready));
        $this->assertSame([1, 90.45, 1], [$ready['SAR']['lines'], $ready['SAR']['sum']->toFloat(), $ready['SAR']['left_out']], 'the shop without an account is left out');
        $this->get(route('admin.marketplace.settlements.index'))->assertOk()->assertSee('id="bank-file"', false);

        $file = $this->post(route('admin.marketplace.settlements.bank-file'), ['currency' => 'SAR'])->assertOk()->streamedContent();
        $lines = explode("\n", trim($file));
        $this->assertCount(2, $lines);
        $this->assertSame([$settlement->reference, 'Sara Noor', 'SA0380000000608010167519', "'=Bank", '', '90.45', 'SAR'], str_getcsv($lines[1]));
        $this->assertSame([[$inDinars->reference, 'Sara Noor', 'SA0380000000608010167519', '=Bank', '', '12.345', 'KWD']], app(BankFileOfSettlements::class)->linesOf('KWD'));
        $this->assertSame(0, VendorSettlement::query()->where('status', VendorSettlement::STATUS_PAID)->count());

        app(SettlementEngine::class)->markPaid($settlement->refresh());
        $this->assertSame([], app(BankFileOfSettlements::class)->linesOf('SAR'));
    }

    public function test_the_three_ship_off(): void
    {
        $policy = app(Policy::class);
        $this->earning(amount: 100);
        $settlement = $this->approved();

        $this->post(route('admin.marketplace.settlements.bank-file'), ['currency' => 'SAR'])->assertNotFound();
        $this->post(route('admin.marketplace.settlements.days', self::SELLER), ['rhythm' => 'weekly', 'weekday' => 1])->assertNotFound();
        $this->get(route('admin.marketplace.settlements.index'))->assertOk()->assertDontSee('id="bank-file"', false);
        $this->get(route('admin.marketplace.settlements.show', $settlement->id))->assertOk()->assertDontSee('id="commission-invoice"', false);
        $this->get(route('admin.marketplace.ledger', self::SELLER))->assertOk()->assertDontSee('id="settlement-days"', false);

        $this->assertSame([false, false, false], array_map(static fn (string $rule): bool => (bool) $policy->get($rule), [CalendarOfSettlements::RULE, BankFileOfSettlements::RULE, CommissionInvoices::RULE]));
    }
}
