<?php

namespace App\Services\Fulfillment\Decision\Returns;

use App\Models\WhoShipsReturn;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;

/** Who brings goods back or exchanges them, and whether that company may be asked now. */
final readonly class WayBack
{
    /**
     * @param AccountOfACompany $account the account to ask; the one that brought the parcel where nobody else was chosen
     * @param bool $isByWhoBroughtIt false where another company was chosen: it never heard of the parcel, so it is asked for a parcel of its own
     * @param list<Reason> $waitsFor why it waits for a person; empty where the company may be asked
     */
    public function __construct(
        public WhoShipsReturn $row,
        public WhoShips $answer,
        public AccountOfACompany $account,
        public ?string $service,
        public bool $isByWhoBroughtIt,
        public array $waitsFor = [],
    ) {
    }

    public function mayBeAsked(): bool
    {
        return $this->waitsFor === [];
    }
}
