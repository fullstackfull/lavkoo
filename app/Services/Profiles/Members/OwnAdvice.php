<?php

namespace App\Services\Profiles\Members;

use App\Services\Profiles\Credit\ProfileLinks;
use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;
use Modules\AI\app\Services\CreatorAdvice\Finding;

/** The suggestions a person reads about the own page: those that end in something this person may do there. */
class OwnAdvice
{
    public function __construct(private readonly CreatorAdvice $advice, private readonly ProfileLinks $links)
    {
    }

    /** @return list<Finding> */
    public function of(MemberPrincipal $member): array
    {
        return $this->advice->toldTo($member->profile, array_keys(array_filter([
            Finding::TO_PAGE => $member->may('words') || $member->may('pictures'),
            Finding::TO_GOODS => $member->may('goods'),
            Finding::TO_LINKS => $this->links->areSeen(),
        ])));
    }
}
