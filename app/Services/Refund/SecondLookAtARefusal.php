<?php

namespace App\Services\Refund;

use App\Models\Order;
use App\Models\RefundObjection;
use App\Models\RefundRequest;
use App\Models\VendorLedgerEntry;
use App\Services\AuditLogger;
use App\Services\Marketplace\OperationsPolicy;
use App\Services\Platform\Policy;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A customer whose return a shop refused, or did not answer in time, may ask the platform once to look at it again.
 *
 * The request goes back to waiting and only the platform decides it from then on. The shop may say its side while it waits. What the shop earned with the line is not
 * let go before the platform has decided. A decision of the platform is the last one.
 */
final class SecondLookAtARefusal
{
    /** The name of the rule on the page of operating rules: the days a customer has after a refusal, and none while the owner has set none. */
    public const DAYS = 'second_look_days';

    public const AGAINST_A_REFUSAL = 'refusal';

    public const AGAINST_SILENCE = 'silence';

    private const TABLE = 'refund_objections';

    private const PENDING_ON_THE_LINE = 1;

    public function __construct(private readonly OperationsPolicy $operations, private readonly AuditLogger $audit)
    {
    }

    public static function days(): int
    {
        return Schema::hasTable(self::TABLE) ? (int) app(Policy::class)->get(self::DAYS) : 0;
    }

    public static function isOffered(): bool
    {
        return self::days() > 0;
    }

    /** Against what this request may be looked at again, or null when it may not. */
    public function against(RefundRequest $refund): ?string
    {
        if (!self::isOffered() || $refund->change_by === 'admin' || $refund->order?->seller_is !== 'seller' || $this->of($refund) !== null) {
            return null;
        }

        return match (true) {
            $refund->status === 'rejected' && $this->refusedAt($refund)->copy()->addDays(self::days())->isFuture() => self::AGAINST_A_REFUSAL,
            $refund->status === 'pending' && $refund->created_at?->copy()->addHours($this->operations->returnsResponseHours())->isPast() => self::AGAINST_SILENCE,
            default => null,
        };
    }

    /** The last moment a refusal can be spoken against, for the customer to read. */
    public function until(RefundRequest $refund): ?CarbonInterface
    {
        return $refund->status === 'rejected' ? $this->refusedAt($refund)->copy()->addDays(self::days()) : null;
    }

    public function of(RefundRequest $refund): ?RefundObjection
    {
        return Schema::hasTable(self::TABLE) ? RefundObjection::query()->where('refund_request_id', $refund->id)->first() : null;
    }

    /** @param array<array-key, UploadedFile> $images */
    public function ask(RefundRequest $refund, string $message, array $images = []): ?RefundObjection
    {
        if ($this->against($refund) === null) {
            return null;
        }
        $kept = PicturesOfAReturn::keep($images);

        return DB::transaction(function () use ($refund, $message, $kept): ?RefundObjection {
            DB::table('refund_requests')->where('id', $refund->id)->lockForUpdate()->value('id');
            $held = RefundRequest::query()->withoutGlobalScopes()->findOrFail($refund->id);
            $against = $this->against($held);
            if ($against === null) {
                return null;
            }

            $objection = RefundObjection::query()->create([
                'refund_request_id' => $held->id, 'order_id' => $held->order_id, 'against' => $against, 'message' => $message, 'images' => $kept, 'state' => RefundObjection::OPEN,
            ]);
            DB::table('refund_requests')->where('id', $held->id)->update(['status' => 'pending', 'change_by' => 'admin', 'updated_at' => now()]);
            DB::table('order_details')->where('id', $held->order_details_id)->update(['refund_request' => self::PENDING_ON_THE_LINE, 'updated_at' => now()]);
            DB::table('refund_statuses')->insert([
                'refund_request_id' => $held->id, 'change_by' => 'customer', 'change_by_id' => $held->customer_id, 'status' => 'pending', 'message' => $message,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->holdWhatTheLineEarned($held->order_details_id);
            $this->audit->record(
                action: 'order.refund_objected',
                subject: ['type' => 'refund_request', 'id' => $held->id],
                context: ['order_id' => $held->order_id, 'against' => $against],
                country: Order::query()->withoutGlobalScopes()->find($held->order_id)?->storefront_country,
            );

            return $objection;
        });
    }

    /**
     * The shop says its side, once and while the platform has not decided.
     *
     * @param array<array-key, UploadedFile> $images
     */
    public function answer(RefundRequest $refund, string $message, array $images = []): bool
    {
        $waits = RefundObjection::query()->where(['refund_request_id' => $refund->id, 'state' => RefundObjection::OPEN])->whereNull('shop_answered_at');

        return $waits->exists() && $waits->update([
            'shop_answer' => $message, 'shop_images' => json_encode(PicturesOfAReturn::keep($images)), 'shop_answered_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** The platform has decided. */
    public function close(int|string $refundId): void
    {
        if (Schema::hasTable(self::TABLE)) {
            RefundObjection::query()->where(['refund_request_id' => $refundId, 'state' => RefundObjection::OPEN])->update(['state' => RefundObjection::CLOSED, 'closed_at' => now(), 'updated_at' => now()]);
        }
    }

    /** How many wait for the platform. */
    public static function waiting(): int
    {
        return Schema::hasTable(self::TABLE) ? RefundRequest::query()->whereIn('id', self::openRequests())->count() : 0;
    }

    public static function openRequests(): Builder
    {
        return DB::table(self::TABLE)->where('state', RefundObjection::OPEN)->select('refund_request_id');
    }

    /** The lines of orders whose return is being looked at again: what they earned waits as long. */
    public static function linesThatWait(): ?Builder
    {
        return Schema::hasTable(self::TABLE) && Schema::hasTable('refund_requests')
            ? DB::table('refund_requests')->whereIn('id', self::openRequests())->select('order_details_id')
            : null;
    }

    /** Until when the shop is expected to say its side. */
    public function shopHasUntil(RefundObjection $objection): CarbonInterface
    {
        return $objection->created_at->copy()->addHours($this->operations->returnsResponseHours());
    }

    /** What is not in a settlement yet goes back to waiting; the night's release passes over it while the platform looks. */
    private function holdWhatTheLineEarned(int $lineId): void
    {
        if (Schema::hasTable('vendor_ledger_entries')) {
            VendorLedgerEntry::query()
                ->where(['reference_type' => 'order_details', 'reference_id' => $lineId, 'status' => VendorLedgerEntry::STATUS_AVAILABLE])
                ->whereNull('settlement_id')->whereNotNull('available_at')
                ->update(['status' => VendorLedgerEntry::STATUS_PENDING, 'updated_at' => now()]);
        }
    }

    private function refusedAt(RefundRequest $refund): CarbonInterface
    {
        return $refund->refundStatus()->where('status', 'rejected')->latest('id')->first()?->created_at ?? $refund->updated_at;
    }
}
