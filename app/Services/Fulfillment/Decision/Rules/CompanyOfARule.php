<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\HowItIsBooked;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;

/** One company a rule names: its account and service, its place among the others, and how it is booked. */
final readonly class CompanyOfARule
{
    /**
     * @param int $place the smaller the sooner; a later place is the way out the owner agreed to
     * @param AccountOfACompany|null $preparedBy who prepares the goods where that is somebody else than who carries them
     * @param int|null $mostADay how many parcels a day this rule gives it, by the clock of the shop
     */
    public function __construct(
        public AccountOfACompany $account,
        public ?string $service = null,
        public int $place = 1,
        public HowItIsBooked $booking = HowItIsBooked::AfterApproval,
        public bool $isShownToCustomer = false,
        public ?AccountOfACompany $preparedBy = null,
        public ?string $preparedByService = null,
        public ?int $mostADay = null,
    ) {
    }

    /**
     * @param array<string, mixed> $said
     * @throws NotAllowed
     */
    public static function fromArray(array $said): self
    {
        $word = static fn (string $key): ?string => is_string($said[$key] ?? null) && trim($said[$key]) !== '' ? trim($said[$key]) : null;
        $account = AccountOfACompany::ofKey((string) $word('account'));
        $preparedBy = $word('prepared_by') === null ? null : AccountOfACompany::ofKey($word('prepared_by'));
        if ($account === null || ($word('prepared_by') !== null && $preparedBy === null)) {
            throw new NotAllowed([new Reason(key: 'a_rule_names_an_account_that_is_not_there', repairKey: 'choose_another_account')]);
        }

        return new self(
            account: $account, service: $word('service'), place: max(1, (int) ($said['place'] ?? 1)),
            booking: HowItIsBooked::tryFrom((string) $word('booking')) ?? HowItIsBooked::AfterApproval, isShownToCustomer: (bool) ($said['shown'] ?? false),
            preparedBy: $preparedBy, preparedByService: $word('prepared_by_service'),
            mostADay: is_numeric($said['most_a_day'] ?? null) ? max(0, (int) $said['most_a_day']) : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'account' => $this->account->key(), 'service' => $this->service, 'place' => $this->place, 'booking' => $this->booking->value, 'shown' => $this->isShownToCustomer,
            'prepared_by' => $this->preparedBy?->key(), 'prepared_by_service' => $this->preparedByService, 'most_a_day' => $this->mostADay,
        ];
    }

    /** The same company for the same thing, whatever rule names it. */
    public function mark(): string
    {
        return implode('|', [$this->account->key(), $this->service, $this->preparedBy?->key(), $this->preparedByService]);
    }
}
