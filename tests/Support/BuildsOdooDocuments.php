<?php

namespace Tests\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooWriteRow;
use App\Models\PaymentAttemptRefund;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Odoo\OdooWithBooks;
use Tests\Support\Odoo\OpensOdooScopes;

/** Orders of a shop, the engine as it stands, and an Odoo with books in memory. The tax and its rate are made up. */
trait BuildsOdooDocuments
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use OpensOdooScopes;

    protected OdooWithBooks $odoo;

    protected SalesChannelAccount $account;

    protected OdooScope $scope;

    /** @var list<string> */
    protected array $tablesOfTheShop = [
        'orders', 'order_details', 'order_payment_shares', 'order_status_histories', 'order_edit_histories', 'refund_requests', 'refund_transactions',
        'legal_entity_invoice_numbers', 'legal_entity_credit_notes', 'wallet_transactions', 'payment_requests', 'cancellation_returns', 'myfatoorah_refunds', 'myfatoorah_payment_attempts',
        'bnpl_attempt_operations', 'bnpl_payment_attempts', 'wallet_top_ups', 'offline_payments', 'vendor_ledger_entries', 'order_item_commissions',
        'loyalty_point_transactions', 'delivery_man_transactions', 'delivery_men', 'withdraw_requests', 'vendor_settlements', 'referral_reward_grants',
    ];

    protected function buildOdooDocuments(): void
    {
        $this->buildTheTablesOfTheDocuments();
        $this->connectTo(isSeventeen: false);
    }

    protected function buildTheTablesOfTheDocuments(): void
    {
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $structure = json_decode((string) file_get_contents(base_path('tests/Fixtures/whole-shop-structure.json')), associative: true)['tables'];
        foreach ([...$this->tablesOfTheShop, 'odoo_documents'] as $table) {
            Schema::dropIfExists($table);
            if (isset($structure[$table])) {
                Schema::create($table, static fn (Blueprint $blueprint) => self::columnsOf(blueprint: $blueprint, columns: $structure[$table]['columns']));
            }
        }
        Schema::table('refund_requests', static fn (Blueprint $blueprint) => $blueprint->unsignedInteger('quantity')->nullable());
        (require database_path('migrations/2027_07_04_100000_create_the_odoo_documents.php'))->up();
        array_map(Schema::dropIfExists(...), ['payment_attempt_refunds', 'payment_attempts']);
        $attempts = glob(database_path('migrations/*_create_the_attempts_to_take_a_payment.php'));
        (require $attempts[0])->up();
    }

    /** A payment taken through the engine of payments, and money given back out of it. */
    protected function takenByTheEngine(string $payment, string $attempt, ?int $order = null, string $gateway = 'myfatoorah'): void
    {
        DB::table('payment_attempts')->insert([
            'id' => $attempt, 'payment_request_id' => $payment, 'order_id' => $order, 'market' => 'SA', 'gateway' => $gateway, 'environment' => 'live', 'amount' => '110', 'currency' => 'SAR',
            'channel' => 'web', 'state' => 'collected', 'collected_at' => '2026-06-15 09:00:00', 'created_at' => '2026-06-15 09:00:00', 'updated_at' => '2026-06-15 09:00:00',
        ]);
    }

    /** @param array<string, mixed> $as */
    protected function givenBackByTheEngine(string $id, string $attempt, string $amount, string $askedAs, string $state = 'given_back', array $as = []): void
    {
        PaymentAttemptRefund::query()->create($as + [
            'id' => $id, 'attempt_id' => $attempt, 'asked_as' => $askedAs, 'amount' => $amount, 'currency' => 'SAR', 'state' => $state, 'heard_at' => '2026-07-03 09:00:00',
        ]);
    }

    /** A server of one release, with a scope of its own. */
    protected function connectTo(bool $isSeventeen): void
    {
        $this->odoo = new OdooWithBooks(self::ODOO_HOST, $isSeventeen);
        Http::swap(new HttpFactory());
        $this->odoo->listen();
        $this->odoo->put('ir.config_parameter', ['value' => $isSeventeen ? 'the-uuid-of-seventeen' : 'the-uuid-of-this-database'], 1);
        $this->odoo->put('res.currency', ['name' => 'SAR'], 1);
        $this->odoo->put('res.currency', ['name' => 'KWD'], 2);
        $this->account = $this->odooEngineConnection($isSeventeen ? OdooTransport::XmlRpc : OdooTransport::Json2);
        $this->scope = $this->openOdooScope(account: $this->account, country: 'SA', legalEntityId: 1);
        $this->setUpBooksOf($this->scope);
    }

    /** The policies of the documents with every write still closed, and what the documents name in Odoo. */
    protected function setUpBooksOf(OdooScope $scope): void
    {
        $this->setOdooPolicy($scope, OdooDomain::Invoicing, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => [
            'issuer' => 'odoo', 'sale_journal' => 7, 'shipping_product' => 90, 'guest_partner' => 60, 'post_without_asking' => true,
        ]]);
        $this->setOdooPolicy($scope, OdooDomain::Returns, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => ['post_without_asking' => true]]);
        $this->setOdooPolicy($scope, OdooDomain::Payments, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => [
            'post_without_asking' => true, 'journal' => ['cash_on_delivery' => 21, 'myfatoorah' => 22, 'tabby' => 23, 'wallet' => 24, 'cash' => 25],
        ]]);
        $this->tie($scope, new LocalRef(type: 'customer', id: '5'), 'res.partner', 50);
        foreach ([1, 2, 3] as $product) {
            $this->tie($scope, new LocalRef(type: 'product', id: (string) $product), 'product.product', 70 + $product);
        }
    }

    protected function tie(OdooScope $scope, LocalRef $local, string $model, int $id): void
    {
        app(LinkBook::class)->tie($scope, $local, new RemoteRef(model: $model, id: $id));
    }

    protected function open(string ...$writes): void
    {
        $this->openIn($this->scope, ...$writes);
    }

    protected function openIn(OdooScope $scope, string ...$writes): void
    {
        foreach (app(DocumentWrites::class)->operations() as $operation) {
            if (in_array($operation->name, $writes, true)) {
                $policy = OdooPolicy::query()->where('scope_id', $scope->id)->where('domain', $operation->domain->value)->sole();
                $policy->update(['operations' => array_values(array_unique([...($policy->operations ?? []), $operation->name]))]);
            }
        }
    }

    protected function setting(OdooDomain $domain, string $name, mixed $value): void
    {
        $policy = OdooPolicy::query()->where('scope_id', $this->scope->id)->where('domain', $domain->value)->sole();
        $settings = $policy->settings;
        data_set($settings, $name, $value);
        $policy->update(['settings' => $settings]);
    }

    /** The documents of an order are asked for, each time anew, and the engine works off all that waits. */
    protected function tell(int $order = 100): void
    {
        app(RecordsMoney::class)->askAgain(orderId: $order);
        app(TellingRun::class)->run();
    }

    /** @return list<string> the names of the writes that were done, in the order they were first asked for */
    protected function sent(): array
    {
        return OdooWriteRow::query()->whereIn('state', [OdooWriteRow::DONE, OdooWriteRow::FOUND])->orderBy('id')->pluck('name')->all();
    }

    /** @param string $rate the made-up rate every line is taxed at */
    protected function taxedAt(string $rate, bool $isInThePriceThere = false, int $taxThere = 15): void
    {
        if (isset($this->odoo)) {
            $this->odoo->taxes[$taxThere] = ['rate' => $rate, 'included' => $isInThePriceThere];
        }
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

    /** Money the desk gave back on a line of an order. */
    protected function givenBack(int $id, int $order, int $line, string $amount, ?int $quantity = null, string $by = 'cash', string $on = '2026-07-01 09:00:00'): void
    {
        DB::table('refund_requests')->insert([
            'id' => $id, 'order_id' => $order, 'order_details_id' => $line, 'status' => 'refunded', 'amount' => $amount, 'quantity' => $quantity, 'customer_id' => 5, 'created_at' => $on, 'updated_at' => $on,
        ]);
        DB::table('refund_transactions')->insert(['refund_id' => $id, 'order_id' => $order, 'payment_method' => $by, 'amount' => $amount, 'created_at' => $on, 'updated_at' => $on]);
    }

    /** @param array<int, string> $covered what a payment paid of each order */
    protected function paidThrough(string $payment, array $covered, string $way = 'myfatoorah', string $currency = 'SAR', string $by = 'gateway'): void
    {
        $all = (string) array_sum($covered);
        if ($by === 'gateway') {
            DB::table('payment_requests')->insert(['id' => $payment, 'payment_amount' => $all, 'currency_code' => $currency, 'payment_method' => $way, 'is_paid' => 1]);
        }
        foreach ($covered as $order => $amount) {
            DB::table('order_payment_shares')->insert([
                'order_id' => $order, 'payment_type' => $by, 'payment_id' => $payment, 'payment_amount' => $all, 'payment_currency' => $currency, 'covered_amount' => $amount,
                'covered_before' => 0, 'covered_in_all' => $all, 'created_at' => '2026-06-15 09:00:00',
            ]);
        }
    }

    /** @return array<string, mixed> */
    protected function theOnly(string $model, string $type = 'out_invoice'): array
    {
        $found = array_values(array_filter(array_map(static fn (array $record, int $id): array => $record + ['id' => $id], $this->odoo->records[$model] ?? [], array_keys($this->odoo->records[$model] ?? [])), static fn (array $record): bool => $model !== 'account.move' || $record['move_type'] === $type));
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
