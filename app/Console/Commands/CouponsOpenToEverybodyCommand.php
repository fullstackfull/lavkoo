<?php

namespace App\Console\Commands;

use App\Exceptions\AuditLineNotWrittenException;
use App\Services\Coupon\CouponsThatNameNobody;
use Illuminate\Console\Command;

/** Lists by default. Writing makes every listed coupon visible to every customer of its market, so it takes its own flag and a reason. */
class CouponsOpenToEverybodyCommand extends Command
{
    protected $signature = 'coupons:open-to-everybody
        {--write : Store "anybody" on the coupons listed. Without this the command reports and writes nothing}
        {--put-back : Give back the coupons an earlier run changed, except those somebody has edited since}
        {--reason= : Required with --write and --put-back. Recorded on the audit trail beside each coupon}';

    protected $description = 'The coupons whose type asks for no customer and whose row does not say anybody may use them (reports unless --write)';

    public function handle(CouponsThatNameNobody $coupons): int
    {
        $reason = trim((string) $this->option('reason'));

        if ($this->option('write') && $this->option('put-back')) {
            $this->error('--write and --put-back are opposite steps: ask for one of them.');

            return self::FAILURE;
        }

        if (!$this->option('write') && !$this->option('put-back')) {
            return $this->report($coupons);
        }

        if ($reason === '') {
            $this->error('Say why: --reason is kept on the audit trail beside each coupon.');

            return self::FAILURE;
        }

        try {
            if ($this->option('write')) {
                $this->info("{$coupons->openToEverybody(reason: $reason)} coupons now belong to everybody.");
            } else {
                $done = $coupons->putBack(reason: $reason);
                $this->info("{$done['put_back']} coupons are as they were. {$done['left_alone']} were changed since, or put back already, and were left alone.");
            }
        } catch (AuditLineNotWrittenException $refusal) {
            $this->error("Nothing was changed: {$refusal->getMessage()}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function report(CouponsThatNameNobody $coupons): int
    {
        $waiting = $coupons->waiting();

        $this->table(
            ['id', 'code', 'type', 'added by', 'seller', 'status', 'market', 'created'],
            $waiting->map(static fn (object $coupon): array => [
                $coupon->id, $coupon->code, $coupon->coupon_type, $coupon->added_by, $coupon->seller_id, $coupon->status,
                $coupon->storefront_country ?? '-', $coupon->created_at,
            ])->all(),
        );
        $this->info("{$waiting->count()} coupons would be opened to every customer of their market. Nothing was written: --write does it.");

        if (($unanswered = $coupons->notOursToAnswer()) > 0) {
            $this->warn("{$unanswered} more name no customer although their form asks for one. They are never changed here: their seller decides.");
        }

        return self::SUCCESS;
    }
}
