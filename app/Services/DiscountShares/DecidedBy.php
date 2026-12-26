<?php

namespace App\Services\DiscountShares;

use App\Services\Marketplace\SellerPrincipal;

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

    /** Null for a key of the shop's own programs: nobody stands behind it to agree to anything. */
    public static function whoeverActs(SellerPrincipal $principal, string $through): ?self
    {
        return $principal->apiKeyId() !== null ? null : new self(
            type: $principal->isOwner() ? self::OWNER : self::STAFF, id: $principal->actorId(), name: $principal->actorLabel(), through: $through,
        );
    }

    /** @return array{decided_by_type: string, decided_by_id: int|null, decided_by_name: string|null, decided_through: string} */
    public function toArray(): array
    {
        return ['decided_by_type' => $this->type, 'decided_by_id' => $this->id, 'decided_by_name' => $this->name, 'decided_through' => $this->through];
    }
}
