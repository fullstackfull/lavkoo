<?php

namespace App\Services\DeliverySyria;

use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The number the courier Delivery Syria follows a parcel by, and how it comes to the order.
 *
 * It comes with the answer to the parcel. An answer that was lost on its way leaves a parcel that travels without a number here: the courier says so
 * itself when it is asked a second time, because it takes an invoice number only once. Such a parcel is not sent again. It is looked for in the
 * courier's own list, and a person can write the number down.
 */
class NumberOfAParcel
{
    public const WRITTEN_BY_HAND = 'order.parcel_number_written_by_hand';

    private const NAME_ON_THE_ORDER = 'Delivery Syria';

    /** The courier's own words for an invoice number it has already. */
    private const IS_KNOWN_ALREADY = '/already|exist|duplicat|taken|موجود|مسبق|مستخدم|مكرر/iu';

    private const PAGES_OF_ONE_LOOK = 3;

    private const LOOKS_AT_ONE_TIME = 5;

    private const FIRST_PAUSE_MINUTES = 10;

    /** After that a person asks the courier. */
    private const LOOKED_FOR_DURING_HOURS = 48;

    public function __construct(
        private readonly DeliverySyriaClient $client,
        private readonly AuditLogger $audit,
    ) {
    }

    /** Whether a refusal says that the courier holds this parcel from an earlier try. */
    public static function saysItIsKnown(string $message): bool
    {
        return preg_match(self::IS_KNOWN_ALREADY, $message) === 1;
    }

    /** @return array{parcel_id: mixed, tracking_number: mixed, wallet_status: mixed}|null the parcel of this invoice in the courier's list */
    public function lookUp(string $invoiceNo): ?array
    {
        foreach ([1, 0] as $paidOrNot) {
            for ($page = 1; $page <= self::PAGES_OF_ONE_LOOK; $page++) {
                $answer = $this->client->listParcels(visible: $paidOrNot, page: $page);
                if (empty($answer['success'])) {
                    return null;
                }

                $rows = $this->rowsOf($answer['data'] ?? null);
                foreach ($rows as $row) {
                    if (is_array($row) && (string) ($row['invoice_no'] ?? '') === $invoiceNo && !empty($row['tracking_number'])) {
                        return ['parcel_id' => $row['parcel_id'] ?? $row['id'] ?? null, 'tracking_number' => $row['tracking_number'], 'wallet_status' => $row['wallet_status'] ?? null];
                    }
                }

                if ($rows === [] || $page >= (int) ($answer['meta']['last_page'] ?? $answer['data']['last_page'] ?? 1)) {
                    break;
                }
            }
        }

        return null;
    }

    /** The parcel is with the courier. The row first and by itself: whatever happens to the order's line, it is not sent again. */
    public function write(int $orderId, array $columns, ?string $trackingNumber): void
    {
        $progress = !ParcelDispatch::isRecorded() ? [] : [
            'dispatch_state' => DeliverySyriaParcel::SENT,
            'last_error' => null,
            'next_attempt_at' => $trackingNumber === null ? now()->addMinutes(self::FIRST_PAUSE_MINUTES) : null,
        ];
        DeliverySyriaParcel::where('invoice_no', (string) $orderId)->update($progress + ['tracking_number' => $trackingNumber] + $columns);

        // The columns the panel writes for any courier company. By the query builder: no event of the order fires, so no stock and no earning moves.
        Order::where('id', $orderId)->update([
            'delivery_type' => 'third_party_delivery',
            'delivery_service_name' => self::NAME_ON_THE_ORDER,
            'third_party_delivery_tracking_id' => $trackingNumber,
            'delivery_man_id' => null,
            'updated_at' => now(),
        ]);
    }

    /** What the administration read at the courier. For every parcel, whatever became of its sending, and a line says who wrote which number. */
    public function writeByHand(Order $order, string $trackingNumber): void
    {
        $parcel = DeliverySyriaParcel::firstOrCreate(['invoice_no' => (string) $order->id], ['order_id' => $order->id]);
        $before = $parcel->tracking_number;
        $this->write(orderId: $order->id, columns: [], trackingNumber: $trackingNumber);

        if ($before !== $trackingNumber) {
            $this->audit->record(
                action: self::WRITTEN_BY_HAND,
                subject: ['type' => 'order', 'id' => $order->id],
                before: ['tracking_number' => $before],
                after: ['tracking_number' => $trackingNumber],
                country: $order->getAttribute(OrderStorefrontSnapshot::COLUMN),
            );
        }
    }

    /** What the clock does: a parcel without a number is looked for with longer and longer pauses. */
    public function lookForThoseUnknown(): void
    {
        $due = $this->withoutANumber()->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->limit(self::LOOKS_AT_ONE_TIME)->get();

        foreach ($due as $parcel) {
            // The next look first: a courier whose list cannot be read is not asked again the minute after.
            $minutes = (int) ($parcel->claimed_at ?? $parcel->created_at ?? now())->diffInMinutes(now(), true);
            $parcel->update(['next_attempt_at' => $minutes > self::LOOKED_FOR_DURING_HOURS * 60 ? null : now()->addMinutes(max(self::FIRST_PAUSE_MINUTES, $minutes))]);

            if (($found = $this->lookUp(invoiceNo: $parcel->invoice_no)) !== null) {
                $this->write(orderId: $parcel->order_id, columns: array_filter(['parcel_id' => $found['parcel_id'], 'wallet_status' => $found['wallet_status']]), trackingNumber: (string) $found['tracking_number']);
            }
        }
    }

    /** @return Collection<int, DeliverySyriaParcel> for the page of the courier: they travel, and nobody here can follow them */
    public function unknown(): Collection
    {
        return ParcelDispatch::isRecorded() ? $this->withoutANumber()->latest('id')->limit(50)->get() : new Collection();
    }

    private function withoutANumber(): Builder
    {
        return DeliverySyriaParcel::where('dispatch_state', DeliverySyriaParcel::SENT)->whereNull('tracking_number');
    }

    /** The list stands in `data`, or one level deeper where the answer is a page. */
    private function rowsOf(mixed $data): array
    {
        return !is_array($data) ? [] : (is_array($data['data'] ?? null) ? $data['data'] : (array_is_list($data) ? $data : []));
    }
}
