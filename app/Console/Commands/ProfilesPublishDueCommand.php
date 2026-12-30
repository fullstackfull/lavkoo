<?php

namespace App\Console\Commands;

use App\Services\Profiles\ProfileSheets;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ProfilesPublishDueCommand extends Command
{
    protected $signature = 'profiles:publish-due';

    protected $description = 'Put the settings of the public profiles in force that were planned for a time that has come';

    public function handle(ProfileSheets $sheets): int
    {
        $this->line((Schema::hasTable('profile_setting_sheets') ? $sheets->publishDue() : 0) . ' published.');

        return self::SUCCESS;
    }
}
