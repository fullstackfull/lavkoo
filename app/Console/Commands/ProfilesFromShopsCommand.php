<?php

namespace App\Console\Commands;

use App\Services\Profiles\ProfilesFromShops;
use Illuminate\Console\Command;

/** Says which shops would be given a public profile, and gives it to them when asked to write. Nothing is shown to a customer by it: the profiles are switched on in the panel. */
class ProfilesFromShopsCommand extends Command
{
    protected $signature = 'profiles:from-shops {--write : make the profiles; without it the command only says what it would make}';

    protected $description = 'Give every shop that sells here a public profile that reads its name and pictures from the shop. Without --write it changes nothing';

    public function handle(ProfilesFromShops $profiles): int
    {
        $plan = $profiles->plan();
        $this->line("{$plan['shops']} shops sell here, {$plan['with_profile']} have a profile.");
        foreach ($plan['to_make'] as $shop) {
            $this->line("  shop {$shop['id']} ({$shop['kind']}): {$shop['name']}");
        }
        $this->line("Addresses held by two shops: {$plan['shared_slugs']}. Followers written down twice: {$plan['followers_written_twice']}.");

        if (!$this->option('write')) {
            $this->info(count($plan['to_make']) . ' would be made. Nothing was changed; run again with --write.');

            return self::SUCCESS;
        }

        $this->info($profiles->write() . ' profiles were made.');

        return self::SUCCESS;
    }
}
