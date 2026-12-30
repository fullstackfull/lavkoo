<?php

namespace App\Services\TestWorld;

use App\Services\Marketplace\ReconciliationService;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\MultiCountryMode;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Whether the books and the shelves of the platform agree with themselves: the platform's own read-only proofs, and what none of them asks.
 *
 * It reads and writes nothing. A difference is counted and never explained away, so that running it before and after a scenario says what the scenario broke.
 */
final class WorldReconciliation
{
    /** The proofs the platform has already, each by the command an operator runs. */
    private const PROOFS = [
        'Orders, payments, settlements and refunds agree' => ['orders:reconcile', []],
        'Every wallet and point is the sum of its ledger' => ['wallet:reconcile', ['--ledger' => 'both']],
        'The recorded tax rows are the tax of their orders' => ['orders:tax-rows-reconcile', []],
        'Every hold on stock has an open order behind it' => ['monitoring:reconcile-stock', []],
    ];

    /** Money of a market, by its table: the column, and where the market of the row is read. */
    private const MONEY = [
        'orders' => ['order_amount', 'total_tax_amount', 'shipping_cost', 'discount_amount', 'admin_commission'], 'order_details' => ['price', 'discount', 'tax'], 'order_transactions' => ['order_amount', 'seller_amount', 'admin_commission', 'tax'],
        'refund_transactions' => ['amount'], 'wallet_transactions' => ['credit', 'debit', 'balance'],
    ];

    public function __construct(private readonly ReconciliationService $sellers, private readonly StorefrontCurrency $currencies, private readonly MultiCountryMode $countries)
    {
    }

    /** @return list<array{check: string, compared: int, differences: int, first: string}> */
    public function run(): array
    {
        return [...$this->proofs(), ...$this->sellerBooks(), ...$this->shelves(), ...$this->money(), ...$this->owners()];
    }

    /**
     * The amounts a sale is stored with that have more decimals than their currency has coins. The checkout keeps what it computed (owner decision 1), so this is
     * no difference: it is said how many rows there are and how far their amounts are from the coin beside them, all together.
     *
     * @return list<array{table: string, currency: string, compared: int, rows: int, distance: string}>
     */
    public function finerThanTheCoin(): array
    {
        $found = [];

        foreach (self::MONEY as $table => $columns) {
            foreach (DB::table($table)->whereNotNull('currency_code')->distinct()->pluck('currency_code') as $currency) {
                $decimals = $this->currencies->decimalsOf($currency);
                $distance = implode(' + ', array_map(static fn (string $column): string => "ABS(COALESCE({$column}, 0) - ROUND(COALESCE({$column}, 0), {$decimals}))", $columns));
                $finer = DB::table($table)->where('currency_code', $currency)->selectRaw("COUNT(*) AS compared, SUM(({$distance}) > 0) AS finer, SUM({$distance}) AS distance")->first();
                $found[] = ['table' => $table, 'currency' => $currency, 'compared' => (int) $finer->compared, 'rows' => (int) $finer->finer, 'distance' => bcadd((string) $finer->distance, '0', 6)];
            }
        }

        return $found;
    }

    private function proofs(): array
    {
        $found = [];

        foreach (self::PROOFS as $check => [$command, $options]) {
            $exit = Artisan::call($command, $options);
            $said = array_filter(explode("\n", Artisan::output()), static fn (string $line): bool => preg_match('/\| (FAIL|WARN) |^(Short|Over|Without rows): [1-9]/', $line) === 1);
            $found[] = $this->answer(check: "{$check} ({$command})", compared: 1, differences: $exit === 0 ? 0 : max(1, count($said)), first: $exit === 0 ? '' : trim((string) preg_replace('/\s{2,}/', ' ', (string) reset($said))));
        }

        return $found;
    }

    private function sellerBooks(): array
    {
        return array_map(fn (array $proof): array => $this->answer(
            check: $proof['label'],
            compared: (int) $proof['checked'],
            differences: count($proof['discrepancies']),
            first: $proof['discrepancies'] === [] ? '' : json_encode($proof['discrepancies'][0]),
        ), $this->sellers->run());
    }

    private function shelves(): array
    {
        $received = "SELECT product_id, SUM(qty_change) AS units FROM stock_movements WHERE type <> 'sale' AND (reference_type IS NULL OR reference_type <> 'order') GROUP BY product_id";
        $taken = 'SELECT product_id, SUM(qty) AS units FROM order_details WHERE is_stock_decreased = 1 GROUP BY product_id';

        return [
            $this->asked(
                check: 'What is on the shelf is what was received less what was sold',
                compared: "SELECT COUNT(*) FROM products WHERE product_type = 'physical'",
                differing: "SELECT p.id, CONCAT(p.current_stock, ' on the shelf, ', COALESCE(r.units, 0), ' received, ', COALESCE(t.units, 0), ' sold') AS words FROM products p LEFT JOIN ({$received}) r ON r.product_id = p.id LEFT JOIN ({$taken}) t ON t.product_id = p.id
                    WHERE p.product_type = 'physical' AND p.current_stock <> COALESCE(r.units, 0) - COALESCE(t.units, 0)",
            ),
            $this->asked(
                check: 'Nothing was sold that was not there',
                compared: 'SELECT COUNT(*) FROM products',
                differing: "SELECT id, CONCAT(current_stock, ' on the shelf') AS words FROM products WHERE current_stock < 0",
            ),
            $this->variants(),
        ];
    }

    private function variants(): array
    {
        $compared = 0;
        $differing = [];

        foreach (DB::table('products')->whereNotNull('variation')->whereNotIn('variation', ['', '[]'])->select(['id', 'variation', 'current_stock'])->orderBy('id')->lazy(1000) as $product) {
            $compared++;
            $units = array_sum(array_column((array) json_decode($product->variation, true), 'qty'));
            if ((int) $units !== (int) $product->current_stock) {
                $differing[] = "product {$product->id}: {$product->current_stock} on the shelf, {$units} in its shapes";
            }
        }

        return $this->answer(check: 'The shapes of a product add up to the product', compared: $compared, differences: count($differing), first: $differing[0] ?? '');
    }

    private function money(): array
    {
        // The platform leaves its own currency unwritten on its wallet, and a shop of one country leaves currency and company unwritten on every row: what is left out is its own.
        [$money, $company] = ["COALESCE(currency_code, '{$this->currencies->platformCurrencyCode()}')", 'COALESCE(legal_entity_id, 0)'];
        $delivered = "SELECT {$money} AS money, {$company} AS company, SUM(admin_commission) AS amount FROM orders WHERE order_status = 'delivered' AND seller_is = 'seller' AND order_type <> 'POS' GROUP BY {$money}, {$company}";
        $back = "SELECT {$money} AS money, {$company} AS company, SUM(commission_given_back) AS amount FROM refund_transactions GROUP BY {$money}, {$company}";
        $platform = "SELECT id, commission_earned, {$money} AS money, {$company} AS company FROM admin_wallets";
        return [
            $this->asked(
                check: 'The commission the platform holds is that of the delivered orders, less what was given back',
                compared: 'SELECT COUNT(*) FROM admin_wallets',
                differing: "SELECT w.id, CONCAT(w.money, ': ', w.commission_earned + 0, ' held, ', COALESCE(d.amount, 0) + 0, ' earned, ', COALESCE(b.amount, 0) + 0, ' given back') AS words FROM ({$platform}) w
                    LEFT JOIN ({$delivered}) d ON d.money = w.money AND d.company = w.company LEFT JOIN ({$back}) b ON b.money = w.money AND b.company = w.company
                    WHERE ABS(w.commission_earned - COALESCE(d.amount, 0) + COALESCE(b.amount, 0)) > 0.0000001",
            ),
            $this->asked(
                check: 'The numbers of the invoices of a company run without a gap',
                compared: 'SELECT COUNT(*) FROM legal_entity_invoice_numbers',
                differing: "SELECT MIN(id) AS id, CONCAT(series_key, ': ', COUNT(*), ' invoices, the last is number ', MAX(number)) AS words FROM legal_entity_invoice_numbers GROUP BY series_key HAVING COUNT(DISTINCT number) <> COUNT(*) OR MAX(number) <> COUNT(*)",
            ),
        ];
    }

    private function owners(): array
    {
        // Where there is one country there is none to name, and an order that names none is the shop's own. What it does name still has to be of one market.
        [$country, $money] = $this->countries->isOn() ? ['NULL', 'NULL'] : ["'" . HomeCountry::code() . "'", "'" . HomeCountry::currency() . "'"];

        return [
            $this->asked(
                check: 'An order has at least one line',
                compared: 'SELECT COUNT(*) FROM orders',
                differing: "SELECT o.id, CONCAT(o.storefront_country, ' ', o.order_status) AS words FROM orders o WHERE NOT EXISTS (SELECT 1 FROM order_details d WHERE d.order_id = o.id)",
            ),
            $this->asked(
                check: 'An order is in the money and of the company of its market',
                compared: 'SELECT COUNT(*) FROM orders',
                differing: "SELECT o.id, CONCAT(COALESCE(o.country, 'no country'), ' ', COALESCE(o.money, 'no currency'), ', company of ', COALESCE(e.country, 'nobody')) AS words
                    FROM (SELECT id, legal_entity_id, COALESCE(storefront_country, {$country}) AS country, COALESCE(currency_code, {$money}) AS money FROM orders) o LEFT JOIN legal_entities e ON e.id = o.legal_entity_id
                    WHERE o.country IS NULL OR o.money IS NULL OR COALESCE(e.country, {$country}) IS NULL OR COALESCE(e.country, {$country}) <> o.country",
            ),
            $this->asked(
                check: 'An order holds goods of its own market and no other',
                compared: 'SELECT COUNT(*) FROM order_details',
                differing: "SELECT o.id, CONCAT('order of ', o.storefront_country, ', product ', p.id, ' of ', p.storefront_country) AS words FROM orders o JOIN order_details d ON d.order_id = o.id JOIN products p ON p.id = d.product_id WHERE p.storefront_country <> o.storefront_country",
            ),
            $this->asked(
                check: 'A movement of a wallet is in the money of its market',
                compared: 'SELECT COUNT(*) FROM wallet_transactions',
                differing: "SELECT w.id, CONCAT(w.storefront_country, ' ', w.currency_code, ', company of ', COALESCE(e.country, 'nobody')) AS words FROM wallet_transactions w LEFT JOIN legal_entities e ON e.id = w.legal_entity_id WHERE w.legal_entity_id IS NOT NULL AND (e.country IS NULL OR e.country <> w.storefront_country)",
            ),
        ];
    }

    private function asked(string $check, string $compared, string $differing): array
    {
        $first = DB::selectOne("SELECT COUNT(*) AS found, MIN(CONCAT('row ', id, ': ', words)) AS words FROM ({$differing}) differing");

        return $this->answer(check: $check, compared: (int) array_values((array) DB::selectOne($compared))[0], differences: (int) $first->found, first: (string) $first->words);
    }

    /** @return array{check: string, compared: int, differences: int, first: string} */
    private function answer(string $check, int $compared, int $differences, string $first): array
    {
        return ['check' => $check, 'compared' => $compared, 'differences' => $differences, 'first' => $first];
    }
}
