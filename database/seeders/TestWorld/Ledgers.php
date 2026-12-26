<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Marketplace\PayoutService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The books of a market's sales: what each customer has in the wallet and in points, what each seller is owed, and what the platform earned.
 *
 * Every movement is kept with its moment and written at the end, the oldest first, so that the balance beside each row is the sum of the rows before it. Amounts are smallest units.
 */
final class Ledgers
{
    /** @var array<int, list<array{at: CarbonImmutable, credit: int, debit: int, type: string, reference: string, method: ?string, source: ?string, sourceId: ?string}>> */
    private array $wallets = [];

    /** @var array<int, list<array{at: CarbonImmutable, credit: int, debit: int, type: string, reference: string, source: ?string, sourceId: ?string}>> */
    private array $points = [];

    /** @var array<int, list<array{at: CarbonImmutable, type: string, credit: int, debit: int, status: string, reference: string, referenceId: string, description: string, availableAt: ?string}>> by the seller */
    private array $sellers = [];

    /** @var array<int, array<string, int>> the figures of `seller_wallets`, by the seller */
    private array $shopFigures = [];

    /** @var array<string, int> the figures of `admin_wallets` */
    private array $platform = ['commission_earned' => 0, 'inhouse_earning' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0];

    /** The day the platform's row of this market was opened. */
    private ?CarbonImmutable $firstSale = null;

    private const EMPTY_SHOP = ['total_earning' => 0, 'commission_given' => 0, 'total_tax_collected' => 0, 'withdrawn' => 0, 'pending_withdraw' => 0, 'delivery_charge_earned' => 0, 'collected_cash' => 0];

    public function __construct(private readonly MarketStage $stage)
    {
    }

    public function aSaleWasRecordedOn(CarbonImmutable $day): void
    {
        $this->firstSale = $this->firstSale?->min($day) ?? $day;
    }

    public function wallet(int $customer, CarbonImmutable $at, int $credit, int $debit, string $type, string $reference, ?string $method = null, ?string $source = null, int|string|null $sourceId = null): void
    {
        $this->wallets[$customer][] = ['at' => $at, 'credit' => $credit, 'debit' => $debit, 'type' => $type, 'reference' => $reference, 'method' => $method, 'source' => $source, 'sourceId' => $sourceId === null ? null : (string) $sourceId];
    }

    public function points(int $customer, CarbonImmutable $at, int $credit, int $debit, string $type, string $reference, ?string $source = null, int|string|null $sourceId = null): void
    {
        $this->points[$customer][] = ['at' => $at, 'credit' => $credit, 'debit' => $debit, 'type' => $type, 'reference' => $reference, 'source' => $source, 'sourceId' => $sourceId === null ? null : (string) $sourceId];
    }

    public function seller(int $seller, CarbonImmutable $at, string $type, int $credit, int $debit, string $status, string $reference, int $referenceId, string $description, ?CarbonImmutable $availableAt = null): void
    {
        $this->sellers[$seller][] = ['at' => $at, 'type' => $type, 'credit' => $credit, 'debit' => $debit, 'status' => $status, 'reference' => $reference, 'referenceId' => (string) $referenceId, 'description' => $description, 'availableAt' => $availableAt?->toDateTimeString()];
    }

    public function ofTheShop(int $seller, string $figure, int $amount): void
    {
        $this->shopFigures[$seller] ??= self::EMPTY_SHOP;
        $this->shopFigures[$seller][$figure] += $amount;
    }

    public function ofThePlatform(string $figure, int $amount): void
    {
        $this->platform[$figure] += $amount;
    }

    public function pointsOf(int $customer): int
    {
        return array_sum(array_column($this->points[$customer] ?? [], 'credit')) - array_sum(array_column($this->points[$customer] ?? [], 'debit'));
    }

    public function write(): void
    {
        $this->withdrawals();
        $balances = $this->customerLedgers();
        $this->customers($balances);
        $this->sellerLedgers();
        $this->figures();
    }

    /** A third of the sellers were paid half of what was theirs to take, and one more is waiting for an answer. */
    private function withdrawals(): void
    {
        foreach ($this->stage->sellers as $place => ['id' => $seller]) {
            $free = 0;
            foreach ($this->sellers[$seller] ?? [] as $entry) {
                $free += $entry['status'] === VendorLedgerEntry::STATUS_AVAILABLE ? $entry['credit'] - $entry['debit'] : 0;
            }
            $amount = intdiv(intdiv($free, 2), $this->stage->market->coin) * $this->stage->market->coin;

            if ($amount <= 0 || $place % 3 === 2) {
                continue;
            }

            $isPaid = $place % 3 === 0;
            $at = $this->stage->now->subHours(6)->addMinutes($place);
            $request = $this->stage->rows->add('withdraw_requests', [
                'seller_id' => $seller, 'admin_id' => $isPaid ? 1 : null, 'amount' => $this->stage->market->written($amount), 'withdrawal_method_id' => 1, 'withdrawal_method_fields' => json_encode(['method_name' => PlatformWorld::PAYOUT_METHOD, 'account_name' => 'Invented account']),
                'transaction_note' => $isPaid ? 'Paid by the test world' : '', 'currency_code' => $this->stage->market->currency, 'approved' => (int) $isPaid,
            ] + MarketStage::at($at));

            if ($isPaid) {
                $this->seller(seller: $seller, at: $at, type: VendorLedgerEntry::TYPE_PAYOUT, credit: 0, debit: $amount, status: VendorLedgerEntry::STATUS_AVAILABLE, reference: PayoutService::REFERENCE_OF_AN_OLD_WITHDRAWAL, referenceId: $request, description: "Withdrawal #{$request}");
            }
            $this->ofTheShop(seller: $seller, figure: $isPaid ? 'withdrawn' : 'pending_withdraw', amount: $amount);
            $this->ofTheShop(seller: $seller, figure: 'total_earning', amount: -$amount);
        }
    }

    /** @return array<int, array{wallet: int, points: int}> */
    private function customerLedgers(): array
    {
        $dice = $this->stage->dice('ledgers');
        $balances = [];
        $where = ['storefront_country' => $this->stage->market->code, 'currency_code' => $this->stage->market->currency, 'legal_entity_id' => $this->stage->company];

        foreach ($this->inTheirOrder($this->wallets) as $customer => $movements) {
            $balance = 0;
            foreach ($movements as $movement) {
                $balance += $movement['credit'] - $movement['debit'];
                $this->stage->rows->add('wallet_transactions', [
                    'user_id' => $customer, 'transaction_id' => $dice->uuid(), 'credit' => $this->stage->market->written($movement['credit']), 'debit' => $this->stage->market->written($movement['debit']), 'admin_bonus' => 0, 'balance' => $this->stage->market->written($balance),
                    'transaction_type' => $movement['type'], 'payment_method' => $movement['method'], 'reference' => $movement['reference'], 'source_type' => $movement['source'], 'source_id' => $movement['sourceId'],
                ] + $where + MarketStage::at($movement['at']));
            }
            $balances[$customer]['wallet'] = $balance;
        }

        foreach ($this->inTheirOrder($this->points) as $customer => $movements) {
            $balance = 0;
            foreach ($movements as $movement) {
                $balance += $movement['credit'] - $movement['debit'];
                $this->stage->rows->add('loyalty_point_transactions', [
                    'user_id' => $customer, 'transaction_id' => $dice->uuid(), 'credit' => $movement['credit'], 'debit' => $movement['debit'], 'balance' => $balance, 'reference' => $movement['reference'], 'transaction_type' => $movement['type'],
                    'source_type' => $movement['source'], 'source_id' => $movement['sourceId'],
                ] + $where + MarketStage::at($movement['at']));
            }
            $balances[$customer]['points'] = $balance;
        }

        return $balances;
    }

    /** @param array<int, array{wallet?: int, points?: int}> $balances */
    private function customers(array $balances): void
    {
        $account = ['market' => $this->stage->market->code, 'currency_code' => $this->stage->market->currency, 'legal_entity' => $this->stage->companyName] + MarketStage::at($this->stage->now);

        foreach ($this->stage->customers as $customer) {
            $wallet = $balances[$customer['id']]['wallet'] ?? 0;
            $points = $balances[$customer['id']]['points'] ?? 0;
            $this->stage->rows->addWithoutId('users', $customer['row'] + ['wallet_balance' => $this->stage->market->written($wallet), 'loyalty_point' => $points]);

            if (isset($this->wallets[$customer['id']])) {
                $this->stage->rows->add('customer_market_wallet_accounts', ['customer_id' => $customer['id'], 'balance' => $this->stage->market->written($wallet)] + $account);
            }
            if (isset($this->points[$customer['id']])) {
                $this->stage->rows->add('customer_market_loyalty_accounts', ['customer_id' => $customer['id'], 'points' => $points] + $account);
            }
        }
    }

    private function sellerLedgers(): void
    {
        foreach ($this->inTheirOrder($this->sellers) as $seller => $entries) {
            $balance = 0;
            foreach ($entries as $entry) {
                $balance += $entry['credit'] - $entry['debit'];
                $this->stage->rows->add('vendor_ledger_entries', [
                    'seller_id' => $seller, 'seller_is' => 'seller', 'entry_type' => $entry['type'], 'status' => $entry['status'], 'credit' => $this->stage->market->written($entry['credit']), 'debit' => $this->stage->market->written($entry['debit']),
                    'balance_after' => $this->stage->market->written($balance), 'currency' => $this->stage->market->currency, 'reference_type' => $entry['reference'], 'reference_id' => $entry['referenceId'], 'description' => $entry['description'],
                    'available_at' => $entry['availableAt'], 'legal_entity_id' => $this->stage->company,
                ] + MarketStage::at($entry['at']));
            }
        }
    }

    /** A seller's old wallet is one row for all the markets they sell in, so what this market adds is added to it. */
    private function figures(): void
    {
        foreach ($this->stage->sellers as ['id' => $seller]) {
            $figures = $this->shopFigures[$seller] ?? self::EMPTY_SHOP;
            $kept = DB::table('seller_wallets')->where('seller_id', $seller)->first();

            foreach ($figures as $figure => $amount) {
                $figures[$figure] = bcadd((string) ($kept->{$figure} ?? '0'), $this->stage->market->written($amount), 20);
            }
            DB::table('seller_wallets')->updateOrInsert(['seller_id' => $seller], $figures + MarketStage::at($this->stage->now));
        }

        // The platform leaves its own currency unwritten on its wallet ({@see PlatformWalletChain}).
        $currency = $this->stage->market->currency === getCurrencyCode() ? null : $this->stage->market->currency;
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'legal_entity_id' => $this->stage->company, 'currency_code' => $currency, 'withdrawn' => 0] + array_map($this->stage->market->written(...), $this->platform) + MarketStage::at($this->firstSale ?? $this->stage->now, $this->stage->now));
    }

    /**
     * @template TMovement of array{at: CarbonImmutable}
     * @param array<int, list<TMovement>> $ledgers
     * @return array<int, list<TMovement>>
     */
    private function inTheirOrder(array $ledgers): array
    {
        foreach ($ledgers as $owner => $movements) {
            usort($movements, static fn (array $one, array $other): int => $one['at'] <=> $other['at']);
            $ledgers[$owner] = $movements;
        }

        return $ledgers;
    }
}
