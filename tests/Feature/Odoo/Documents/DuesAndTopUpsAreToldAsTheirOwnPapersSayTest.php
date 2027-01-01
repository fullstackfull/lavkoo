<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\WritesDuesOfAShop;
use Tests\TestCase;

class DuesAndTopUpsAreToldAsTheirOwnPapersSayTest extends TestCase
{
    use BuildsOdooDocuments;
    use WritesDuesOfAShop;

    private const DUES = [
        DocumentWrites::CREATE_COMMISSION_INVOICE, DocumentWrites::POST_COMMISSION_INVOICE, DocumentWrites::CREATE_CREATOR_BILL, DocumentWrites::POST_CREATOR_BILL,
        DocumentWrites::CREATE_PAYOUT, DocumentWrites::POST_PAYOUT, DocumentWrites::MATCH_PAYOUT,
    ];

    private const TOP_UPS = [DocumentWrites::CREATE_TOP_UP, DocumentWrites::POST_TOP_UP, DocumentWrites::MATCH_TOP_UP];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->buildTheBooksOfDues();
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

    public function test_what_waited_goes_on_by_itself_the_next_day_once_it_was_set(): void
    {
        $this->open(...self::DUES);
        $this->setting(OdooDomain::Commissions, 'commission_journal', 0);
        $this->commissionInvoice(net: '50', tax: '5');
        $this->look(times: 3);
        $this->assertSame(DocumentWaits::NO_JOURNAL, OdooDocument::query()->sole()->reason);
        $this->setting(OdooDomain::Commissions, 'commission_journal', 31);

        $this->travel(1)->days();
        $this->look();

        $this->assertSame('posted', $this->theOnly('account.move')['state']);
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
}
