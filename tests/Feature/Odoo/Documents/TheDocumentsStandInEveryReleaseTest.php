<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Engine\HearingRun;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StandsDocumentsOnTheLab;
use Tests\Support\WritesDuesOfAShop;
use Tests\TestCase;

/** The same story in 17, 18 and 19. By itself it runs on the simulator; `StandsDocumentsOnTheLab` says how to run it on a real test Odoo. */
class TheDocumentsStandInEveryReleaseTest extends TestCase
{
    use StandsDocumentsOnTheLab;
    use WritesDuesOfAShop;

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
