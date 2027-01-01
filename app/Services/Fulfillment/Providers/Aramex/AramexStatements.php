<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Models\DirectFile;
use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;

/** What Aramex collected and handed over. The contract has no operation that reads it, so it comes in a file, in our own columns. */
class AramexStatements
{
    public function __construct(private readonly DirectFileDesk $files)
    {
    }

    public function look(AramexAccount $account, string $path, string $name, ?int $by = null): DirectFile
    {
        $this->refuseWhatIsShut($account);

        return $this->files->look($account->config, DirectFileDesk::STATEMENT, $path, $name, $by);
    }

    public function take(AramexAccount $account, DirectFile $file, ?int $by = null): int
    {
        $this->refuseWhatIsShut($account);

        return $this->files->take($file, $account->config, $by);
    }

    private function refuseWhatIsShut(AramexAccount $account): void
    {
        if (!$account->isOpen(AramexSwitch::Collecting)) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
    }
}
