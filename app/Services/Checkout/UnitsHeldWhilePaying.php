<?php

namespace App\Services\Checkout;

use App\Models\Product;
use App\Services\Marketplace\InventoryService;
use App\Services\Odoo\StockAndOrders\Holds\CentralHold;
use App\Services\Payments\Engine\Attempts\WhatIsPaidFor;
use App\Services\Payments\Engine\EngineTables;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The last piece belongs to whoever is paying for it: from the moment a payment starts until it is answered, for a few minutes the shop chooses.
 *
 * A shopper holds one basket at a time, so starting again replaces what they held. Another shopper is told the units are gone, before they pay. A hold never refuses
 * a payment that was taken, and a till hands over what is in its hand whatever is held.
 *
 * Units kept for a payment by a code belong to that payment, and stay until it is over or their time is, whatever else the shopper begins.
 * What Odoo keeps for the same payment has the same end.
 */
final class UnitsHeldWhilePaying
{
    public const SETTING = 'minutes_held_while_paying';

    public const MINUTES = 15;

    public const MOST_MINUTES = 120;

    private const TABLE = 'checkout_holds';

    private const CLEARED_AT_ONCE = 200;

    public function __construct(private readonly EngineTables $tables, private readonly WhatIsPaidFor $paidFor)
    {
    }

    /** 0 is a shop that holds nothing. */
    public static function minutes(): int
    {
        $chosen = getWebConfig(name: self::SETTING);

        return is_numeric($chosen) ? max(0, min(self::MOST_MINUTES, (int) $chosen)) : self::MINUTES;
    }

    /**
     * Hold the lines of a basket, all of them or none.
     *
     * @param Collection<int, covariant object> $lines the lines of one shopper's basket
     *
     * @return bool false when somebody else holds or bought what one of them needs
     */
    public function hold(Collection $lines): bool
    {
        $minutes = self::minutes();
        $shopper = self::shopperOf(line: $lines->first());
        if ($minutes === 0 || $shopper === null || !Schema::hasTable(self::TABLE)) {
            return true;
        }

        $asked = $lines->groupBy(static fn (object $line): string => $line['product_id'] . "\0" . $line['variant']);

        $ofThisBasket = $this->keptForThisBasket(lines: $lines, shopper: $shopper);

        $isKept = DB::transaction(function () use ($asked, $lines, $shopper, $minutes, $ofThisBasket): bool {
            // In the order a sale locks them, so a payment and an order over the same two products wait for each other and never cross.
            $products = Product::withoutGlobalScopes()->whereIn('id', $lines->pluck('product_id')->unique()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $rows = [];
            foreach ($asked as $same) {
                $product = $products->get($same->first()['product_id']);
                if ($product?->product_type !== 'physical') {
                    continue;
                }

                $units = (int) $same->sum('quantity');
                $variant = (string) $same->first()['variant'];
                if (self::standing(product: $product, variant: $variant) 
                    - $this->heldByOthers(productId: $product->id, variant: $variant, shopper: $shopper)
                    - $this->heldForAnotherBasketOfTheirs(productId: $product->id, variant: $variant, shopper: $shopper, ofThisBasket: $ofThisBasket) < $units) {
                    return false;
                }
                $rows[] = ['product_id' => $product->id, 'variant' => $variant, 'quantity' => $units, 'expires_at' => now()->addMinutes($minutes), 'created_at' => now(), 'updated_at' => now()] + $shopper;
            }

            // Deleted by their number: a delete that finds nothing would lock the place other shoppers write to.
            $over = $this->notOfAPayment(holds: DB::table(self::TABLE)->where($shopper))->orWhere('expires_at', '<=', now())->orderByRaw('expires_at > ? desc', [now()])->limit(self::CLEARED_AT_ONCE)->pluck('id');
            if ($over->isNotEmpty()) {
                DB::table(self::TABLE)->whereIn('id', $over)->delete();
            }
            DB::table(self::TABLE)->insert($rows);

            return true;
        }, 3);

        // Units that other shops sell too are kept by who counts them for all of them. Asked outside the transaction, for it may take a moment.
        if ($isKept && !app(CentralHold::class)->ask(lines: $lines, shopper: $shopper, minutes: $minutes, ofThisBasket: $ofThisBasket)) {
            $this->letGo(shopperId: $shopper['customer_id'], isGuest: $shopper['is_guest']);

            return false;
        }

        return $isKept;
    }

    /** Whether others are paying for so many of these units that the line cannot be sold any more. */
    public function areHeldFromThis(object|array $line, object|array $product): bool
    {
        $shopper = self::shopperOf(line: $line);
        if ($shopper === null || self::minutes() === 0 || !Schema::hasTable(self::TABLE) || data_get($product, 'product_type') !== 'physical') {
            return false;
        }

        $variant = (string) $line['variant'];
        $held = $this->heldByOthers(productId: (int) data_get($product, 'id'), variant: $variant, shopper: $shopper);

        return $held > 0 && self::standing(product: $product, variant: $variant) - $held < (int) $line['quantity'];
    }

    /** The line became an order, or the payment for it came to nothing. */
    public function letGo(int|string|null $shopperId, bool $isGuest, ?int $productId = null, ?string $variant = null): void
    {
        if (blank($shopperId) || !Schema::hasTable(self::TABLE)) {
            return;
        }

        $this->notOfAPayment(holds: DB::table(self::TABLE)->where(['customer_id' => $shopperId, 'is_guest' => $isGuest]))
            ->when($productId !== null, static fn (Builder $holds): Builder => $holds->where(['product_id' => $productId, 'variant' => (string) $variant]))
            ->delete();
        if ($productId === null) {
            app(CentralHold::class)->letGo(shopper: ['customer_id' => (int) $shopperId, 'is_guest' => $isGuest]);
        }
    }

    public function letGoOf(object|array $line): void
    {
        $shopper = self::shopperOf(line: $line);
        $this->letGo(shopperId: $shopper['customer_id'] ?? null, isGuest: $shopper['is_guest'] ?? false, productId: (int) $line['product_id'], variant: $line['variant']);
    }

    /**
     * What a shopper holds now is kept for one payment, and until another moment.
     *
     * @param array{customer_id: int, is_guest: bool} $shopper
     *
     * @return bool false where nothing of theirs is held any more
     */
    public function keepFor(string $attemptId, array $shopper, DateTimeInterface $until): bool
    {
        $isKept = $this->tables->hasColumn(self::TABLE, 'attempt_id')
            && $this->notOfAPayment(holds: DB::table(self::TABLE)->where($shopper))->where('expires_at', '>', now())
                ->update(['attempt_id' => $attemptId, 'expires_at' => $until, 'updated_at' => now()]) > 0;
        if ($isKept) {
            app(CentralHold::class)->keepFor(attemptId: $attemptId, shopper: $shopper, until: $until);
        }

        return $isKept;
    }

    /** @return bool whether anything is kept for this payment */
    public function keepOnlyUntil(string $attemptId, DateTimeInterface $until): bool
    {
        $isShorter = $this->tables->hasColumn(self::TABLE, 'attempt_id')
            && DB::table(self::TABLE)->where('attempt_id', $attemptId)->where('expires_at', '>', $until)->update(['expires_at' => $until, 'updated_at' => now()]) > 0;
        if ($isShorter) {
            app(CentralHold::class)->keepOnlyUntil(attemptId: $attemptId, until: $until);
        }

        return $isShorter;
    }

    public function letGoOfAttempt(string $attemptId): void
    {
        if ($this->tables->hasColumn(self::TABLE, 'attempt_id')) {
            DB::table(self::TABLE)->where('attempt_id', $attemptId)->delete();
            app(CentralHold::class)->letGoOfAttempt(attemptId: $attemptId);
        }
    }

    private function notOfAPayment(Builder $holds): Builder
    {
        return $this->tables->hasColumn(self::TABLE, 'attempt_id') ? $holds->whereNull('attempt_id') : $holds;
    }

    /**
     * The payments that keep units for this same basket: another way to pay for it takes their place.
     *
     * @param array{customer_id: int, is_guest: bool} $shopper
     * @return list<string>
     */
    private function keptForThisBasket(Collection $lines, array $shopper): array
    {
        $keeps = $this->tables->hasColumn(self::TABLE, 'attempt_id') ? DB::table(self::TABLE)->where($shopper)->whereNotNull('attempt_id')->where('expires_at', '>', now())->pluck('attempt_id')->all() : [];

        return $keeps === [] ? [] : array_values(array_intersect($keeps, $this->paidFor->attemptsForABasket(lines: $lines->map(static fn (object $line): mixed => $line['id'])->all())));
    }

    /**
     * @param array{customer_id: int, is_guest: bool} $shopper
     * @param list<string> $ofThisBasket
     */
    private function heldForAnotherBasketOfTheirs(int $productId, string $variant, array $shopper, array $ofThisBasket): int
    {
        return !$this->tables->hasColumn(self::TABLE, 'attempt_id') ? 0 : (int) DB::table(self::TABLE)->where(['product_id' => $productId, 'variant' => $variant] + $shopper)
            ->where('expires_at', '>', now())->whereNotNull('attempt_id')->whereNotIn('attempt_id', $ofThisBasket)->sharedLock()->sum('quantity');
    }

    /** @param array{customer_id: int, is_guest: bool} $shopper */
    private function heldByOthers(int $productId, string $variant, array $shopper): int
    {
        return (int) DB::table(self::TABLE)->where(['product_id' => $productId, 'variant' => $variant])->where('expires_at', '>', now())
            ->where(static fn (Builder $holds): Builder => $holds->where('customer_id', '<>', $shopper['customer_id'])->orWhere('is_guest', '<>', $shopper['is_guest']))
            ->when(DB::transactionLevel() > 0, static fn (Builder $holds): Builder => $holds->sharedLock())
            ->sum('quantity');
    }

    private static function standing(object|array $product, string $variant): int
    {
        $total = (int) data_get($product, 'current_stock');
        $variation = $product instanceof Product ? $product->getRawOriginal('variation') : data_get($product, 'variation');
        $counted = is_array($variation) ? $variation : json_decode((string) $variation, true);
        if (InventoryService::kindsOf(variation: $variation) === []) {
            return $total;
        }

        return min($total, (int) (collect($counted)->first(static fn (mixed $kind): bool => is_array($kind) && (string) ($kind['type'] ?? '') === $variant)['qty'] ?? 0));
    }

    /** @return array{customer_id: int, is_guest: bool}|null */
    private static function shopperOf(object|array|null $line): ?array
    {
        $id = $line['customer_id'] ?? null;

        return blank($id) ? null : ['customer_id' => (int) $id, 'is_guest' => (bool) ($line['is_guest'] ?? false)];
    }
}
