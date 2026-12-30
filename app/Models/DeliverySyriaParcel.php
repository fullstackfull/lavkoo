<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Links a platform order to its Delivery Syria courier parcel and records the courier's reported
 * delivery status (optional integration).
 *
 * The order's own delivery_service_name / third_party_delivery_tracking_id columns still hold the
 * human-facing courier name and tracking id; this row is the integration's private ledger — the exact
 * invoice_no we sent (for idempotent re-dispatch), the wallet outcome, and the latest webhook status,
 * kept separate from the platform's financially-loaded order_status.
 */
class DeliverySyriaParcel extends Model
{
    public const WALLET_DEDUCTED = 'deducted';
    public const WALLET_PENDING = 'pending_payment';

    /** How far the sending is ({@see \App\Services\DeliverySyria\ParcelDispatch}); null on a row from before it was written down. */
    public const WAITS_FOR_PAYMENT = 'waits_for_payment';
    public const QUEUED = 'queued';
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const FAILED = 'failed';
    public const NOT_NEEDED = 'not_needed';

    /** The states a person may send the parcel from. */
    public const NOT_WITH_THE_COURIER = [self::WAITS_FOR_PAYMENT, self::QUEUED, self::FAILED, self::NOT_NEEDED];

    protected $fillable = [
        'order_id', 'invoice_no', 'parcel_id', 'tracking_number', 'wallet_status', 'delivery_charge',
        'company_type', 'governorate', 'weight', 'courier_status', 'courier_status_label', 'note',
        'status_updated_at', 'dispatch_state', 'attempts', 'last_error', 'claimed_at', 'next_attempt_at',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'delivery_charge' => 'decimal:2',
        'weight' => 'decimal:3',
        'courier_status' => 'integer',
        'status_updated_at' => 'datetime',
        'attempts' => 'integer',
        'claimed_at' => 'datetime',
        'next_attempt_at' => 'datetime',
    ];

    /** The translation key of how far it is, as the panel says it; null where there is nothing to say. */
    public function wordOfItsState(): ?string
    {
        return match ($this->dispatch_state) {
            self::WAITS_FOR_PAYMENT => translate('this_parcel_waits_until_the_payment_of_the_order_is_confirmed'),
            self::QUEUED => $this->attempts > 0 ? translate('the_courier_did_not_answer_the_parcel_is_sent_again_soon') : translate('this_parcel_is_on_its_way_to_the_courier'),
            self::SENDING => translate('this_parcel_is_being_sent_to_the_courier_right_now'),
            self::FAILED => translate('the_courier_did_not_take_this_parcel'),
            self::SENT => $this->isWithoutANumber() ? translate('the_courier_has_this_parcel_but_its_number_did_not_reach_the_shop') : null,
            default => null,
        };
    }

    public function isWithoutANumber(): bool
    {
        return $this->dispatch_state === self::SENT && empty($this->tracking_number);
    }

    public function isWithTheCourier(): bool
    {
        return !empty($this->parcel_id) || $this->dispatch_state === self::SENT;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
