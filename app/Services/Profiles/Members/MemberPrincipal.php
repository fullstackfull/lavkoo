<?php

namespace App\Services\Profiles\Members;

use App\Models\Profile\PublicProfile;
use Illuminate\Http\Request;

/** Who acts on a public page, on which one, and what they may change there. It is not a principal of a seller, so no door of a seller can be given one. */
final readonly class MemberPrincipal
{
    public const ON_THE_REQUEST = 'profile_member';

    /** What somebody can be allowed to change. There is no ability that means all of them, for an owner neither. */
    public const ABILITIES = ['words', 'pictures', 'look', 'goods', 'networks'];

    /** @param list<string> $abilities */
    public function __construct(public int $sellerId, public PublicProfile $profile, public array $abilities)
    {
    }

    public function may(string $ability): bool
    {
        return in_array($ability, $this->abilities, true);
    }

    public static function of(Request $request): self
    {
        return $request->attributes->get(self::ON_THE_REQUEST) ?? abort(403);
    }
}
