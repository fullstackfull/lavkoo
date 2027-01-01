<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class DuesAndTopUpsAreToldAsTheirOwnPapersSayTest extends TestCase
{
    use BuildsOdooDocuments;

    private const MIGRATIONS = [
        '2027_05_07_100000_draw_settlements_on_a_calendar_and_invoice_the_commission.php',
        '2027_05_04_100000_give_people_a_commission_and_books_of_their_own.php',
    ];

    private const DUES = [
        DocumentWrites::CREATE_COMMISSION_INVOICE, DocumentWrites::POST_COMMISSION_INVOICE, DocumentWrites::CREATE_CREATOR_BILL, DocumentWrites::POST_CREATOR_BILL,
        DocumentWrites::CREATE_PAYOUT, DocumentWrites::POST_PAYOUT, DocumentWrites::MATCH_PAYOUT,
    ];

    private const TOP_UPS = [DocumentWrites::CREATE_TOP_UP, DocumentWrites::POST_TOP_UP, DocumentWrites::MATCH_TOP_UP];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }
        $this->setOdooPolicy($this->scope, OdooDomain::Commissions, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => [
            'post_without_asking' => true, 'commission_journal' => 31, 'commission_product' => 91, 'commission_taxes' => [4], 'creator_journal' => 32, 'creator_product' => 92, 'creator_taxes' => 'none',
        ]]);
        foreach (['seller_payout' => 26, 'creator_payout' => 27] as $way => $journal) {
            $this->setting(OdooDomain::Payments, "journal.{$way}", $journal);
        }
        $this->odoo->taxes[4] = ['rate' => '10', 'included' => false];
        $this->tie($this->scope, new LocalRef(type: 'seller', id: '8'), 'res.partner', 58);
        $this->tie($this->scope, new LocalRef(type: 'creator', id: '9'), 'res.partner', 59);
    }

    public function test_with_every_switch_off_nothing_is_sent_and_nothing_is_written_down(): void
    {
        $this->commissionInvoice(net: '50', tax: '5');
        $this->statement(toPay: '20', status: 'paid');
        $this->payout(id: 1, amount: '30');
        $this->topUp(amount: '200');

        $this->look();

        $this->assertSame([], $this->odoo->calls === [] ? [] : $this->odoo->writes());
        $this->assertSame(0, OdooDocument::query()->count());
    }

    public function test_the_commission_of_a_settlement_is_one_invoice_in_the_figures_of_its_paper(): void
    {
        $this->open(...self::DUES);
        $this->commissionInvoice(net: '50', tax: '5');
        $this->odoo->nextWrites = ['lost_after', 'lost_after'];

        $this->look(times: 10);

        $invoice = $this->theOnly('account.move');
        $this->assertSame(['posted', 58, 31, 'S-C000001'], [$invoice['state'], $invoice['partner_id'], $invoice['journal_id'], $invoice['payment_reference']]);
        $this->assertMoney('50', $invoice['amount_untaxed']);
        $this->assertMoney('5', $invoice['amount_tax']);
        $this->assertSame(['account.move.create', 'account.move.action_post'], $this->odoo->writes());
    }

    public function test_more_commission_given_back_than_charged_is_a_note(): void
    {
        $this->open(...self::DUES);
        $this->commissionInvoice(net: '-50', tax: '-5');

        $this->look();

        $this->assertMoney('55', $this->theOnly('account.move', 'out_refund')['amount_total']);
    }

    public function test_an_agreed_statement_is_one_bill_and_its_payment_settles_it(): void
    {
        $this->open(...self::DUES);
        $this->statement(toPay: '20.5', status: 'approved');
        $this->look(times: 3);
        $this->assertMoney('20.5', $this->theOnly('account.move', 'in_invoice')['amount_residual']);
        $this->assertSame([], $this->odoo->records['account.payment'] ?? []);

        DB::table('profile_statements')->update(['status' => 'paid', 'paid_on' => '2026-07-20', 'updated_at' => now()]);
        $this->look(times: 3);

        $bill = $this->theOnly('account.move', 'in_invoice');
        $payment = $this->theOnly('account.payment');
        $this->assertSame([59, '2026-07-20', 'outbound', 'supplier', 27], [$payment['partner_id'], $payment['date'], $payment['payment_type'], $payment['partner_type'], $payment['journal_id']]);
        $this->assertMoney('0', $bill['amount_residual']);
    }

    public function test_a_payout_is_told_once_it_has_left_and_not_while_it_is_set_aside(): void
    {
        $this->open(...self::DUES);
        $this->payout(id: 1, amount: '30', status: 'reserved');
        $this->look();
        $this->assertSame([], $this->odoo->writes());

        DB::table('vendor_ledger_entries')->update(['status' => 'paid', 'updated_at' => now()]);
        $this->look(times: 5);

        $payment = $this->theOnly('account.payment');
        $this->assertSame([58, 26, 'in_process'], [$payment['partner_id'], $payment['journal_id'], $payment['state']]);
        $this->assertMoney('30', $payment['amount']);
    }

    public function test_what_was_taken_back_here_after_it_was_told_waits_for_a_person(): void
    {
        $this->open(DocumentWrites::CREATE_CREATOR_BILL);
        $this->statement(toPay: '20', status: 'approved');
        $this->look();
        $this->open(DocumentWrites::POST_CREATOR_BILL);
        DB::table('profile_statements')->update(['status' => 'cancelled', 'updated_at' => now()]);

        $this->look(times: 2);

        $this->assertSame('draft', $this->theOnly('account.move', 'in_invoice')['state']);
        $this->assertSame(DocumentWaits::TAKEN_BACK_HERE, OdooDocument::query()->sole()->reason);
    }

    public function test_a_tax_or_a_company_that_nobody_named_waits_with_its_reason(): void
    {
        $this->open(...self::DUES);
        DB::table('odoo_policies')->where('domain', 'commissions')->update(['settings' => json_encode(['commission_journal' => 31, 'commission_product' => 91, 'creator_journal' => 32, 'creator_product' => 92])]);
        $this->commissionInvoice(net: '50', tax: '0');
        $this->statement(toPay: '20', status: 'approved', company: 0);

        $this->look();

        $this->assertSame([], $this->odoo->writes());
        $this->assertEqualsCanonicalizing([DocumentWaits::TAX_NOT_DECIDED, DocumentWaits::COMPANY_NOT_NAMED], OdooDocument::query()->pluck('reason')->all());
    }

    public function test_a_top_up_is_money_taken_and_put_into_the_wallet_and_no_sale(): void
    {
        $this->open(...self::TOP_UPS);
        $this->topUp(amount: '200');
        $this->odoo->nextWrites = array_fill(0, 5, 'lost_after');

        $this->look(times: 10);

        $payments = array_values($this->odoo->records['account.payment']);
        $this->assertSame([['inbound', 22, 200.0], ['outbound', 24, 200.0]], array_map(static fn (array $one): array => [$one['payment_type'], $one['journal_id'], (float) $one['amount']], $payments));
        $this->assertSame([0.0, 0.0], array_values(array_column($this->odoo->records['account.move.line'], 'amount_residual_currency')));
        $this->assertCount(5, $this->odoo->writes());
        $this->assertSame([], array_filter($this->odoo->records['account.move'], static fn (array $move): bool => $move['move_type'] !== 'entry'));
    }

    private function look(int $times = 1): void
    {
        for ($time = 0; $time < $times; $time++) {
            $this->artisan('odoo:note-money')->assertSuccessful();
            app(TellingRun::class)->run();
            $this->travel(11)->minutes();
        }
    }

    private function commissionInvoice(string $net, string $tax): void
    {
        DB::table('legal_entity_commission_invoices')->insert([
            'series_key' => 'S', 'number' => 1, 'settlement_id' => 3, 'settlement_reference' => 'SET-3', 'seller_id' => 8, 'seller_is' => 'seller', 'legal_entity_id' => 1, 'formatted' => 'S-C000001',
            'currency' => 'SAR', 'charged' => 0, 'given_back' => 0, 'net_amount' => $net, 'tax_percent' => 10, 'tax_amount' => $tax, 'total_amount' => (float) $net + (float) $tax,
            'issuer' => '{}', 'recipient' => '{}', 'allocated_at' => now(),
        ]);
    }

    private function statement(string $toPay, string $status, int $company = 1): void
    {
        DB::table('profile_statements')->insert([
            'reference' => 'CR-1', 'profile_id' => 9, 'legal_entity_id' => $company, 'currency' => 'SAR', 'after_entry_id' => 0, 'until_entry_id' => 1, 'to_pay' => $toPay, 'status' => $status,
            'approved_at' => now(), 'paid_on' => $status === 'paid' ? now()->toDateString() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payout(int $id, string $amount, string $status = 'paid'): void
    {
        // The ledger believes the label of a payout where the seller has sold in that money.
        DB::table('order_item_commissions')->insert(['seller_id' => 8, 'seller_is' => 'seller', 'currency' => 'SAR']);
        DB::table('vendor_ledger_entries')->insert([
            'id' => $id, 'seller_id' => 8, 'seller_is' => 'seller', 'entry_type' => 'payout', 'debit' => $amount, 'credit' => 0, 'status' => $status, 'currency' => 'SAR', 'legal_entity_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function topUp(string $amount): void
    {
        DB::table('payment_requests')->insert(['id' => 'top-1', 'payment_amount' => $amount, 'currency_code' => 'SAR', 'payment_method' => 'myfatoorah', 'is_paid' => 1]);
        DB::table('wallet_transactions')->insert(['id' => 40, 'user_id' => 5, 'transaction_type' => 'add_fund', 'credit' => $amount, 'admin_bonus' => 10, 'legal_entity_id' => 1, 'storefront_country' => 'SA']);
        DB::table('wallet_top_ups')->insert(['payment_request_id' => 'top-1', 'user_id' => 5, 'wallet_transaction_id' => 40, 'created_at' => now()]);
    }
}
