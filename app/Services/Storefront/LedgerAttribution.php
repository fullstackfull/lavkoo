<?php

namespace App\Services\Storefront;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What stands behind a ledger row (E-05): the order, order group, refund or payment it came from, the staff member who made it, and the storefront, currency and selling
 * company of the market it was made in. Every writer of the wallet ledger and of the loyalty ledger asks it for the columns to add to the row it is about to save, so the six of
 * them record the same thing the same way.
 *
 * The market is copied from the order's own record (the sale wrote it: GCC-05 and GCC-13), through the refund for a refund, and an order that has no record is asked what it sold
 * ({@see OrderStorefrontSnapshot::countryOfAnOrderWithNoRecord()}). A gateway top-up has no order, and the gateway reports back in a request that names no storefront, so it reads
 * the storefront the payment was started in (PaymentStorefront), never the request. A movement with neither takes the market its maker names, and then the storefront of the
 * request while storefronts are on; a panel, a queue or a console command that names none records none, and nothing here ever puts the default storefront in its place. With
 * storefronts off the market stays empty. The actor is whoever is signed in under the staff guard the caller names, never a value the request sent.
 *
 * It does nothing before the ledger migration has run: the table is asked first, remembered, and nothing else is read, so a writer saves the row exactly as it always did. A
 * "yes" lasts for the process, a "no" is asked again after half a minute so a worker started before the migration notices it without a restart.
 */
#[Singleton]
final class LedgerAttribution
{
    private const COLUMNS = ['source_type', 'source_id', 'actor_type', 'actor_id', 'storefront_country', 'currency_code', 'legal_entity_id'];

    private const MARKET_COLUMNS = ['storefront_country', 'currency_code', 'legal_entity_id'];

    /** The one of those three that says which market a movement belongs to. */
    private const MARKET_COLUMN = 'storefront_country';

    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array<string, array{columns: list<string>, at: int}> */
    private array $listings = [];

    public function __construct(
        private readonly StorefrontCurrency $storefrontCurrency,
        private readonly LegalEntityRegistry $legalEntities,
        private readonly OrderStorefrontSnapshot $orderSnapshot,
    ) {
    }

    /**
     * @return array<string, int|string> the columns of $table that this movement fills: only those the table has, and only those with a value
     */
    public function of(string $table, ?LedgerOrigin $origin = null): array
    {
        $columns = $this->columnsOf(table: $table, wanted: self::COLUMNS);

        if ($columns === []) {
            return [];
        }

        $order = $this->orderOf(origin: $origin);
        $values = [
            ...$this->sourceOf(origin: $origin, order: $order),
            ...$this->actorOf(origin: $origin),
            ...$this->marketOf(origin: $origin, order: $order),
        ];

        return array_intersect_key(array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== ''), array_flip($columns));
    }

    /**
     * Names what stands behind a row that is ALREADY written, for a movement whose source did not exist when it was made (E-05).
     *
     * A till's wallet debit is the case this was written for. The money is taken before the order is saved, deliberately: the sale's
     * only ordered lock is the one over its products, taking the customer's row first put two sales' locks in an order nothing else
     * follows, and the debit's unlocked read of the customer fixed the snapshot the order id is then checked against. So the row is
     * written with no source -- "a seller debited 100", with no sale behind it -- and the order is stamped on here as soon as it
     * exists, inside the transaction that writes both. A reader outside that transaction never sees the unattributed state, and a sale
     * that rolls back leaves neither the debit nor the stamp.
     *
     * It only ever FILLS. A column the row already carries is left exactly as it is, so a writer that learns its source late can never
     * overwrite what a writer that knew it recorded -- the same rule {@see OrderStorefrontSnapshot} keeps for an order's own market.
     * Nothing is read or written before the ledger migration has run.
     *
     * @return bool whether anything was written
     */
    public function nameTheSourceOf(string $table, int|string $rowId, LedgerOrigin $origin): bool
    {
        $values = $this->of(table: $table, origin: $origin);

        if ($values === []) {
            return false;
        }

        $row = DB::table($table)->where('id', $rowId)->first(array_keys($values));

        if ($row === null) {
            return false;
        }

        $missing = array_filter(
            $values,
            static fn (mixed $value, string $column): bool => ($row->{$column} ?? null) === null || $row->{$column} === '',
            ARRAY_FILTER_USE_BOTH,
        );

        return $missing !== [] && DB::table($table)->where('id', $rowId)->update($missing) > 0;
    }

    /**
     * Whether this ledger records the market a movement belongs to, which is the column a per-market statement is narrowed by (E-04).
     *
     * The same cached listing the attribution itself reads, so a reader that asks this costs nothing the writer has not already paid, and
     * a ledger whose migration has not run answers false -- a statement is then not narrowed at all, which is the platform of today.
     */
    public function marketIsRecordedIn(string $table): bool
    {
        return in_array(self::MARKET_COLUMN, $this->columnsOf($table, self::MARKET_COLUMNS), true);
    }

    /** Forgets what was remembered about the tables, after a migration ran or was rolled back in this process. */
    public function flush(): void
    {
        $this->listings = [];
    }

    /** The storefront a movement of this order's money or points belongs to, or null when nothing says: the one its row would be written with. */
    public function storefrontOfTheOrder(int|string $orderId): ?string
    {
        $origin = LedgerOrigin::order(id: $orderId);

        return $this->marketOf(origin: $origin, order: $this->orderOf(origin: $origin))[self::MARKET_COLUMN] ?? null;
    }

    /** The order whose record the movement copies: the order itself, the first order of a checkout, or the order a refund is for. */
    private function orderOf(?LedgerOrigin $origin): ?object
    {
        $orderId = match ($origin?->sourceType) {
            LedgerOrigin::ORDER, LedgerOrigin::ORDER_GROUP => $origin->subject,
            LedgerOrigin::REFUND => DB::table('refund_requests')->where('id', $origin->subject)->value('order_id'),
            default => null,
        };

        if ($orderId === null) {
            return null;
        }

        $columns = $this->columnsOf(table: 'orders', wanted: ['id', 'order_group_id', ...self::MARKET_COLUMNS]);

        return $columns === [] ? null : DB::table('orders')->where('id', $orderId)->first($columns);
    }

    /** @return array<string, int|string|null> */
    private function sourceOf(?LedgerOrigin $origin, ?object $order): array
    {
        return match ($origin?->sourceType) {
            LedgerOrigin::ORDER, LedgerOrigin::REFUND, LedgerOrigin::PAYMENT, LedgerOrigin::CONVERSION => ['source_type' => $origin->sourceType, 'source_id' => (string) $origin->subject],
            LedgerOrigin::ORDER_GROUP => $order?->order_group_id === null ? [] : ['source_type' => $origin->sourceType, 'source_id' => $order->order_group_id],
            default => [],
        };
    }

    /** @return array<string, int|string> */
    private function actorOf(?LedgerOrigin $origin): array
    {
        $actor = $origin?->actor?->signedIn();

        return $actor === null ? [] : ['actor_type' => $actor['type'], 'actor_id' => $actor['id']];
    }

    /** @return array<string, int|string|null> */
    private function marketOf(?LedgerOrigin $origin, ?object $order): array
    {
        if ($origin?->sourceType === LedgerOrigin::PAYMENT) {
            return $this->marketOfPayment(paymentId: $origin->subject);
        }

        $recorded = array_filter(Arr::only((array) $order, self::MARKET_COLUMNS), static fn (mixed $value): bool => $value !== null);

        // What the order recorded stands. What it left out is what it is sold in and by, wherever it is being asked from.
        if ($recorded !== []) {
            return [...$this->marketNamed(storefront: $recorded[self::MARKET_COLUMN] ?? null), ...$recorded];
        }

        if ($order !== null && StorefrontCatalog::tracksProductCountry()) {
            return $this->marketNamed(storefront: $this->orderSnapshot->countryOfAnOrderWithNoRecord(orderId: $order->id));
        }

        return $this->marketNamed(storefront: $origin?->market ?? StorefrontCatalog::storefront());
    }

    /** The storefront the payment was started in and the currency it was taken in; nothing when it was started with storefronts off. */
    private function marketOfPayment(int|string $paymentId): array
    {
        $payment = DB::table('payment_requests')->where('id', $paymentId)->first(['additional_data', 'currency_code']);
        $additionalData = json_decode((string) $payment?->additional_data, true);
        $recorded = is_array($additionalData) ? ($additionalData[PaymentStorefront::KEY] ?? null) : null;
        $country = StorefrontResolver::fromConfig()->contextOfRecordedCountry(is_string($recorded) ? $recorded : null)?->storefront;

        if ($country === null) {
            return [];
        }

        return ['storefront_country' => $country, 'currency_code' => $payment->currency_code, 'legal_entity_id' => $this->legalEntities->forCountry($country)?->id];
    }

    /** This storefront, with the currency and the company a sale there would carry; nothing while storefronts are off. */
    private function marketNamed(?string $storefront): array
    {
        if ($storefront === null || !StorefrontResolver::fromConfig()->isEnabled()) {
            return [];
        }

        return [
            'storefront_country' => $storefront,
            'currency_code' => $this->storefrontCurrency->isEnabled() ? $this->storefrontCurrency->currencyOfSales($storefront)?->code : null,
            'legal_entity_id' => $this->legalEntities->forCountry($storefront)?->id,
        ];
    }

    /**
     * @param list<string> $wanted
     *
     * @return list<string> the columns of $wanted that the table has
     */
    private function columnsOf(string $table, array $wanted): array
    {
        $listing = $this->listings[$table] ?? null;

        if ($listing === null || (array_intersect($wanted, $listing['columns']) === [] && time() - $listing['at'] >= self::NEGATIVE_ANSWER_SECONDS)) {
            $listing = $this->listings[$table] = ['columns' => Schema::getColumnListing($table), 'at' => time()];
        }

        return array_values(array_intersect($wanted, $listing['columns']));
    }
}
