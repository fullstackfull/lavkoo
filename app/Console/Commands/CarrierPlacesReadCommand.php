<?php

namespace App\Console\Commands;

use App\Models\CarrierPlaceScope;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use App\Services\Geography\Matching\CarrierPlacesWork;
use Illuminate\Console\Command;

class CarrierPlacesReadCommand extends Command
{
    protected $signature = 'geography:carrier-places {--scope= : the number of one scope, whether its list is due or not}';

    protected $description = 'Read the places of the carriers whose lists are due, link what is certain and ask about what is needed';

    public function handle(CarrierPlacesSwitch $switch, CarrierPlacesWork $work): int
    {
        if (!$switch->isOn()) {
            $this->line('The places of the carriers are switched off; nothing to do.');

            return self::SUCCESS;
        }

        $scopes = $this->option('scope') === null ? $work->due() : CarrierPlaceScope::query()->on()->whereKey((int) $this->option('scope'))->get();
        foreach ($scopes as $scope) {
            $run = $work->goOn($scope);
            $this->line(sprintf('%s #%d %s: %s', $scope->carrier, $scope->account_id, $scope->country, $run === null ? 'nothing to read now' : trim($run->verdict . ' ' . $run->distinct_ids . ' ' . $run->reason)));
        }
        foreach ($this->option('scope') === null ? $work->toLookAt() : [] as $scope) {
            $this->line(sprintf('%s #%d %s: %d open questions', $scope->carrier, $scope->account_id, $scope->country, $work->lookAgain($scope)));
        }

        return self::SUCCESS;
    }
}
