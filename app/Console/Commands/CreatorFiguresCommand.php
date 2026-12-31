<?php

namespace App\Console\Commands;

use App\Models\Profile\ProfileMember;
use App\Services\Profiles\Members\MemberLetters;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class CreatorFiguresCommand extends Command
{
    protected $signature = 'creators:write-figures';

    protected $description = 'Write to each person who looks after a page what their links brought in the last days, once a month, where the shop has that on';

    public function handle(MemberLetters $letters): int
    {
        $written = 0;
        if (Schema::hasTable('profile_letters')) {
            ProfileMember::query()->with(['account', 'profile'])->where('state', ProfileMember::ACTIVE)->each(static function (ProfileMember $member) use ($letters, &$written): void {
                $written += (int) $letters->figures($member);
            });
        }
        $this->line("$written written.");

        return self::SUCCESS;
    }
}
