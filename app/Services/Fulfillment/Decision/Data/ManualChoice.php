<?php

namespace App\Services\Fulfillment\Decision\Data;

/** A person names the company for one parcel. What its contract does not cover stays refused, and a ban of the owner too, unless it lets the role of this person pass it. */
final readonly class ManualChoice
{
    public function __construct(public AccountOfACompany $account, public ?string $service = null, public ?int $by = null, public ?int $roleOfWhoChose = null)
    {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['account' => $this->account->key(), 'service' => $this->service, 'by' => $this->by, 'role' => $this->roleOfWhoChose];
    }

    /** @param array<string, mixed> $kept */
    public static function fromArray(array $kept): ?self
    {
        $account = AccountOfACompany::ofKey((string) ($kept['account'] ?? ''));

        return $account === null ? null : new self($account, $kept['service'] ?? null, $kept['by'] ?? null, $kept['role'] ?? null);
    }
}
