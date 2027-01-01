<?php

namespace App\Console\Commands;

use App\Models\AddressRegion;
use App\Services\Geography\Directory\StandingLists;
use Illuminate\Console\Command;
use InvalidArgumentException;

class GeographyLinkOldCommand extends Command
{
    protected $signature = 'geography:link-old
        {country? : two letters; all countries of the standing lists without it}
        {--apply : write the links; without it the command says what it would do}
        {--region= : lead this region of the standing list to --place}
        {--city= : lead this city of the standing list to --place}
        {--place= : the number of the place in the directory}';

    protected $description = 'Lead the regions and cities that saved addresses name to the places of the directory. Only what is certain is linked; no address is changed';

    public function handle(StandingLists $lists): int
    {
        if ($this->option('place') !== null) {
            return $this->decide($lists);
        }
        $countries = $this->argument('country') !== null ? [strtoupper($this->argument('country'))] : AddressRegion::query()->distinct()->orderBy('country_code')->pluck('country_code')->all();
        foreach ($countries as $country) {
            $report = $lists->link(country: $country, isWritten: (bool) $this->option('apply'));
            $this->line("{$country}: linked {$report['linked']}, for a person {$report['unsure']}, linked before {$report['stood']}");
        }
        if (!$this->option('apply')) {
            $this->line('Nothing was written. Run again with --apply.');
        }

        return self::SUCCESS;
    }

    private function decide(StandingLists $lists): int
    {
        $kind = $this->option('region') !== null ? StandingLists::REGION : StandingLists::CITY;
        try {
            $lists->decide(kind: $kind, number: (int) $this->option($kind), placeId: (int) $this->option('place'), by: null);
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }
        $this->info('Linked.');

        return self::SUCCESS;
    }
}
