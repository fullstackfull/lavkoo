<?php

namespace Tests\Feature\TestWorld;

use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\TestWorld\Goods;
use Database\Seeders\TestWorld\Ledgers;
use Database\Seeders\TestWorld\MarketGoods;
use Database\Seeders\TestWorld\MarketPeople;
use Database\Seeders\TestWorld\MarketProfile;
use Database\Seeders\TestWorld\MarketSales;
use Database\Seeders\TestWorld\MarketStage;
use Database\Seeders\TestWorld\PlatformWorld;
use Database\Seeders\TestWorld\Rows;
use Database\Seeders\TestWorld\WorldSize;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What the seeder of the test world writes for a market, before it meets a real schema: a scenario is judged by whether the books still agree, so they have to agree to begin with.
 *
 * Every table is made here out of the columns of the first row that is written to it, so the numbers are read back and no schema is described a second time.
 */
class AnInventedMarketAddsUpTest extends TestCase
{
    private const NUMBERED_BY_ITS_WRITER = 'payment_requests';

    /** @var array<string, true> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false]);
        $this->startOver();
        CarbonImmutable::setTestNow('2026-12-26 12:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public static function everyMarket(): array
    {
        return array_combine(MarketProfile::codes(), array_map(static fn (string $code): array => [$code], MarketProfile::codes()));
    }

    #[DataProvider('everyMarket')]
    public function test_every_order_every_ledger_and_every_shelf_adds_up(string $code): void
    {
        $this->build(code: $code, seed: 7);
        $market = MarketProfile::of($code);
        $coins = static fn (mixed $amount): int => (int) round((float) $amount * 10 ** $market->decimals);
        $lines = DB::table('order_details')->get()->groupBy('order_id');

        foreach (DB::table('orders')->get() as $order) {
            $goods = $lines[$order->id]->sum(static fn (object $line): int => $coins($line->price) * $line->qty - $coins($line->discount));
            $this->assertSame($coins($order->order_amount), $goods - $coins($order->discount_amount) + $coins($order->total_tax_amount) + $coins($order->shipping_cost) - $coins($order->extra_discount), "order {$order->id}");
            $this->assertSame($market->currency, $order->currency_code);
        }

        $this->assertBooksAgree(table: 'wallet_transactions', person: 'user_id', in: 'credit', out: 'debit', held: DB::table('users')->pluck('wallet_balance', 'id'), coins: $coins);
        $this->assertBooksAgree(table: 'loyalty_point_transactions', person: 'user_id', in: 'credit', out: 'debit', held: DB::table('users')->pluck('loyalty_point', 'id'), coins: $coins);
        $this->assertShelvesAgree();
        $this->assertGreaterThan(4, DB::table('orders')->distinct()->count('order_status'));
        $this->assertGreaterThan(0, DB::table('orders')->where('order_type', 'POS')->count());
        $this->assertGreaterThan(0, DB::table('refund_transactions')->count());
    }

    public function test_one_seed_is_one_world_and_another_seed_is_another(): void
    {
        $first = $this->build(code: 'KW', seed: 7);
        $this->assertSame($first, $this->build(code: 'KW', seed: 7));
        $this->assertNotSame($first, $this->build(code: 'KW', seed: 8));
    }

    private function assertBooksAgree(string $table, string $person, string $in, string $out, Collection $held, Closure $coins): void
    {
        $moved = DB::table($table)->get()->groupBy($person)->map(static fn (Collection $rows): int => $rows->sum(static fn (object $row): int => $coins($row->{$in}) - $coins($row->{$out})));

        $this->assertNotEmpty($moved);
        foreach ($held as $id => $balance) {
            $this->assertSame($moved[$id] ?? 0, $coins($balance), "{$table} of customer {$id}");
            $this->assertGreaterThanOrEqual(0, $coins($balance));
        }
    }

    private function assertShelvesAgree(): void
    {
        $received = DB::table('stock_movements')->where('type', '!=', 'sale')->groupBy('product_id')->selectRaw('product_id, sum(qty_change) as units')->pluck('units', 'product_id');
        $sold = DB::table('order_details')->where('is_stock_decreased', 1)->groupBy('product_id')->selectRaw('product_id, sum(qty) as units')->pluck('units', 'product_id');

        foreach (DB::table('products')->get(['id', 'current_stock']) as $product) {
            $this->assertSame((int) ($received[$product->id] ?? 0) - (int) ($sold[$product->id] ?? 0), (int) $product->current_stock, "product {$product->id}");
            $this->assertGreaterThanOrEqual(0, $product->current_stock);
        }
    }

    /** @return string what was written, as one mark */
    private function build(string $code, int $seed): string
    {
        $this->startOver();
        session(['system_default_currency_info' => (object) ['code' => 'SAR']]);
        DB::table('attributes')->insert([['name' => 'Size'], ['name' => 'Colour']]);
        DB::table('admin_roles')->insert(array_map(static fn (string $name): array => ['name' => $name], array_keys(PlatformWorld::STAFF_ROLES)));
        DB::table('brands')->insert(array_map(static fn (string $name): array => ['name' => $name], array_keys(Goods::BRANDS)));
        foreach (Goods::SHELVES as $slug => $shelf) {
            DB::table('categories')->insert([['slug' => $slug], ...array_map(static fn (array $kind): array => ['slug' => $slug . '-' . Str::slug($kind[0])], $shelf['goods'])]);
        }

        $rows = new Rows();
        $stage = new MarketStage(market: MarketProfile::of($code), size: WorldSize::Small, seed: $seed, rows: $rows, now: CarbonImmutable::now(), company: 1, companyName: 'Invented', companyOnPaper: '{}', warehouse: 1, passwordHash: 'x');
        $stage->sendingCosts = [1 => $stage->market->priceOf(18), 2 => $stage->market->priceOf(35)];
        $ledgers = new Ledgers($stage);
        $goods = new MarketGoods($stage);
        $sales = new MarketSales(stage: $stage, ledgers: $ledgers);

        (new MarketPeople($stage))->build();
        $goods->stock();
        $sales->sell(vat: 1, taxSetup: 1);
        $sales->finish();
        $goods->writeWhatIsLeft();
        $ledgers->write();
        $rows->writeAll();

        return md5(implode('|', array_map(static fn (string $table): string => $table . DB::table($table)->get()->toJson(), array_keys($this->made))));
    }

    private function startOver(): void
    {
        DB::purge('sqlite');
        Cache::flush();
        $this->made = [];

        DB::connection()->beforeExecuting(function (string $query): void {
            if (preg_match('/^insert (?:or \w+ )?into "(\w+)" \(([^)]+)\)/', $query, $named) === 1) {
                $this->make(table: $named[1], columns: explode(', ', str_replace('"', '', $named[2])));
            } elseif (preg_match('/ from "(\w+)"/', $query, $named) === 1) {
                $this->make(table: $named[1], columns: ['id', 'name', 'slug']);
            }
        });
    }

    private function make(string $table, array $columns): void
    {
        $database = DB::connection()->getPdo();

        if (!isset($this->made[$table])) {
            $database->exec("create table \"{$table}\" (" . ($table === self::NUMBERED_BY_ITS_WRITER ? 'id' : 'id integer primary key') . ')');
            $this->made[$table] = true;
        }
        $known = array_column($database->query("pragma table_info(\"{$table}\")")->fetchAll(), 'name');
        foreach (array_diff($columns, $known) as $column) {
            $database->exec("alter table \"{$table}\" add column \"{$column}\"");
        }
    }
}
