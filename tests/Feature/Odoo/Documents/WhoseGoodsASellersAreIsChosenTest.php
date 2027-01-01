<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Choices\CostOfGoods;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\WritesDuesOfAShop;
use Tests\TestCase;

class WhoseGoodsASellersAreIsChosenTest extends TestCase
{
    use BuildsOdooDocuments;
    use WritesDuesOfAShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->buildTheBooksOfDues();
        $this->taxedAt('10');
        $this->setting(OdooDomain::Invoicing, 'agent_product', 95);
        $this->setOdooPolicy($this->scope, OdooDomain::Commissions, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => [
            'post_without_asking' => true, 'seller_goods_journal' => 33, 'seller_goods_product' => 93, 'seller_goods_taxes' => 'none', 'seller_share_journal' => 34, 'seller_share_product' => 94,
        ]]);
        $this->tie($this->scope, new LocalRef(type: 'seller', id: '8'), 'res.partner', 58);
        $this->open(
            DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE, DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT,
            DocumentWrites::CREATE_SELLER_BILL, DocumentWrites::POST_SELLER_BILL,
        );
    }

    public function test_goods_our_company_sells_are_on_our_invoice_with_our_tax(): void
    {
        $this->choose(DocumentChoices::PRINCIPAL);
        $this->aSaleOfTheSeller();

        $this->tell();

        $invoice = $this->theOnly('account.move');
        $this->assertSame('posted', $invoice['state']);
        $this->assertMoney('121', $invoice['amount_total']);
        $this->assertMoney('11', $invoice['amount_tax']);
    }

    public function test_money_taken_for_a_seller_is_no_sale_of_ours_and_the_delivery_we_make_is(): void
    {
        $this->choose(DocumentChoices::AGENT);
        $this->aSaleOfTheSeller();

        $this->tell();

        $receipt = $this->theOnly('account.move', 'out_receipt');
        $this->assertSame([[95, [], 110.0], [90, [15], 10.0]], $this->linesOf($receipt));
        $this->assertMoney('121', $receipt['amount_total']);
        $this->assertMoney('1', $receipt['amount_tax']);
        $this->assertCount(1, $this->odoo->records['account.payment']);
    }

    public function test_the_delivery_a_seller_makes_is_passed_on_too(): void
    {
        $this->choose(DocumentChoices::AGENT);
        $this->aSaleOfTheSeller(as: ['shipping_responsibility' => 'sellerwise_shipping']);

        $this->tell();

        $this->assertMoney('0', $this->theOnly('account.move', 'out_receipt')['amount_tax']);
    }

    public function test_what_comes_back_of_it_lowers_what_is_passed_on(): void
    {
        $this->choose(DocumentChoices::AGENT);
        $this->aSaleOfTheSeller();
        $this->tell();
        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);

        $this->tell();

        $note = $this->theOnly('account.move', 'out_refund');
        $this->assertSame([[95, [], 55.0]], $this->linesOf($note));
        $this->assertSame('posted', $note['state']);
    }

    public function test_a_rule_for_one_seller_comes_before_the_rule_for_all(): void
    {
        $this->setting(OdooDomain::Invoicing, DocumentChoices::SELLER_SALES_OF, ['8' => DocumentChoices::AGENT]);
        $this->aSaleOfTheSeller();
        $this->aSaleOfTheSeller(id: 101, as: ['seller_id' => 9]);

        $this->tell();
        $this->tell(101);

        $this->assertNotEmpty($this->theOnly('account.move', 'out_receipt'));
        $this->assertSame([DocumentWaits::SELLER_POLICY_NOT_SET, '9'], array_values(OdooDocument::query()->where('order_id', 101)->where('kind', DocumentKind::Invoice)->sole()->only(['reason', 'reason_about'])));

        $this->choose(DocumentChoices::PRINCIPAL);
        $this->tell(101);
        $this->assertMoney('121', $this->theOnly('account.move')['amount_total']);
    }

    public function test_a_ticket_of_such_a_seller_is_not_on_the_invoice_of_the_day(): void
    {
        $this->choose(DocumentChoices::AGENT);
        $this->setting(OdooDomain::Invoicing, 'tills', OrdersOfAScope::BY_THE_SESSION);
        $this->open(DocumentWrites::CREATE_TILL_INVOICE);
        $this->aSaleOfTheSeller(as: ['order_type' => 'POS', 'updated_at' => now()]);

        $this->look();

        $this->assertSame([], array_filter($this->odoo->records['account.move'] ?? [], static fn (array $move): bool => $move['move_type'] !== 'entry'));
        $this->assertSame(DocumentWaits::TICKET_OF_A_SELLER, OdooDocument::query()->where('kind', DocumentKind::Invoice)->sole()->reason);
    }

    public function test_a_settlement_is_a_bill_for_the_goods_and_neither_for_the_commission_nor_for_fees(): void
    {
        $this->choose(DocumentChoices::PRINCIPAL);
        $this->settlementOfASeller(rows: [['order_earning', '300', '0'], ['refund', '0', '55.5'], ['discount_share', '5', '0'], ['commission_charge', '0', '30'], ['penalty', '0', '9']]);
        $this->odoo->nextWrites = ['lost_after', 'lost_after'];

        $this->look(times: 10);

        $bill = $this->theOnly('account.move', 'in_invoice');
        $this->assertSame(['posted', 58, 33, 'SET-3', [[93, [], 249.5]]], [$bill['state'], $bill['partner_id'], $bill['journal_id'], $bill['invoice_origin'], $this->linesOf($bill)]);
    }

    public function test_as_an_agent_it_is_what_is_passed_on(): void
    {
        $this->choose(DocumentChoices::AGENT);
        $this->settlementOfASeller(rows: [['order_earning', '0', '12.5']]);

        $this->look();

        $bill = $this->theOnly('account.move', 'in_refund');
        $this->assertSame([34, [[94, [], 12.5]]], [$bill['journal_id'], $this->linesOf($bill)]);
    }

    public function test_a_settlement_nobody_agreed_to_or_chose_for_is_not_told(): void
    {
        $this->settlementOfASeller(rows: [['order_earning', '300', '0']]);
        $this->look();
        $this->assertSame(DocumentWaits::SELLER_POLICY_NOT_SET, OdooDocument::query()->where('kind', DocumentKind::SellerEarning)->sole()->reason);

        $this->choose(DocumentChoices::PRINCIPAL);
        DB::table('vendor_settlements')->update(['approved_at' => null, 'status' => 'calculated']);
        $this->travel(1)->days();
        $this->look();
        $this->assertSame([], $this->odoo->records['account.move'] ?? []);
    }

    public function test_the_cost_of_goods_is_booked_by_one_of_the_two(): void
    {
        $costs = app(CostOfGoods::class);
        $this->assertFalse($costs->isBookedByTheStock(component: 'cogs', legalEntityId: 1));

        $this->setting(OdooDomain::Invoicing, DocumentChoices::COST_OF_GOODS, DocumentChoices::BY_THE_STOCK);
        $this->assertTrue($costs->isBookedByTheStock(component: 'cogs', legalEntityId: 1));
        $this->assertFalse($costs->isBookedByTheStock(component: 'cogs', legalEntityId: 2));
        $this->assertFalse($costs->isBookedByTheStock(component: 'inbound_freight', legalEntityId: 1));

        DB::table('odoo_installations')->update(['is_on' => false]);
        $this->assertFalse(app(CostOfGoods::class)->isBookedByTheStock(component: 'cogs', legalEntityId: 1));
    }

    private function choose(string $answer): void
    {
        $this->setting(OdooDomain::Invoicing, DocumentChoices::SELLER_SALES, $answer);
    }

    /** Two pieces at 50 and 10 for the delivery, and a tenth of tax on both. @param array<string, mixed> $as */
    private function aSaleOfTheSeller(int $id = 100, array $as = []): void
    {
        $this->sold(lines: [['price' => 50, 'qty' => 2, 'tax' => 10]], as: $as + [
            'seller_is' => 'seller', 'seller_id' => 8, 'order_amount' => 121, 'total_tax_amount' => 11, 'shipping_cost' => 10, 'shipping_responsibility' => 'inhouse_shipping',
        ], id: $id);
    }

    /** @return list<array{0: int, 1: list<int>, 2: float}> the product, the taxes and the net of every line */
    private function linesOf(array $move): array
    {
        return array_map(static fn (array $line): array => [$line[2]['product_id'], $line[2]['tax_ids'][0][2], round($line[2]['quantity'] * (float) $line[2]['price_unit'], 2)], $move['invoice_line_ids']);
    }
}
