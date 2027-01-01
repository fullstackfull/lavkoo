<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\LendingProgramme;
use App\Enums\Bnpl\PlansAreSeen;
use App\Enums\Bnpl\ProgrammeStanding;
use App\Enums\Bnpl\SaidByAProvider;

/**
 * One company that lends, at one gateway: what the papers of that gateway say, with their address and the day they were read. Nothing here is true of the
 * same company at another gateway, and nothing here opens it: a contract, an account and the switches do.
 */
final readonly class ProgrammeAt
{
    /** What the gateway calls it in a call of the server, on its own page, and in its package for an app. */
    public const BY_THE_SERVER = 'server';

    public const ON_ITS_PAGE = 'page';

    public const IN_THE_APP = 'app';

    /**
     * @param array<self::*, string> $names only those that are written somewhere; a place without one is never filled from another
     * @param string|null $accountField the field of the account that says the rest: a number or a name the contract gives
     * @param SaidByAProvider $inItsAppPackage where not, an app pays on the page of the gateway
     * @param string|null $least null where no paper names a limit: it is the contract's then, and is written in the panel
     */
    public function __construct(
        public LendingProgramme $programme,
        public string $gateway,
        public ProgrammeStanding $standing,
        public string $source,
        public string $readOn,
        public array $names = [],
        public ?string $accountField = null,
        public PlansAreSeen $plans = PlansAreSeen::NOT_SAID,
        public SaidByAProvider $inItsAppPackage = SaidByAProvider::NOT_SAID,
        public SaidByAProvider $cancels = SaidByAProvider::NOT_SAID,
        public SaidByAProvider $givesBack = SaidByAProvider::NOT_SAID,
        public SaidByAProvider $givesBackAPart = SaidByAProvider::NOT_SAID,
        public string $country = 'EG',
        public string $currency = 'EGP',
        public ?string $least = null,
        public ?string $greatest = null,
    ) {
    }

    public function nameAt(string $place): ?string
    {
        return $this->names[$place] ?? null;
    }
}
