<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Models\OdooDocument;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Choices\NamesOfTheBooks;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Entries\Accounts;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Engine\HearingRun;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StandsDocumentsOnTheLab;
use Tests\Support\WritesDuesOfAShop;
use Tests\Support\WritesEntriesOfAShop;
use Tests\TestCase;

/** The same story in 17, 18 and 19. By itself it runs on the simulator; `StandsDocumentsOnTheLab` says how to run it on a real test Odoo. */
class TheDocumentsStandInEveryReleaseTest extends TestCase
{
    use StandsDocumentsOnTheLab;
    use WritesDuesOfAShop;
    use WritesEntriesOfAShop;

    private const EVERY_WRITE_OF_AN_ORDER = [
        DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE,
        DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND,
    ];

    /** @return array<string, array{0: string}> */
    public static function releases(): array
    {
        return ['19.0' => ['19.0'], '18.0' => ['18.0'], '17.0' => ['17.0']];
    }

    #[DataProvider('releases')]
    public function test_an_order_is_invoiced_paid_and_half_given_back(string $release): void
    {
        $this->standOnTheLab($release);
        $this->open(...self::EVERY_WRITE_OF_AN_ORDER);
        $this->sold(lines: [['product_id' => 9, 'price' => 50, 'qty' => 2, 'tax' => 10]], as: self::ofJuly(['order_amount' => 110, 'total_tax_amount' => 10]));

        $this->tellUntilItIsQuiet();

        $invoice = $this->documentOf(DocumentKind::Invoice);
        $this->assertSame([DocumentState::Posted, null], [$invoice->state, $invoice->reason]);
        $this->assertMoney('110', $invoice->amount_total);
        $this->assertMoney('10', $invoice->amount_tax);
        $this->assertSame([DocumentState::Posted, null], [$this->documentOf(DocumentKind::Payment)->state, $this->documentOf(DocumentKind::Payment)->reason]);
        $this->assertMoney('0', $this->inOdoo($invoice)['amount_residual']);

        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, on: '2026-07-12 09:00:00');
        $this->tellUntilItIsQuiet();

        $note = $this->documentOf(DocumentKind::CreditNote);
        $this->assertSame([DocumentState::Posted, null], [$note->state, $note->reason]);
        $this->assertMoney('55', $note->amount_total);
        $this->assertMoney('5', $note->amount_tax);
        $this->assertSame([DocumentState::Posted, null], [$this->documentOf(DocumentKind::Refund)->state, $this->documentOf(DocumentKind::Refund)->reason]);
        $this->assertMoney('0', $this->inOdoo($note)['amount_residual']);

        $before = $this->sent();
        $this->tellUntilItIsQuiet();
        $this->assertSame($before, $this->sent());
    }

    #[DataProvider('releases')]
    public function test_what_is_paid_in_odoo_comes_back_as_paid(string $release): void
    {
        $this->standOnTheLab($release);
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['product_id' => 9, 'price' => 100, 'tax' => 10]], as: self::ofJuly(['order_amount' => 110, 'total_tax_amount' => 10]));
        $this->tellUntilItIsQuiet();
        $this->assertMoney('110', $this->documentOf(DocumentKind::Invoice)->amount_open);

        $this->open(DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);
        $this->tellUntilItIsQuiet();
        OdooPolicy::query()->where('domain', OdooDomain::Invoicing->value)->update(['direction' => SyncDirection::Both->value]);
        app(HearingRun::class)->run(evenIfNotDue: true);

        $this->assertMoney('0', $this->documentOf(DocumentKind::Invoice)->amount_open);
    }

    #[DataProvider('releases')]
    public function test_three_decimals_are_kept_or_the_draft_is_left_alone(string $release): void
    {
        $this->standOnTheLab($release, company: 'gulf');
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['product_id' => 9, 'price' => 1.235, 'qty' => 3, 'tax' => 0.371]], as: self::ofJuly(['order_amount' => 4.076, 'total_tax_amount' => 0.371, 'currency_code' => 'KWD']));

        $this->tellUntilItIsQuiet();

        $invoice = $this->documentOf(DocumentKind::Invoice);
        // 17 rounds a price to two decimals until its setting for prices is raised: 1.24, and the invoice to 4.092.
        $this->assertSame($release === '17.0' ? DocumentState::Differs : DocumentState::Posted, $invoice->state);
        $this->assertMoney($release === '17.0' ? '4.092' : '4.076', $invoice->amount_total);
    }

    #[DataProvider('releases')]
    public function test_a_price_with_the_tax_in_it_comes_to_the_same(string $release): void
    {
        $this->standOnTheLab($release);
        $this->taxedAt('10', isInThePriceThere: true, taxThere: $this->lab['taxes']['north.sale.included']);
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['product_id' => 9, 'price' => 5, 'tax' => 0.45, 'tax_model' => 'include']], as: self::ofJuly(['order_amount' => 5, 'total_tax_amount' => 0.45, 'tax_model' => 'include']));

        $this->tellUntilItIsQuiet();

        $invoice = $this->documentOf(DocumentKind::Invoice);
        $this->assertSame([DocumentState::Posted, null], [$invoice->state, $invoice->reason]);
        $this->assertMoney('5', $invoice->amount_total);
        $this->assertMoney('0.45', $invoice->amount_tax);
    }

    #[DataProvider('releases')]
    public function test_a_top_up_a_commission_and_a_creator_are_told_and_settled(string $release): void
    {
        $this->standOnTheLab($release);
        $this->buildTheBooksOfDues();
        $this->open(
            DocumentWrites::CREATE_COMMISSION_INVOICE, DocumentWrites::POST_COMMISSION_INVOICE, DocumentWrites::CREATE_CREATOR_BILL, DocumentWrites::POST_CREATOR_BILL,
            DocumentWrites::CREATE_PAYOUT, DocumentWrites::POST_PAYOUT, DocumentWrites::MATCH_PAYOUT, DocumentWrites::CREATE_TOP_UP, DocumentWrites::POST_TOP_UP, DocumentWrites::MATCH_TOP_UP,
        );
        $this->commissionInvoice(net: '50', tax: '5');
        $this->statement(toPay: '20.5', status: 'paid');
        $this->topUp(amount: '200', customer: 6);

        $this->look(times: 4);

        $documents = OdooDocument::query()->get();
        $this->assertSame([], $documents->whereNotNull('reason')->pluck('reason', 'kind')->all());
        $this->assertSame([DocumentState::Posted->value], $documents->map(static fn (OdooDocument $document): string => $document->state->value)->unique()->values()->all());
        $bill = $documents->firstWhere('ref_type', 'creator_statement');
        $this->assertNotNull($bill, $documents->pluck('ref_type')->implode(', '));
        $this->assertMoney('0', $this->inOdoo($bill)['amount_residual']);
        $payments = $documents->where('odoo_model', 'account.payment');
        $this->assertCount(3, $payments);
        $this->assertSame([true], array_values(array_unique(array_map(
            static fn (RemoteRecord $payment): bool => $payment->values['is_reconciled'],
            $this->there('account.payment', [['id', 'in', $payments->pluck('odoo_id')->map(intval(...))->values()->all()]], ['is_reconciled']),
        ))));
    }

    #[DataProvider('releases')]
    public function test_a_day_of_the_tills_is_one_paid_invoice_and_a_ticket_is_corrected_by_itself(string $release): void
    {
        $this->standOnTheLab($release);
        $this->setting(OdooDomain::Invoicing, 'tills', OrdersOfAScope::BY_THE_SESSION);
        $this->setting(OdooDomain::Invoicing, 'guest_partner', $this->lab['partners']['customer']);
        $this->open(DocumentWrites::CREATE_TILL_INVOICE, DocumentWrites::POST_TILL_INVOICE, ...self::EVERY_WRITE_OF_AN_ORDER);
        foreach ([101 => 100, 102 => 50] as $id => $net) {
            $this->sold(lines: [['product_id' => 9, 'price' => $net, 'tax' => $net / 10]], id: $id, as: self::ofJuly([
                'order_type' => 'POS', 'payment_method' => 'cash', 'customer_id' => 0, 'order_amount' => $net * 1.1, 'total_tax_amount' => $net / 10, 'updated_at' => now(),
            ]));
        }
        $this->look(times: 3);

        $invoice = $this->documentOf(DocumentKind::TillSession);
        $this->assertSame([DocumentState::Posted, null], [$invoice->state, $invoice->reason]);
        $this->assertMoney('165', $invoice->amount_total);
        $this->assertMoney('0', $this->inOdoo($invoice)['amount_residual']);

        $this->givenBack(id: 7, order: 102, line: 1020, amount: '55', on: '2026-07-12 09:00:00');
        $this->look(times: 4);

        $note = $this->documentOf(DocumentKind::CreditNote);
        $this->assertSame([DocumentState::Posted, null], [$note->state, $note->reason]);
        $this->assertMoney('0', $this->inOdoo($note)['amount_residual']);
    }

    #[DataProvider('releases')]
    public function test_the_invoice_of_a_sale_is_counted_on_the_sale(string $release): void
    {
        $this->standOnTheLab($release);
        $this->open(...self::EVERY_WRITE_OF_AN_ORDER);
        $this->tie($this->scope, new LocalRef(type: 'product', id: '10'), 'product.product', $this->lab['products']['lipstick_variants'][0]);
        $this->sold(lines: [['product_id' => 10, 'price' => 55, 'qty' => 2, 'discount' => 10, 'tax' => 10]], as: self::ofJuly(['order_amount' => 110, 'total_tax_amount' => 10]));
        [$sale, $line] = $this->saleInOdoo(goods: $this->lab['products']['lipstick_variants'][0], quantity: 2, price: '55', discount: '-10');
        $this->tie($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order', $sale);

        $this->tellUntilItIsQuiet();
        $this->assertSame('sale_line_not_tied', $this->documentOf(DocumentKind::Invoice)->reason);
        $this->assertSame(['to invoice', []], $this->saleSays($sale));

        $this->tie($this->scope, new LocalRef(type: 'order', id: '100', line: '1000'), 'sale.order.line', $line);
        $this->tellUntilItIsQuiet();
        $invoice = $this->documentOf(DocumentKind::Invoice);
        $this->assertSame([DocumentState::Posted, null], [$invoice->state, $invoice->reason]);
        $this->assertSame(['invoiced', [$invoice->odoo_id]], $this->saleSays($sale));

        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, on: '2026-07-12 09:00:00');
        $this->tellUntilItIsQuiet();
        $note = $this->documentOf(DocumentKind::CreditNote);
        $this->assertSame([DocumentState::Posted, null], [$note->state, $note->reason]);
        $this->assertMoney('0', $this->inOdoo($note)['amount_residual']);
        // Odoo takes what was credited off what was invoiced, so goods billed when ordered stand as one piece to invoice again.
        $this->assertSame(['to invoice', [$invoice->odoo_id, $note->odoo_id]], $this->saleSays($sale));
    }

    #[DataProvider('releases')]
    public function test_what_was_chosen_is_written_by_the_names_odoo_gives(string $release): void
    {
        $this->standOnTheLab($release);
        $books = app(NamesOfTheBooks::class);
        $customer = $this->lab['partners']['customer'];
        $books->read(scope: $this->scope, guestChosen: $customer);
        $called = $books->of(scope: $this->scope)[NamesOfTheBooks::GUESTS][$customer];
        $books->read(scope: $this->scope, guest: mb_strtoupper(mb_substr($called, 1)));
        $names = $books->of(scope: $this->scope);
        $this->assertSame($called, $names[NamesOfTheBooks::GUESTS][$customer]);
        $this->assertArrayHasKey($this->lab['taxes']['north.sale.excluded'], $names[NamesOfTheBooks::SALE_TAXES]);
        $this->assertSame([], array_keys(array_filter($names, static fn (array $list): bool => $list === [])), 'every list has something to choose from');
        $this->assertArrayHasKey($this->lab['products']['shipping'], $names[NamesOfTheBooks::SERVICES]);
        $this->assertArrayHasKey($this->lab['taxes']['north.purchase.excluded'], $names[NamesOfTheBooks::TAXES]);

        [$cashBox, $rider] = array_slice(array_keys($this->accountsThatHoldNoPartner()), 0, 2);
        $this->setting(OdooDomain::Payments, DocumentChoices::ENTRY_JOURNAL, array_key_first($names[NamesOfTheBooks::ENTRY_JOURNALS]));
        $this->setting(OdooDomain::Payments, DocumentChoices::ACCOUNT, [Accounts::CASH_BOX => $cashBox, Accounts::RIDER_CASH => $rider]);
        $this->setting(OdooDomain::Payments, DocumentChoices::RIDERS, DocumentChoices::SERVICE);
        $this->open(DocumentWrites::CREATE_RIDER_CASH, DocumentWrites::POST_RIDER_CASH);
        $this->marketsSellIn(['SA' => 'SAR']);
        $this->byARider(id: 1, type: 'cash_in_hand', amount: '75.25');

        $this->look(times: 3);

        $entry = $this->documentOf(DocumentKind::Entry);
        $this->assertSame([DocumentState::Posted, null], [$entry->state, $entry->reason]);
        $lines = collect($this->there('account.move.line', [['move_id', '=', $entry->odoo_id]], ['account_id', 'debit', 'credit']))
            ->mapWithKeys(static fn (RemoteRecord $line): array => [OdooAnswer::id(record: $line, field: 'account_id') => [(float) $line->values['debit'], (float) $line->values['credit']]])->all();
        ksort($lines);
        $expected = [$cashBox => [75.25, 0.0], $rider => [0.0, 75.25]];
        ksort($expected);
        $this->assertSame($expected, $lines);
    }

    #[DataProvider('releases')]
    public function test_a_sale_for_a_seller_its_return_and_what_is_passed_on(string $release): void
    {
        $this->standOnTheLab($release);
        $this->buildTheBooksOfDues();
        $purchases = collect($this->there('account.journal', [['company_id', '=', $this->scope->companyId], ['type', '=', 'purchase']], ['type']))->first()->ref->id;
        $this->setting(OdooDomain::Invoicing, DocumentChoices::SELLER_SALES, DocumentChoices::AGENT);
        $this->setting(OdooDomain::Invoicing, 'agent_product', $this->lab['products']['shipping']);
        $this->setting(OdooDomain::Commissions, 'seller_share_product', $this->lab['products']['shipping']);
        $this->setting(OdooDomain::Commissions, 'seller_share_journal', $purchases);
        $this->open(...self::EVERY_WRITE_OF_AN_ORDER);
        $this->open(DocumentWrites::CREATE_SELLER_BILL, DocumentWrites::POST_SELLER_BILL);
        $this->sold(lines: [['product_id' => 9, 'price' => 50, 'qty' => 2, 'tax' => 10]], as: self::ofJuly([
            'seller_is' => 'seller', 'seller_id' => 8, 'shipping_responsibility' => 'inhouse_shipping', 'order_amount' => 121, 'total_tax_amount' => 11, 'shipping_cost' => 10,
        ]));
        $this->tellUntilItIsQuiet();

        $receipt = $this->documentOf(DocumentKind::Invoice);
        $this->assertSame([DocumentState::Posted, null], [$receipt->state, $receipt->reason]);
        $this->assertSame('out_receipt', $this->there('account.move', [['id', '=', $receipt->odoo_id]], ['move_type'])[0]->values['move_type']);
        $this->assertMoney('121', $receipt->amount_total);
        $this->assertMoney('1', $receipt->amount_tax);
        $this->assertSame([DocumentState::Posted, null], [$this->documentOf(DocumentKind::Payment)->state, $this->documentOf(DocumentKind::Payment)->reason]);
        $this->assertMoney('0', $this->inOdoo($receipt)['amount_residual']);

        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1, on: '2026-07-12 09:00:00');
        $this->tellUntilItIsQuiet();
        $note = $this->documentOf(DocumentKind::CreditNote);
        $this->assertSame([DocumentState::Posted, null], [$note->state, $note->reason]);
        $this->assertMoney('0', $note->amount_tax);
        $this->assertMoney('0', $this->inOdoo($note)['amount_residual']);

        $this->settlementOfASeller(rows: [['order_earning', '110', '0'], ['refund', '0', '55'], ['commission_charge', '0', '11']]);
        $this->look(times: 3);
        $bill = $this->documentOf(DocumentKind::SellerEarning);
        $this->assertSame([DocumentState::Posted, null], [$bill->state, $bill->reason]);
        $this->assertMoney('55', $bill->amount_total);
    }

    /** @return array<int, true> accounts an entry may use without naming anybody */
    private function accountsThatHoldNoPartner(): array
    {
        $ofTheCompany = app(ReadsOdoo::class)->has($this->scope, 'account.account', ['company_ids']) ? ['company_ids', 'in', [$this->scope->companyId]] : ['company_id', '=', $this->scope->companyId];

        return collect($this->there('account.account', [$ofTheCompany, ['account_type', '=', 'asset_current']], ['code']))->mapWithKeys(static fn (RemoteRecord $account): array => [$account->ref->id => true])->all();
    }

    /** @return array{0: int, 1: int} a confirmed sale and the line of its goods, as the part of the orders leaves them: a discount is a line of its own */
    private function saleInOdoo(int $goods, int $quantity, string $price, string $discount): array
    {
        $odoo = app(OdooClient::class);
        $taxes = app(ReadsOdoo::class)->has($this->scope, 'sale.order.line', ['tax_ids']) ? 'tax_ids' : 'tax_id';
        $account = $this->account->fresh();
        $of = ['allowed_company_ids' => [$this->scope->companyId]];
        $odoo->change($account, 'sale.order', 'create', [], [
            'partner_id' => $this->lab['partners']['customer'], 'company_id' => $this->scope->companyId, 'client_order_ref' => $reference = 'DOC-' . bin2hex(random_bytes(6)),
            'order_line' => array_map(
                fn (array $line): array => [0, 0, $line + [$taxes => [[6, 0, [$this->lab['taxes']['north.sale.excluded']]]]]],
                [['product_id' => $goods, 'product_uom_qty' => $quantity, 'price_unit' => $price], ['product_id' => $this->lab['products']['shipping'], 'product_uom_qty' => 1, 'price_unit' => $discount]],
            ),
        ], $of);
        $sale = $this->there('sale.order', [['client_order_ref', '=', $reference]], ['order_line'])[0];
        $odoo->change($account, 'sale.order', 'action_confirm', [$sale->ref->id], [], $of);

        return [$sale->ref->id, $sale->values['order_line'][0]];
    }

    /** @return array{0: string, 1: list<int>} */
    private function saleSays(int $sale): array
    {
        $there = $this->there('sale.order', [['id', '=', $sale]], ['invoice_status', 'invoice_ids'])[0]->values;
        sort($there['invoice_ids']);

        return [$there['invoice_status'], $there['invoice_ids']];
    }

    /** @param array<string, mixed> $as */
    private static function ofJuly(array $as): array
    {
        return $as + ['customer_id' => 6, 'created_at' => '2026-07-10 09:00:00', 'updated_at' => '2026-07-10 09:00:00'];
    }

    /** What one turn posted is heard by the next, as the clock of the shop does it. */
    private function tellUntilItIsQuiet(): void
    {
        foreach (range(1, 3) as $turn) {
            $this->tell();
            $this->travel(11)->minutes();
        }
    }

    private function documentOf(DocumentKind $kind): OdooDocument
    {
        return OdooDocument::query()->where('kind', $kind)->sole();
    }

    /** @return array<string, mixed> */
    private function inOdoo(OdooDocument $document): array
    {
        return $this->there($document->odoo_model, [['id', '=', $document->odoo_id]], ['state', 'amount_residual', 'payment_state', 'date', 'invoice_date'])[0]->values;
    }
}
