<?php

namespace App\Console\Commands;

use App\Services\Audit\TiesKeptOutside;
use App\Services\Audit\TrailLinks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Made to run every night: says whether the panel's audit trail is what it was, and ties the lines written since. */
class AuditVerifyCommand extends Command
{
    private const SHOWN = 20;

    protected $signature = 'gcc:audit:verify {--begin-anew : You know why the ties kept outside do not fit or why lines have no seal, such as an older copy of the database put back or a program that was still running during the update: from now on neither is an alarm, for the lines it lists}';

    protected $description = 'Say whether a line of the panel\'s audit trail was changed, removed or put in past the application, and tie the lines written since the last run. It changes no line';

    public function handle(TrailLinks $links, TiesKeptOutside $outside): int
    {
        if (!TrailLinks::areThere()) {
            $this->error('The audit trail has no seals yet: run php artisan migrate.');

            return self::FAILURE;
        }

        if ($this->option('begin-anew')) {
            $this->beginAnew(links: $links);
        }

        $found = $links->verify();
        $tied = $links->link();
        $newest = $links->newest();
        $places = $newest === null ? [] : $outside->keep(tie: $newest);

        foreach (array_slice($found['broken'], 0, self::SHOWN) as $sentence) {
            $this->error($sentence);
        }

        if ($found['unknown_key'] > 0) {
            $this->warn("{$found['unknown_key']} seal(s) were made with another APP_KEY and cannot be read. Put that key into APP_PREVIOUS_KEYS to check them.");
        }

        if ($found['other_clock'] > 0) {
            $this->warn("The time of {$found['other_clock']} line(s) is read some hours apart from the moment they were written: the time zone of the shop or of its database was changed, or these times were.");
        }

        if ($found['accepted_unsealed'] > 0) {
            $this->warn("{$found['accepted_unsealed']} line(s) have no seal and were accepted with --begin-anew, by their numbers: {$outside->accepted()}. Any other is an alarm.");
        }

        if ($found['untied_since'] !== null) {
            Log::warning('audit_trail.was_not_tied', ['since' => $found['untied_since']]);
            $this->warn("Lines since {$found['untied_since']} were not tied. That is so at the first run and after nights without one; otherwise ties were taken away.");
        }

        if ($found['broken'] !== []) {
            Log::critical('audit_trail.was_changed', ['places' => count($found['broken']), 'first' => $found['broken'][0]]);
            $this->error(count($found['broken']) . ' place(s) of the audit trail are not what they were.');

            return self::FAILURE;
        }

        $this->info("The audit trail holds: {$found['tied']} line(s) tied and {$found['sealed']} sealed. {$tied} more tied now.");
        if ($newest !== null) {
            $this->line("The newest tie is number {$newest->id}, {$newest->seal}. Written outside the database into: " . implode(', ', $places) . '.');
        }

        return self::SUCCESS;
    }

    private function beginAnew(TrailLinks $links): void
    {
        ['accepted' => $accepted, 'refused' => $refused] = $links->beginAnew();
        foreach ($accepted as $line) {
            $this->line("Accepted without a seal: line {$line->id} ({$line->action}) of {$line->created_at}");
        }

        if ($accepted !== []) {
            $this->warn('Whether these lines ever had a seal cannot be told from the database. Look at each: one you cannot explain was changed or put in past the application.');
        }

        if ($refused > 0) {
            $this->warn("{$refused} line(s) without a seal were not accepted: they were tied once, and that tie does not hold any more or is gone.");
        }
    }
}
