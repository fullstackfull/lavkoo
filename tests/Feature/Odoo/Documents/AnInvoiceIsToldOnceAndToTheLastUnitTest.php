<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooInstallation;
use App\Models\Odoo\OdooScopeRow;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\MoveLines;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\Installation;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class AnInvoiceIsToldOnceAndToTheLastUnitTest extends TestCase
{
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
    }

    public function test_with_everything_off_nothing_is_read_sent_or_written_down(): void
    {
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);

        $this->tell();

        $this->assertSame([], $this->odoo->writes());
        $this->assertSame(0, OdooDocument::query()->count());
    }

    /** @return iterable<string, array{0: bool, 1: bool}> */
    public static function howPricesAreKept(): iterable
    {
        yield 'tax on top here, on top there' => [false, false];
        yield 'tax on top here, in the price there' => [false, true];
        yield 'tax in the price here, on top there' => [true, false];
        yield 'tax in the price here, in the price there' => [true, true];
    }

    #[DataProvider('howPricesAreKept')]
    public function test_a_hundred_and_ten_is_a_hundred_and_a_tax_of_ten(bool $isInThePriceHere, bool $isInThePriceThere): void
    {
        $this->taxedAt('10', isInThePriceThere: $isInThePriceThere);
        $this->open(DocumentWrites::CREATE_INVOICE);
        $isInThePriceHere
            ? $this->sold(lines: [['price' => 110]], as: ['order_amount' => 110, 'tax_model' => 'include'])
            : $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);

        $this->tell();

        $invoice = $this->theOnly('account.move');
        $this->assertMoney('100', $invoice['amount_untaxed']);
        $this->assertMoney('10', $invoice['amount_tax']);
        $this->assertMoney('110', $invoice['amount_total']);
        $this->assertSame(['invoicing.create_invoice'], $this->sent());
        $this->assertSame(DocumentState::Draft, OdooDocument::query()->sole()->state);
    }

    public function test_discounts_of_the_order_and_delivery_come_to_the_total_of_the_order(): void
    {
        // Goods 3 x 10 less 1 and 1 x 20; coupon 7; delivery 9; tax of ten in every price: 29 + 20 - 7 + 9 = 51.
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(
            lines: [['price' => 10, 'qty' => 3, 'discount' => 1], ['price' => 20, 'product_id' => 2]],
            as: ['order_amount' => 51, 'discount_amount' => 7, 'shipping_cost' => 9, 'tax_model' => 'include'],
        );
        $this->taxedAt('10', isInThePriceThere: true);

        $this->tell();

        $invoice = $this->theOnly('account.move');
        $this->assertMoney('51', $invoice['amount_total']);
        $pieces = array_sum(array_map(static fn (array $line): int => $line[2]['product_id'] === 71 ? $line[2]['quantity'] : 0, $invoice['invoice_line_ids']));
        $this->assertSame(3, $pieces);
        $this->assertSame([71, 71, 72, 90], array_map(static fn (array $line): int => $line[2]['product_id'], $invoice['invoice_line_ids']));
    }

    public function test_three_decimals_of_a_dinar_are_kept_and_the_rate_is_the_one_of_the_order(): void
    {
        // 4 stored at 0.3075 is 1.230 dinars; the tax of ten in it leaves 1.118 and 0.112.
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 4]], as: ['order_amount' => 4, 'currency_code' => 'KWD', 'currency_rate' => '0.3075', 'tax_model' => 'include']);

        $this->odoo->decimals = 3;
        $this->tell();

        $invoice = $this->theOnly('account.move');
        $this->assertMoney('1.118', $invoice['amount_untaxed']);
        $this->assertMoney('0.112', $invoice['amount_tax']);
        $this->assertSame(2, $invoice['currency_id']);
    }

    public function test_ten_in_three_pieces_is_two_at_one_price_and_one_a_unit_dearer(): void
    {
        $this->assertSame([['quantity' => 2, 'price_unit' => '3.33'], ['quantity' => 1, 'price_unit' => '3.34']], MoveLines::exactPrices(amount: Money::of('10'), quantity: 3, decimals: 2));
        $this->assertSame([['quantity' => 4, 'price_unit' => '2.50']], MoveLines::exactPrices(amount: Money::of('10'), quantity: 4, decimals: 2));
        $this->assertSame([['quantity' => 1, 'price_unit' => '0.333'], ['quantity' => 2, 'price_unit' => '0.334']], MoveLines::exactPrices(amount: Money::of('1.001'), quantity: 3, decimals: 3));
        $this->assertSame([['quantity' => 2, 'price_unit' => '0.00']], MoveLines::exactPrices(amount: Money::zero(), quantity: 2, decimals: 2));
    }

    public function test_a_line_that_is_told_as_two_comes_to_its_tax_when_each_is_rounded_by_itself(): void
    {
        for ($units = 1; $units <= 200; $units++) {
            $net = Money::of($units)->dividedBy(100);
            $tax = $net->times('0.15')->round(2);
            foreach ([2, 3, 7] as $quantity) {
                $parts = MoveLines::exactPrices(amount: $net, quantity: $quantity, decimals: 2, tax: $tax);
                $amounts = array_map(static fn (array $part): Money => Money::of($part['price_unit'])->times($part['quantity']), $parts);
                $this->assertTrue(Money::sum($amounts)->equals($net));
                $this->assertSame($quantity, array_sum(array_column($parts, 'quantity')));
            }
        }
        $this->assertSame([['quantity' => 2, 'price_unit' => '0.34'], ['quantity' => 1, 'price_unit' => '0.35']], MoveLines::exactPrices(amount: Money::of('1.03'), quantity: 3, decimals: 2, tax: Money::of('0.15')));
    }

    public function test_told_ten_times_with_lost_answers_it_is_one_invoice(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->odoo->nextWrites = ['lost_after', 'lost_after'];

        for ($time = 0; $time < 10; $time++) {
            $this->tell();
        }

        $this->assertSame('posted', $this->theOnly('account.move')['state']);
        $this->assertSame(['account.move.create', 'account.move.action_post'], $this->odoo->writes());
        $document = OdooDocument::query()->sole();
        $this->assertSame(DocumentState::Posted, $document->state);
        $this->assertNotNull($document->number);
        $this->assertMoney('110', $document->amount_open);
    }

    public function test_an_answer_that_was_lost_before_it_reached_odoo_waits_for_a_person_and_sends_no_second_invoice(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->odoo->nextWrites = ['lost_before'];

        for ($time = 0; $time < 3; $time++) {
            $this->tell();
        }

        $this->assertSame(1, $this->odoo->countCalls('create'));
        $this->assertSame([], $this->odoo->records['account.move'] ?? []);
    }

    public function test_an_order_told_in_one_stream_gets_no_second_invoice_from_a_narrower_one_opened_later(): void
    {
        $narrow = OdooScopeRow::query()->findOrFail($this->scope->id);
        $wide = $this->openOdooScope(account: $this->account, legalEntityId: 1);
        $this->setUpBooksOf($wide);
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->openIn($wide, DocumentWrites::CREATE_INVOICE);
        $narrow->update(['is_open' => false]);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tell();
        $this->assertCount(1, $this->odoo->records['account.move']);

        $narrow->update(['is_open' => true]);
        $this->tell();
        $this->assertCount(1, $this->odoo->records['account.move']);
        $this->assertSame([$wide->id], OdooEvent::query()->where('domain', 'invoicing')->distinct()->pluck('scope_id')->all());

        // The stream it was told in is closed: a person says what becomes of it.
        OdooScopeRow::query()->whereKey($wide->id)->update(['is_open' => false]);
        $this->tell();
        $this->assertCount(1, $this->odoo->records['account.move']);
        $last = OdooEvent::query()->where('domain', 'invoicing')->latest('id')->first();
        $this->assertSame([null, OdooEvent::NEEDS_PERSON, 'told_in_another_stream'], [$last->scope_id, $last->state, $last->reason]);

        // An order that was told nowhere goes to the narrower one.
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10], id: 101);
        $this->tell(101);
        $this->assertCount(2, $this->odoo->records['account.move']);
    }

    public function test_order_a_hundred_of_two_shops_in_one_odoo_are_two_invoices(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tell();

        // The other shop has a database of its own, in which nothing was ever told.
        foreach (['odoo_events', 'odoo_writes', 'odoo_documents'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('odoo_links')->where('local_type', 'order')->delete();
        OdooInstallation::query()->update(['code' => 'OTHER']);
        Installation::forget();
        $this->tell();

        $references = array_column($this->odoo->records['account.move'], 'ref');
        $this->assertCount(2, array_unique($references));
        $this->assertStringEndsWith('-ORDER-100', $references[0]);
    }

    public function test_the_invoice_odoo_made_of_the_sale_is_tied_and_none_is_made(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tie($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order', 900);
        $made = $this->odoo->put('account.move', $this->aMove(total: '110'));

        $this->tell();

        $this->assertSame([], $this->odoo->writes());
        $document = OdooDocument::query()->sole();
        $this->assertSame($made, $document->odoo_id);
    }

    public function test_an_invoice_waits_while_a_line_of_its_tied_sale_is_not_tied(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10], ['price' => 50, 'tax' => 5]], as: ['order_amount' => 165, 'total_tax_amount' => 15]);
        $this->tie($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order', 900);
        $this->tie($this->scope, new LocalRef(type: 'order', id: '100', line: '1000'), 'sale.order.line', 901);

        $this->tell();
        $this->assertSame([], $this->odoo->writes());
        $this->assertWaits(DocumentWaits::SALE_LINE_NOT_TIED);

        $this->tie($this->scope, new LocalRef(type: 'order', id: '100', line: '1001'), 'sale.order.line', 902);
        foreach ([903 => [-5, 1], 904 => [-5, 0], 901 => [100, 1]] as $line => [$price, $quantity]) {
            $this->odoo->put('sale.order.line', ['order_id' => 900, 'name' => "Discount\nREF", 'price_unit' => $price, 'product_uom_qty' => $quantity], $line);
        }
        $this->travel(11)->minutes();
        $this->tell();

        $lines = array_column($this->theOnly('account.move')['invoice_line_ids'], 2);
        $this->assertSame([[[6, 0, [901]]], [[6, 0, [902]]], [[6, 0, [903]]]], array_column($lines, 'sale_line_ids'));
        $this->assertEquals(['Discount', 0], [$lines[2]['name'], $lines[2]['price_unit']]);
    }

    public function test_an_invoice_there_that_says_another_amount_is_not_tied_and_no_second_one_is_made(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tie($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order', 900);
        $this->odoo->put('account.move', $this->aMove(total: '109'));

        $this->tell();

        $this->assertWaits(DocumentWaits::DIFFERS_THERE);
    }

    public function test_posting_is_an_ability_of_its_own_and_asks_a_person_unless_the_scope_says_otherwise(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->setting(OdooDomain::Invoicing, 'post_without_asking', null);

        $this->tell();
        $this->assertSame('draft', $this->theOnly('account.move')['state']);
        $asked = OdooApproval::query()->sole();
        $this->assertSame([DocumentWrites::POST_INVOICE, 'SAR'], [$asked->name, $asked->currency]);
        $this->assertMoney('110', $asked->amount);

        $this->assertTrue(app(Approvals::class)->decide($asked->id, isGiven: true, adminId: 1));
        $this->travel(11)->minutes();
        $this->tell();
        $this->assertSame('posted', $this->theOnly('account.move')['state']);

        $this->setting(OdooDomain::Invoicing, 'post_without_asking', true);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10], id: 101);
        $this->tell(order: 101);
        $this->assertSame(['posted', 'posted'], array_values(array_column($this->odoo->records['account.move'], 'state')));
    }

    public function test_a_draft_a_person_changed_in_odoo_is_not_posted(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10]);
        $this->tell();
        $this->odoo->put('account.move', ['amount_total' => 120.0], $this->theOnly('account.move')['id']);
        $this->open(DocumentWrites::POST_INVOICE);

        $this->tell();

        $this->assertSame(['invoicing.create_invoice'], $this->sent());
        $this->assertSame(DocumentState::Differs, OdooDocument::query()->sole()->state);
    }

    public function test_a_price_that_a_tax_on_top_cannot_say_is_never_posted_a_unit_away(): void
    {
        // Five with a tax of ten in it is 4.55 and 0.45. On top of 4.55 Odoo comes to 0.46, and no other price comes to five either.
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['price' => 5]], as: ['order_amount' => 5, 'tax_model' => 'include']);

        $this->tell();

        $this->assertSame(['invoicing.create_invoice'], $this->sent());
        $this->assertSame(DocumentState::Differs, OdooDocument::query()->sole()->state);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function whatIsNotKnown(): iterable
    {
        yield 'no issuer is named' => [['settings' => ['issuer' => null]], DocumentWaits::NO_ISSUER];
        yield 'no journal is named' => [['settings' => ['sale_journal' => null]], DocumentWaits::NO_JOURNAL];
        yield 'no currency is frozen' => [['order' => ['currency_code' => null]], DocumentWaits::CURRENCY_NOT_FROZEN];
        yield 'the currency is not in odoo' => [['order' => ['currency_code' => 'OMR']], DocumentWaits::CURRENCY_NOT_THERE];
        yield 'the parts do not come to the total' => [['order' => ['order_amount' => 111]], DocumentWaits::DOES_NOT_ADD_UP];
        yield 'the goods are of a seller' => [['order' => ['seller_is' => 'seller']], DocumentWaits::SELLER_POLICY_NOT_SET];
        yield 'the order is of another company' => [['order' => ['legal_entity_id' => 2]], DocumentWaits::COMPANY_IS_ANOTHER];
        yield 'the customer is not tied' => [['order' => ['customer_id' => 6]], DocumentWaits::CUSTOMER_NOT_TIED];
        yield 'the product is not tied' => [['line' => ['product_id' => 9]], DocumentWaits::PRODUCT_NOT_TIED];
        yield 'the tax is not what was charged' => [['line' => ['tax' => 9, 'price' => 101]], DocumentWaits::TAX_IS_NOT_WHAT_WAS_CHARGED];
    }

    /** @param array<string, mixed> $but */
    #[DataProvider('whatIsNotKnown')]
    public function test_what_is_not_known_waits_with_its_reason_and_sends_nothing(array $but, string $reason): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        foreach ($but['settings'] ?? [] as $name => $value) {
            $this->setting(OdooDomain::Invoicing, $name, $value);
        }
        $line = ($but['line'] ?? []) + ['price' => 100, 'tax' => 10];
        $this->sold(lines: [$line], as: ($but['order'] ?? []) + ['order_amount' => 110, 'total_tax_amount' => $line['tax']]);

        $this->tell();

        $this->assertWaits($reason);
    }

    public function test_a_tax_nobody_decided_is_not_zero_and_the_invoice_waits(): void
    {
        $this->mock(SaysTheTaxOfALine::class)->shouldReceive('of')->andReturnNull();
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100]], as: ['order_amount' => 100]);

        $this->tell();

        $this->assertWaits(DocumentWaits::TAX_NOT_DECIDED);
    }

    public function test_an_order_that_is_no_sale_yet_a_marketplace_order_and_one_before_the_start_are_left_alone(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE);
        $lines = [['price' => 100, 'tax' => 10]];
        $this->sold(lines: $lines, as: ['order_amount' => 110, 'total_tax_amount' => 10, 'payment_status' => 'unpaid', 'order_status' => 'pending'], id: 1);
        $this->sold(lines: $lines, as: ['order_amount' => 110, 'total_tax_amount' => 10, 'payment_method' => 'marketplace_prepaid'], id: 2);
        $this->sold(lines: $lines, as: ['order_amount' => 110, 'total_tax_amount' => 10, 'created_at' => '2025-12-31 09:00:00'], id: 3);

        foreach ([1, 2, 3] as $order) {
            $this->tell(order: $order);
        }

        $this->assertSame([], $this->odoo->writes());
        $this->assertSame(0, OdooDocument::query()->count());
    }

    public function test_the_day_is_the_day_of_the_market(): void
    {
        config(['app.timezone' => 'UTC']);
        $this->open(DocumentWrites::CREATE_INVOICE);
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10, 'created_at' => '2026-06-30 22:30:00']);

        $this->tell();

        $this->assertSame('2026-07-01', $this->theOnly('account.move')['invoice_date']);
    }

    private function assertWaits(string $reason): void
    {
        $this->assertSame([], $this->odoo->writes());
        $document = OdooDocument::query()->sole();
        $this->assertSame([DocumentState::Waiting, $reason], [$document->state, $document->reason]);
    }

    /** @return array<string, mixed> */
    private function aMove(string $total): array
    {
        return [
            'move_type' => 'out_invoice', 'state' => 'draft', 'company_id' => 1, 'currency_id' => 1, 'partner_id' => 50, 'amount_total' => (float) $total,
            'invoice_line_ids.sale_line_ids.order_id' => 900,
        ];
    }
}
