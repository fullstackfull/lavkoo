<?php

namespace Tests\Support;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentSwitches;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Orders of a shop and an Odoo in memory, for the documents. The country, the tax and its rate are made up. */
trait BuildsOdooDocuments
{
    use BuildsAuditLogTable;

    protected PlaysOdooForDocuments $odoo;

    /** @var list<string> */
    protected array $tablesOfTheShop = [
        'orders', 'order_details', 'order_payment_shares', 'order_status_histories', 'order_edit_histories', 'refund_requests', 'refund_transactions', 'business_settings',
        'legal_entity_invoice_numbers', 'legal_entity_credit_notes', 'wallet_transactions', 'payment_requests', 'cancellation_returns', 'myfatoorah_refunds', 'myfatoorah_payment_attempts',
        'bnpl_attempt_operations', 'bnpl_payment_attempts', 'wallet_top_ups', 'offline_payments',
    ];

    protected function buildOdooDocuments(): void
    {
        $this->buildAuditLogTable();
        $structure = json_decode((string) file_get_contents(base_path('tests/Fixtures/whole-shop-structure.json')), associative: true)['tables'];
        foreach ([...$this->tablesOfTheShop, 'odoo_documents'] as $table) {
            Schema::dropIfExists($table);
            if (isset($structure[$table])) {
                Schema::create($table, static fn (Blueprint $blueprint) => self::columnsOf(blueprint: $blueprint, columns: $structure[$table]['columns']));
            }
        }
        (require database_path('migrations/2027_07_04_100000_create_the_odoo_documents.php'))->up();
        clearWebConfigCacheKeys();

        $this->odoo = new PlaysOdooForDocuments();
        foreach ([ReadsOdoo::class, LinkBook::class, PolicyBook::class] as $contract) {
            $this->app->instance($contract, $this->odoo);
        }
        $this->odoo->put(model: 'res.currency', values: ['name' => 'SAR'], id: 1);
        $this->odoo->put(model: 'res.currency', values: ['name' => 'KWD'], id: 2);
        $this->odoo->settings = ['invoicing.issuer' => 'odoo', 'invoicing.sale_journal' => 7, 'invoicing.shipping_product' => 90, 'invoicing.guest_partner' => 60, 'returns.credit_note_journal' => 7];
        $this->odoo->link(new LocalRef(type: 'customer', id: '5'), 'res.partner', 50);
        foreach ([1, 2, 3] as $product) {
            $this->odoo->link(new LocalRef(type: 'product', id: (string) $product), 'product.product', 70 + $product);
        }
    }

    protected function scope(int $id = 1, ?int $company = 1, string $installation = 'shop-a', string $country = 'SA'): OdooScope
    {
        return new OdooScope(id: $id, installation: $installation, accountId: 1, database: 'db', companyId: 10, legalEntityId: $company, storefrontCountry: $country);
    }

    protected function open(string ...$abilities): void
    {
        foreach ($abilities as $ability) {
            app(DocumentSwitches::class)->set(ability: $ability, scope: $this->scope(), isOn: true);
        }
    }

    protected function happened(string $name, int|string $id, string $type = 'order', OdooDomain $domain = OdooDomain::Invoicing): ShopEvent
    {
        return new ShopEvent(domain: $domain, name: $name, of: new LocalRef(type: $type, id: (string) $id), storefrontCountry: 'SA', legalEntityId: 1);
    }

    /** @param string $rate the made-up rate every line is taxed at */
    protected function taxedAt(string $rate, bool $isInThePriceThere = false, int $taxThere = 15): void
    {
        $this->odoo->taxes[$taxThere] = ['rate' => $rate, 'included' => $isInThePriceThere];
        $this->app->instance(SaysTheTaxOfALine::class, new class ($rate, $isInThePriceThere, $taxThere) implements SaysTheTaxOfALine {
            public function __construct(private readonly string $rate, private readonly bool $isIn, private readonly int $id)
            {
            }

            public function of(OdooScope $scope, PaidOrder $order, PaidLine $line, LocalRef $ref): ?LineTax
            {
                $net = $line->paid->times(100)->dividedBy(Money::of(100)->plus($this->rate), scale: 12)->round($order->decimals);

                return new LineTax(net: (string) $net, tax: (string) $line->paid->minus($net), odooTaxIds: [$this->id], isInThePriceThere: $this->isIn);
            }
        });
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<string, mixed> $as
     */
    protected function sold(array $lines, array $as = [], int $id = 100): int
    {
        DB::table('orders')->insert($as + [
            'id' => $id, 'customer_id' => 5, 'is_guest' => 0, 'order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery', 'order_amount' => 0,
            'order_type' => 'default_type', 'seller_is' => 'admin', 'seller_id' => 1, 'storefront_country' => 'SA', 'currency_code' => 'SAR', 'currency_rate' => 1, 'legal_entity_id' => 1,
            'tax_model' => 'exclude', 'created_at' => '2026-06-15 09:00:00', 'updated_at' => '2026-06-15 09:00:00',
        ]);
        foreach ($lines as $place => $line) {
            DB::table('order_details')->insert($line + [
                'id' => $id * 10 + $place, 'order_id' => $id, 'product_id' => 1, 'seller_id' => 1, 'qty' => 1, 'price' => 0, 'discount' => 0, 'tax' => 0, 'tax_model' => $as['tax_model'] ?? 'exclude',
                'variant' => '', 'product_details' => json_encode(['name' => 'Cream']), 'delivery_status' => 'delivered', 'created_at' => '2026-06-15 09:00:00', 'updated_at' => '2026-06-15 09:00:00',
            ]);
        }

        return $id;
    }

    /** @return array<string, mixed> */
    protected function theOnly(string $model, string $type = 'out_invoice'): array
    {
        $found = array_values(array_filter($this->odoo->records[$model] ?? [], static fn (array $record): bool => $model !== 'account.move' || $record['move_type'] === $type));
        $this->assertCount(1, $found);

        return $found[0];
    }

    protected function assertMoney(string $expected, mixed $actual): void
    {
        $this->assertTrue(is_numeric($actual) && Money::of($actual)->equals($expected), "expected {$expected}, got " . var_export($actual, true));
    }

    /** @param array<string, string> $columns */
    private static function columnsOf(Blueprint $blueprint, array $columns): void
    {
        foreach ($columns as $name => $written) {
            [$type, $default] = array_pad(explode('=', $written, 2), 2, null);
            [$type, $length] = array_pad(explode(':', $type, 2), 2, null);
            if ($type === 'id') {
                $blueprint->id();
                continue;
            }
            $column = match ($type) {
                'decimal' => $blueprint->decimal($name, 30, 12),
                'integer' => $blueprint->bigInteger($name),
                'flag' => $blueprint->boolean($name),
                'moment' => $blueprint->dateTime($name),
                'date' => $blueprint->date($name),
                default => $length === null ? $blueprint->text($name) : $blueprint->string($name, (int) $length),
            };
            $column->nullable();
            if ($default !== null) {
                $column->default($default);
            }
        }
    }
}
