<?php

namespace App\Console\Commands;

use App\Services\Audit\TrailLinks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Made to run every night: says whether the panel's audit trail is what it was, and ties the lines written since. */
class AuditVerifyCommand extends Command
{
    private const SHOWN = 20;

    protected $signature = 'gcc:audit:verify';

    protected $description = 'Say whether a line of the panel\'s audit trail was changed, removed or put in past the application, and tie the lines written since the last run. It changes no line';

    public function handle(TrailLinks $links): int
    {
        if (!TrailLinks::areThere()) {
            $this->error('The audit trail has no seals yet: run php artisan migrate.');

            return self::FAILURE;
        }

        $found = $links->verify();
        $tied = $links->link();

        foreach (array_slice($found['broken'], 0, self::SHOWN) as $sentence) {
            $this->error($sentence);
        }

        if ($found['unknown_key'] > 0) {
            $this->warn("{$found['unknown_key']} seal(s) were made with another APP_KEY and cannot be read. Put that key into APP_PREVIOUS_KEYS to check them.");
        }

        if ($found['broken'] !== []) {
            Log::critical('audit_trail.was_changed', ['places' => count($found['broken']), 'first' => $found['broken'][0]]);
            $this->error(count($found['broken']) . ' place(s) of the audit trail are not what they were.');

            return self::FAILURE;
        }

        $this->info("The audit trail holds: {$found['tied']} line(s) tied and {$found['sealed']} sealed. {$tied} more tied now.");
        $newest = DB::table('audit_log_links')->orderByDesc('id')->first();
        if ($newest !== null) {
            $this->line("The newest tie is number {$newest->id}, {$newest->seal}. Kept somewhere else, it shows later that nobody began the trail anew.");
        }

        return self::SUCCESS;
    }
}
