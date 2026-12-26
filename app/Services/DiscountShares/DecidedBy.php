<?php

namespace App\Services\DiscountShares;

/** The person who decided for a shop, and where: the owner of the shop or a member of its staff, in the panel or in the seller's app. */
final readonly class DecidedBy
{
    public const OWNER = 'seller';

    public const STAFF = 'seller_staff';

    public const PANEL = 'vendor_panel';

    public const APP = 'seller_app';

    public function __construct(public string $type, public ?int $id, public ?string $name, public string $through)
    {
    }

    /** @return array{decided_by_type: string, decided_by_id: int|null, decided_by_name: string|null, decided_through: string} */
    public function toArray(): array
    {
        return ['decided_by_type' => $this->type, 'decided_by_id' => $this->id, 'decided_by_name' => $this->name, 'decided_through' => $this->through];
    }
}
