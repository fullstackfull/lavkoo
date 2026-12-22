<?php

namespace App\Services\Pos;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Enums\LedgerActor;
use App\Models\User;
use App\Services\Identity\CustomerPhone;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Who a till may sell to: beside {@see TillProductScope}, which is what it may sell (A2-10).
 *
 * The platform's own till reads every customer, and so does a shop's while `gcc.seller.customers_served_only` is off: today's read, by id,
 * and nothing else. With the switch on a shop's till sells to the customers {@see CustomersASellerMayServe} answers for the shop, and to one
 * more person: an existing customer of the platform who stands at the counter and says their number.
 *
 * **Only the FULL number finds that person, and it finds a masked name.** A number is full when a market of the platform reads it as one
 * ({@see CustomerPhone::canonical()}), so a few digits, a name or an e-mail address find nobody. What comes back holds the id a sale needs
 * and the name with all but its first letter hidden, which is enough for the cashier to ask "is it you?" and for nothing more: no
 * telephone number, address, e-mail address or balance. The wallet of such a customer therefore cannot pay either; it can from the moment
 * the first sale has made them a customer of this shop, and from then on they are read like any other.
 *
 * **The shop is remembered, not trusted.** A sale names its customer by an id, and the ids of strangers are easy to guess, so the id is
 * accepted only while this shop is known to have been told that customer's number. The memory outlives a cashier's session, so a cart that
 * was put aside is still the customer's when it is picked up again.
 */
final class TillCustomers
{
    private const REMEMBERED_FOR_DAYS = 7;

    /** How many numbers of people who are not its customers one shop may ask about in an hour: a counter's worth, and not a directory's. */
    private const NUMBERS_AN_HOUR = 60;

    private const AN_HOUR = 3600;

    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly CustomersASellerMayServe    $mayServe,
        private readonly CustomerPhone               $customerPhone,
        private readonly SellerMarketScope           $markets,
    ) {
    }

    /** The shop whose till a panel is, and null at the platform's own. */
    public function shopOf(LedgerActor $panel): ?int
    {
        return $panel === LedgerActor::Seller ? $this->mayServe->panelSeller() : null;
    }

    /** Whether this till sells to the shop's own customers alone, which is when it has a use for finding one more by their number. */
    public function isLimited(?int $sellerId): bool
    {
        return $sellerId !== null && $this->mayServe->enabled();
    }

    /**
     * The customer with this id, as this till may read them: their row, their masked name when the shop knows no more than their number, and
     * null for somebody else's customer as for an id nobody has. The walk-in customer is everybody's.
     */
    public function withId(mixed $customerId, ?int $sellerId): ?User
    {
        $customer = $this->customerRepo->getFirstWhere(
            params: ['id' => $customerId],
            servedBySeller: $this->isTheWalkIn($customerId) ? null : $sellerId,
        );

        if ($customer !== null || !$this->isLimited($sellerId) || !$this->hasBeenToldTheNumberOf($customerId, $sellerId)) {
            return $customer;
        }

        $stranger = $this->customerRepo->getFirstWhere(params: ['id' => $customerId]);

        return $stranger === null ? null : $this->mayServe->withOnlyAMaskedName(customer: $stranger);
    }

    /** Whether a till may sell to this customer. A till the rule is not asked of may sell to every id, as it does today. */
    public function maySellTo(mixed $customerId, ?int $sellerId): bool
    {
        return !$this->isLimited($sellerId)
            || $this->isTheWalkIn($customerId)
            || $this->withId(customerId: $customerId, sellerId: $sellerId) !== null;
    }

    /** The customer who holds this full number, as this till may read them; null while the rule is off, for anything shorter and for nobody. */
    public function withNumber(mixed $typed, ?int $sellerId): ?User
    {
        if (!$this->isLimited($sellerId) || !is_string($typed)) {
            return null;
        }

        $market = $this->markets->marketOfANewRow();
        $holder = CustomerPhone::canonical($typed, $market) === null ? null : $this->holderOf($typed, $market, $sellerId);

        return $holder === null ? null : $this->withId(customerId: $holder, sellerId: $sellerId);
    }

    /** The account that holds the number, remembered as one this shop was told the number of when it is not a customer of the shop yet. */
    private function holderOf(string $number, ?string $market, int $sellerId): ?int
    {
        $holder = $this->customerPhone->accountHoldingTheSameNumber(raw: $number, servedMarket: $market);

        if ($holder !== null && $this->mayServe->mayServe(customerId: $holder, sellerId: $sellerId)) {
            return $holder;
        }

        $mayAsk = RateLimiter::attempt(
            key: 'till-customer-by-number:' . $sellerId,
            maxAttempts: self::NUMBERS_AN_HOUR,
            callback: static fn (): bool => true,
            decaySeconds: self::AN_HOUR,
        );

        if (!$mayAsk || $holder === null) {
            return null;
        }

        Cache::put($this->memoryOf(customerId: $holder, sellerId: $sellerId), true, now()->addDays(self::REMEMBERED_FOR_DAYS));

        return $holder;
    }

    private function isTheWalkIn(mixed $customerId): bool
    {
        return (int) $customerId === 0;
    }

    private function hasBeenToldTheNumberOf(mixed $customerId, int $sellerId): bool
    {
        return is_scalar($customerId) && Cache::has($this->memoryOf(customerId: (int) $customerId, sellerId: $sellerId));
    }

    private function memoryOf(int $customerId, int $sellerId): string
    {
        return 'till-customer-by-number:' . $sellerId . ':' . $customerId;
    }
}
