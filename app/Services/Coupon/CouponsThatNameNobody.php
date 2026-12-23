<?php

namespace App\Services\Coupon;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\CouponService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The coupons whose form asks for no customer and whose row does not say "anybody" (owner-register decision §3.19).
 *
 * They already deduct at the checkout for whoever types the code and no list offers them. Answering them with 0 makes them visible to every
 * customer of their market, which is why nothing here runs by itself: an operator reads the list, then decides. Each answer is a line of the
 * audit trail, and that line is what puts the coupon back. A coupon somebody edited in between is theirs and stays as they left it.
 */
final class CouponsThatNameNobody
{
    private const ANSWERED = 'coupon.opened_to_everybody';

    private const PUT_BACK = 'coupon.put_back_as_it_was';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @return Collection<int, object> */
    public function waiting(): Collection
    {
        return $this->withoutAnAnswer()->orderBy('id')->get();
    }

    /**
     * The coupons whose form DID ask for a customer and got none. The decision does not answer them, so they are counted and never changed.
     */
    public function notOursToAnswer(): int
    {
        return DB::table('coupons')->whereNull('customer_id')->whereIn('coupon_type', CouponService::TYPES_THAT_NAME_A_CUSTOMER)->count();
    }

    /** @return int how many coupons were opened */
    public function openToEverybody(string $reason): int
    {
        $opened = DB::transaction(fn (): int => $this->withoutAnAnswer()->orderBy('id')->lockForUpdate()->get()->each(function (object $coupon) use ($reason): void {
            $now = now()->startOfSecond()->toDateTimeString();
            DB::table('coupons')->where('id', $coupon->id)->update(['customer_id' => 0, 'updated_at' => $now]);
            $this->audit->recordOrFail(
                action: self::ANSWERED,
                subject: ['type' => 'coupon', 'id' => $coupon->id],
                before: ['customer_id' => null, 'updated_at' => $coupon->updated_at],
                after: ['customer_id' => 0, 'updated_at' => $now],
                context: ['by' => 'console', 'code' => $coupon->code, 'reason' => $reason],
                country: $coupon->storefront_country ?? null,
            );
        })->count());

        cacheRemoveByType(type: 'shops');

        return $opened;
    }

    /** @return array{put_back: int, left_alone: int} */
    public function putBack(string $reason): array
    {
        $done = DB::transaction(function () use ($reason): array {
            $answers = AuditLog::query()->where('action', self::ANSWERED)->orderByDesc('id')->get()->unique('subject_id');
            $putBack = $answers->filter(fn (AuditLog $answer): bool => $this->putOneBack(answer: $answer, reason: $reason))->count();

            return ['put_back' => $putBack, 'left_alone' => $answers->count() - $putBack];
        });

        cacheRemoveByType(type: 'shops');

        return $done;
    }

    private function putOneBack(AuditLog $answer, string $reason): bool
    {
        $isAsWeLeftIt = DB::table('coupons')
            ->where('id', $answer->subject_id)
            ->where('customer_id', 0)
            ->where('updated_at', $answer->after['updated_at']);

        if ($isAsWeLeftIt->update(['customer_id' => null, 'updated_at' => $answer->before['updated_at']]) !== 1) {
            return false;
        }

        $this->audit->recordOrFail(
            action: self::PUT_BACK,
            subject: ['type' => 'coupon', 'id' => $answer->subject_id],
            before: $answer->after,
            after: $answer->before,
            context: ['by' => 'console', 'reason' => $reason],
            country: $answer->storefront_country,
        );

        return true;
    }

    private function withoutAnAnswer(): Builder
    {
        return DB::table('coupons')->whereNull('customer_id')->whereNotIn('coupon_type', CouponService::TYPES_THAT_NAME_A_CUSTOMER);
    }
}
