<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Profile\ProfileStatement;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Profiles\Commission\CommissionStatements;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Profiles\CommissionTestCase;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\WritesDuesOfAShop;

/** A sale somebody earned on, half of one line of it sent back: the customer, the shop and the person each come to the same figures in Odoo as here. */
class APartOfACreatorsOrderComesBackTest extends CommissionTestCase
{
    use BuildsOdooDocuments;
    use WritesDuesOfAShop;

    private const COMPANY = 1;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2027_07_04_100000_create_the_odoo_documents', ...array_map(static fn (string $file): string => basename($file, '.php'), $this->migrationsOfDues)] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        // The whole shop holds one row of everything; the books of this test begin empty.
        foreach (['odoo_installations', 'odoo_connections', 'odoo_databases', 'odoo_shapes', 'odoo_scopes', 'odoo_policies', 'odoo_stops', 'odoo_links', 'odoo_events', 'odoo_writes', 'odoo_conflicts', 'odoo_approvals', 'odoo_documents', 'order_payment_shares', 'refund_transactions', 'myfatoorah_refunds', 'bnpl_attempt_operations', 'wallet_transactions', 'cancellation_returns'] as $table) {
            DB::table($table)->delete();
        }
        $this->buildOdooEngine();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.legal_entities.enabled' => true]);
        DB::table('legal_entities')->updateOrInsert(['id' => self::COMPANY], ['legal_name' => 'A company of the test', 'country' => 'SA', 'status' => 1]);
        $this->connectTo(isSeventeen: false);
        $this->taxedAt('10');
        $this->setOdooPolicy($this->scope, OdooDomain::Commissions, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => ['post_without_asking' => true, 'creator_journal' => 31, 'creator_product' => 91, 'creator_taxes' => 'none']]);
        $this->setting(OdooDomain::Payments, 'journal.creator_payout', 26);
        $this->tie($this->scope, new LocalRef(type: 'creator', id: (string) $this->noor->id), 'res.partner', 59);
        $this->tie($this->scope, new LocalRef(type: 'product', id: (string) WholeShop::IN_HOUSE_PRODUCT), 'product.product', 79);
        $this->open(...array_diff(array_map(static fn ($write): string => $write->name, app(DocumentWrites::class)->operations()), [DocumentWrites::CREATE_TILL_INVOICE]));
    }

    public function test_the_invoice_the_note_the_money_back_and_the_next_statement_agree(): void
    {
        $this->real();
        [$order, $twoPieces] = $this->soldAndPaid();
        $this->delivered($order);
        $this->approvedOf($order);
        $first = $this->statementThatIsPaid();
        $this->tellAll($order);

        // One of the two pieces comes back after the person was paid for both.
        $refund = $this->refunded($order, $twoPieces, 49.5);
        DB::table('refund_transactions')->insert(['order_id' => $order, 'refund_id' => $refund, 'amount' => 49.5, 'payment_method' => 'cash', 'created_at' => now(), 'updated_at' => now()]);
        [$second] = $this->soldAndPaid();
        $this->delivered($second);
        $this->approvedOf($second);
        $next = $this->statementThatIsPaid();

        $this->assertSame([15.0, 10.5], [(float) $first->to_pay, (float) $next->to_pay], 'a tenth of 150, then the same less a tenth of 45');
        $this->assertTheBooksAddUp();

        $this->tellAll($order, $second);

        $this->assertSame(['in_invoice' => [10.5, 15.0], 'out_invoice' => [170.5, 170.5], 'out_refund' => [49.5]], $this->totals('account.move', 'move_type', 'amount_total'));
        $this->assertSame(['inbound' => [170.5, 170.5], 'outbound' => [10.5, 15.0, 49.5]], $this->totals('account.payment', 'payment_type', 'amount'));
        $this->assertSame([59], collect($this->odoo->records['account.move'])->where('move_type', 'in_invoice')->pluck('partner_id')->unique()->values()->all());
    }

    protected function sold(array $lines, float $coupon = 0, ?array $credits = null, array $more = [], string $currency = 'SAR', bool $write = true): array
    {
        return parent::sold($lines, $coupon, $credits, $more, $currency, $write);
    }

    /** @return list<int> the order and its lines: 90 and 60 for goods, 5 for the delivery and a tenth of tax on all of it */
    private function soldAndPaid(): array
    {
        $sold = $this->sold([[2, 50, 10, 9], [1, 60, 0, 6]], more: [
            'legal_entity_id' => self::COMPANY, 'order_amount' => 170.5, 'init_order_amount' => 170.5, 'total_tax_amount' => 15.5, 'payment_method' => 'cash_on_delivery', 'currency_rate' => 1,
            'edit_due_amount' => 0, 'edit_return_amount' => 0, 'included_tax_amount' => 0, 'tax_model' => 'exclude', 'is_shipping_free' => 0, 'deliveryman_charge' => 0,
        ]);
        DB::table('order_details')->where('order_id', $sold[0])->update(['variant' => '']);

        return $sold;
    }

    private function tellAll(int ...$orders): void
    {
        foreach ([...$orders, ...$orders] as $order) {
            $this->tell($order);
            $this->look();
        }
    }

    private function statementThatIsPaid(): ProfileStatement
    {
        $statements = app(CommissionStatements::class);
        $statement = $statements->draw($this->noor, 'SAR', self::COMPANY, self::ASKS);
        $this->secondSays(true);
        $statements->writeThatItWasPaid($statement->fresh(), now(), 'By the bank', self::ASKS);
        $this->secondSays(true);

        return $statement->fresh();
    }

    /** @return array<string, list<float>> */
    private function totals(string $model, string $by, string $amount): array
    {
        return collect($this->odoo->records[$model])->where($by, '!=', 'entry')->groupBy($by)->map(static fn ($rows): array => $rows->pluck($amount)->map(static fn (mixed $sum): float => round((float) $sum, 3))->sort()->values()->all())->sortKeys()->all();
    }
}
