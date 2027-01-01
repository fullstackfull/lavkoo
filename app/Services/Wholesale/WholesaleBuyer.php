<?php

namespace App\Services\Wholesale;

use App\Contracts\Repositories\WholesaleRepositoryInterface;
use App\Models\WholesaleGroup;
use App\Services\Payments\PaymentSettlementScope;
use Closure;

/**
 * In whose name prices are worked out right now, and the group they buy in.
 *
 * Nobody, until a door of the shop says so: the website and the app of the customers name who is signed in, a payment that is settled names who paid, and an order that
 * is edited names whose it is. The panels, the till, the feeds, the queue and the command line name nobody and read the prices everybody reads.
 */
final class WholesaleBuyer
{
    private ?Closure $whoIsSignedIn = null;

    private bool $isNobody = false;

    private ?int $namedCustomer = null;

    /** @var array<int, WholesaleGroup|null> */
    private array $groups = [];

    public function __construct(private readonly WholesaleSettings $settings, private readonly WholesaleRepositoryInterface $wholesale)
    {
    }

    /** @param Closure(): (int|string|null) $whoIsSignedIn asked only when a price is worked out */
    public function isWhoeverIsSignedIn(Closure $whoIsSignedIn): void
    {
        $this->whoIsSignedIn = $whoIsSignedIn;
        $this->groups = [];
    }

    /** Runs what everybody reads: a feed, a cached page, what a search engine is told. */
    public function asNobody(Closure $work): mixed
    {
        $before = $this->isNobody;
        $this->isNobody = true;
        try {
            return $work();
        } finally {
            $this->isNobody = $before;
        }
    }

    /** Runs something of an order in the name of whose it is. */
    public function inTheNameOf(?int $customerId, Closure $work): mixed
    {
        [$nobodyBefore, $namedBefore] = [$this->isNobody, $this->namedCustomer];
        [$this->isNobody, $this->namedCustomer] = [$customerId === null, $customerId];
        try {
            return $work();
        } finally {
            [$this->isNobody, $this->namedCustomer] = [$nobodyBefore, $namedBefore];
        }
    }

    public function group(): ?WholesaleGroup
    {
        if ($this->isNobody || ($this->whoIsSignedIn === null && $this->namedCustomer === null && PaymentSettlementScope::current() === null) || !$this->settings->areOn()) {
            return null;
        }

        $customerId = $this->customerId();
        if ($customerId === null) {
            return null;
        }
        if (!array_key_exists($customerId, $this->groups)) {
            $this->groups[$customerId] = $this->wholesale->groupOf(customerId: $customerId);
        }

        return $this->groups[$customerId];
    }

    private function customerId(): ?int
    {
        if ($this->namedCustomer !== null) {
            return $this->namedCustomer;
        }
        $settlement = PaymentSettlementScope::current();
        $customerId = $settlement === null ? ($this->whoIsSignedIn)() : $settlement->registeredPayer?->id;

        return $customerId === null ? null : (int) $customerId;
    }
}
