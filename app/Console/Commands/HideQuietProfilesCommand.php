<?php

namespace App\Console\Commands;

use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\QuietProfiles;
use Illuminate\Console\Command;

class HideQuietProfilesCommand extends Command
{
    protected $signature = 'profiles:hide-quiet';

    protected $description = 'Hide the pages of people nothing happens on, where the shop lets this be done by itself';

    public function handle(QuietProfiles $quiet, ProfileSettings $settings): int
    {
        $hidden = $quiet->isOn() && $settings->get('quiet.by_itself') && $quiet->areOpeningsCounted() ? $quiet->hide() : 0;
        $this->line("$hidden hidden.");

        return self::SUCCESS;
    }
}
