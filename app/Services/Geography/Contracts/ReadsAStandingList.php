<?php

namespace App\Services\Geography\Contracts;

use App\Services\Geography\Data\CarrierScope;

/**
 * Said by the adapter of a carrier whose list was kept before there were scopes. Its scope reads and writes those rows, so that one decision answers the old
 * screens, the old commands and the new centre alike.
 */
interface ReadsAStandingList
{
    /** The country whose account the list was kept for, '' for the platform-wide one; null where this scope has a list of its own. */
    public function standingList(CarrierScope $scope): ?string;
}
