<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowItIsBooked;

/** A company that was looked at for a parcel, in what role, by which rule, and why not where it was put aside. */
final readonly class Candidate
{
    /**
     * @param int|null $ruleId null for a person's choice and for a supplier that sends its own goods
     * @param int $place the place the owner gave it, the smaller the sooner
     * @param AccountOfACompany|null $preparedBy who prepares the goods where that is somebody else
     * @param bool $bookedWithPreparing the order to prepare is the booking: no second one is made
     * @param list<Reason> $reasons empty for one that may
     */
    public function __construct(
        public AccountOfACompany $account,
        public CarrierRole $role,
        public ?string $service,
        public ?HowItIsBooked $booking,
        public string $name = '',
        public ?int $ruleId = null,
        public ?string $ruleTitle = null,
        public int $priority = 0,
        public int $place = 0,
        public bool $isShownToCustomer = false,
        public ?AccountOfACompany $preparedBy = null,
        public ?string $preparedByService = null,
        public bool $bookedWithPreparing = false,
        public ?KeptPrice $price = null,
        public array $reasons = [],
    ) {
    }

    public function priced(?KeptPrice $price): self
    {
        return new self(...['price' => $price] + get_object_vars($this));
    }

    /** @return array<string, mixed> what is kept with the parcel; no price of a carrier is in it, so it may be read by who may read the parcel */
    public function toArray(): array
    {
        return [
            'account' => $this->account->key(), 'role' => $this->role->value, 'service' => $this->service, 'booking' => $this->booking?->value, 'name' => $this->name,
            'rule_id' => $this->ruleId, 'rule_title' => $this->ruleTitle, 'priority' => $this->priority, 'place' => $this->place, 'shown' => $this->isShownToCustomer,
            'prepared_by' => $this->preparedBy?->key(), 'prepared_by_service' => $this->preparedByService, 'booked_with_preparing' => $this->bookedWithPreparing,
            'reasons' => array_map(static fn (Reason $reason): array => $reason->toArray(), $this->reasons),
        ];
    }

    /** @param array<string, mixed> $kept */
    public static function fromArray(array $kept): ?self
    {
        $account = AccountOfACompany::ofKey((string) ($kept['account'] ?? ''));
        $role = CarrierRole::tryFrom((string) ($kept['role'] ?? ''));

        return $account === null || $role === null ? null : new self(
            account: $account, role: $role, service: $kept['service'] ?? null, booking: HowItIsBooked::tryFrom((string) ($kept['booking'] ?? '')), name: (string) ($kept['name'] ?? ''),
            ruleId: $kept['rule_id'] ?? null, ruleTitle: $kept['rule_title'] ?? null, priority: (int) ($kept['priority'] ?? 0), place: (int) ($kept['place'] ?? 0),
            isShownToCustomer: (bool) ($kept['shown'] ?? false), preparedBy: AccountOfACompany::ofKey((string) ($kept['prepared_by'] ?? '')),
            preparedByService: $kept['prepared_by_service'] ?? null, bookedWithPreparing: (bool) ($kept['booked_with_preparing'] ?? false),
            reasons: array_map(Reason::fromArray(...), $kept['reasons'] ?? []),
        );
    }
}
