<?php

namespace App\Console\Commands;

use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Lays the markets this shop prepares as drafts. Dry unless --apply. It opens no market, and one that is past being a draft is left as it is. */
class MarketsDraftCommand extends Command
{
    protected $signature = 'gcc:markets:draft
        {--apply : lay the drafts; without it the plan is printed and nothing is written}
        {--by= : who decides it: the name of the person, for the audit line of each market}';

    protected $description = 'Lay the markets this shop prepares into the register of markets, as drafts; dry unless --apply';

    public function handle(MarketDraftFile $file, MarketDrafts $drafts): int
    {
        if (!$file->exists()) {
            $this->info('This shop prepares no markets: there is nothing to lay.');

            return self::SUCCESS;
        }

        try {
            $plan = $this->option('apply') ? $drafts->lay(by: (string) $this->option('by')) : $drafts->plan();
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->table(['market', 'what happens', 'why', 'is given', 'stays as it is here', 'governorates', 'cities'], array_map(static fn (array $market): array => [
            $market['code'],
            $market['what'],
            str_replace('_', ' ', (string) $market['why']),
            implode(', ', array_keys($market['given'])),
            implode(', ', array_keys($market['differences'])),
            $market['places']['regions'],
            $market['places']['cities'],
        ], $plan));
        $this->info($this->option('apply') ? 'Laid. No market was opened.' : 'Dry run: nothing was written. Add --apply --by="your name" to lay them.');

        return self::SUCCESS;
    }
}
