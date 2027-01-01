<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\HoldReason;
use App\Models\CarrierAccount;
use App\Models\Order;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Data\CollectionPlan;
use App\Services\Fulfillment\Decision\Accounts\VerifiedForCash;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cash on delivery across providers. The rule that protects money:
 *
 *   One collector  → that collector collects everything the customer still owes.
 *   Several        → HELD, unless mixed COD is enabled in the environment AND every provider involved is
 *                    verified for cash AND no in-house delivery shares the order. Then the amount is
 *                    split pro rata by shipped value, summing exactly to what is owed.
 *
 * The in-house flow books the WHOLE `order_amount` as the delivery man's cash in hand, so an order that
 * is part in-house, part provider can never be split safely and is always held.
 *
 * This says what each PROVIDER collects. What each of its parcels collects is {@see CashOfTheParcels}.
 */
class CodPolicy
{
    public function __construct(
        private readonly ProviderCurrency $currency,
        private readonly CodAllocator $allocator,
        private readonly ProviderConnectionManager $connections,
        private readonly ShipmentAccounts $accounts,
        private readonly ProviderRegistry $registry,
        private readonly VerifiedForCash $verified,
    ) {
    }

    /** @param Collection<int, ProviderFulfillmentItem> $providerItems every non-cancelled provider item of the order */
    public function plan(Order $order, Collection $providerItems): CollectionPlan
    {
        $currency = $this->currency->forOrder($order);
        $orderTotal = $currency->fromStored($order->order_amount);
        $isCod = $order->payment_method === 'cash_on_delivery' && $order->payment_status !== 'paid';
        $providers = $providerItems->pluck('provider')->unique()->values()->all();
        $zero = array_fill_keys($providers, 0.0);

        if ($orderTotal === null) {
            return new CollectionPlan($isCod, HoldReason::CURRENCY_UNCONVERTIBLE, $zero, null);
        }
        if (!$isCod) {
            return new CollectionPlan(false, null, $zero, $orderTotal);
        }

        $owed = $currency->fromStored(max(0.0, (float) $order->order_amount - (float) $order->paid_amount));
        if ($owed === null) {
            return new CollectionPlan(true, HoldReason::CURRENCY_UNCONVERTIBLE, $zero, $orderTotal);
        }

        $hasInHouse = DB::table('order_details')->where('order_id', $order->id)->count() > $providerItems->count();
        $collectors = count($providers) + ($hasInHouse ? 1 : 0);

        if ($collectors <= 1 && !self::areOfSeveralAccounts($providerItems)) {
            return new CollectionPlan(true, null, [$providers[0] => $owed], $orderTotal);
        }

        if (!$this->mixedCodAllowed($providers, $hasInHouse, $providerItems)) {
            return new CollectionPlan(true, HoldReason::MIXED_COD_BLOCKED, $zero, $orderTotal);
        }

        $valueByProvider = [];
        foreach ($providers as $provider) {
            $valueByProvider[$provider] = (float) $providerItems->where('provider', $provider)->sum('line_total');
        }

        $allocation = $this->allocator->allocate(
            amountOwed: $owed,
            valueByCollector: $valueByProvider,
            decimals: $currency->decimals(),
        );

        return $allocation === null
            ? new CollectionPlan(true, HoldReason::MIXED_COD_BLOCKED, $zero, $orderTotal)
            : new CollectionPlan(true, null, $allocation, $orderTotal);
    }

    /**
     * May several collectors share one cash-on-delivery order? Only when it is enabled in the environment, every
     * provider involved is verified for it, and no in-house delivery takes part.
     *
     * @param list<string> $providers
     * @param Collection<int, ProviderFulfillmentItem>|null $lines the order's provider lines, or null at the checkout, before there are any
     */
    public function mixedCodAllowed(array $providers, bool $hasInHouse, ?Collection $lines = null): bool
    {
        if ($hasInHouse || !config('fulfillment.cod.allow_mixed', false)) {
            return false;
        }

        foreach ($providers as $provider) {
            $identity = $this->registry->identity($provider);
            if ($identity === null || !$this->isVerifiedFor($identity, $lines?->where('provider', $provider))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Does the account the storefront being served would send under take cash at all? An account that is not there, or cannot be opened, is not known to
     * refuse it: the parcel is held for that reason when it comes to it.
     */
    public function takesCash(string $provider): bool
    {
        $identity = $this->registry->identity($provider);
        if ($identity === null || !FulfillmentSchema::accountsReady()) {
            return true;
        }

        try {
            return $this->connections->config($identity, StorefrontCatalog::country())->bool('cod_supported', true);
        } catch (ProviderUnavailableException) {
            return true;
        }
    }

    /**
     * It is an ACCOUNT that is verified to share cash, not a carrier: the one the lines were placed under, and before the order is placed the
     * one the storefront that is being served would place them under.
     *
     * @param Collection<int, ProviderFulfillmentItem>|null $lines
     */
    private function isVerifiedFor(ProviderIdentity $provider, ?Collection $lines): bool
    {
        if ($lines !== null && self::areOfSeveralAccounts($lines)) {
            return $lines->groupBy(static fn (ProviderFulfillmentItem $line): int => (int) OwnershipHistory::accountIdOf($line))
                ->every(fn (Collection $ofOneAccount): bool => $this->isVerifiedFor($provider, $ofOneAccount));
        }

        try {
            $account = $lines === null
                ? $this->connections->config($provider, StorefrontCatalog::country())
                : $this->accounts->placedUnder(lines: $lines, provider: $provider);
        } catch (ProviderUnavailableException) {
            return false;
        }

        return $this->verified->isVerified($account);
    }

    /** Two accounts of one company are two parties that collect, each paid out by itself. @param Collection<int, ProviderFulfillmentItem> $lines */
    private static function areOfSeveralAccounts(Collection $lines): bool
    {
        $accounts = $lines->map(OwnershipHistory::accountIdOf(...))->unique();

        return $accounts->count() > 1 && $accounts->contains(static fn (?int $account): bool => (int) $account >= CarrierAccount::FIRST_NUMBER);
    }
}
