<?php

namespace App\Console\Commands;

use App\Services\Coupon\PastCouponUses;
use Illuminate\Console\Command;

/** Reports by default. What it writes counts against the total cap and the budget of the coupons, so writing takes its own flag. */
class CouponsRecordPastUsesCommand extends Command
{
    protected $signature = 'coupons:record-past-uses
        {--write : Record the uses reported. Without this the command counts them and writes nothing}';

    protected $description = 'The uses of coupons that orders carry and the redemption ledger does not (reports unless --write)';

    public function handle(PastCouponUses $uses): int
    {
        if (!$uses->canBeKept()) {
            $this->error('There is no redemption ledger yet: run the migrations first.');

            return self::FAILURE;
        }

        $done = $uses->count(write: (bool) $this->option('write'));

        $this->info("{$done['recorded']} checkouts with a coupon are in the ledger already.");
        $this->info($this->option('write')
            ? "{$done['written']} more were written to it."
            : "{$done['waiting']} more are not. Nothing was written: --write records them.");

        if ($done['of_no_coupon'] > 0) {
            $this->warn("{$done['of_no_coupon']} orders carry a code no coupon of their time has any more. They are counted here and never written.");
        }

        return self::SUCCESS;
    }
}
