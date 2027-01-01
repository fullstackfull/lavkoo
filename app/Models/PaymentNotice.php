<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One authentic notification of a payment provider, kept so that it can be heard again. It holds where to look and what the provider said of the money, and
 * nothing of the delivery itself: no body, no header, no address and nothing of the customer.
 *
 * @property int $id
 * @property int $payment_gateway_account_id
 * @property string $gateway
 * @property string $fingerprint
 * @property string $event
 * @property string|null $event_id
 * @property string|null $provider_reference
 * @property string|null $our_reference
 * @property string|null $refund_reference
 * @property array<string, mixed>|null $says
 * @property string $state
 * @property string|null $waits_for
 * @property int $deliveries
 * @property int $tries
 */
class PaymentNotice extends Model
{
    /** Not heard yet, or the provider's answer was cut off: it is heard again. */
    public const WAITING = 'waiting';

    public const HEARD = 'heard';

    /** About a refund, which the engine has no door for yet. */
    public const WAITING_FOR_REFUNDS = 'waiting_for_refunds';

    /** Heard again as often as it is worth, and still about no attempt of this account. A person looks at it. */
    public const GIVEN_UP = 'given_up';

    protected $fillable = [
        'payment_gateway_account_id', 'gateway', 'fingerprint', 'event', 'event_id', 'provider_reference', 'our_reference', 'refund_reference', 'says',
        'state', 'waits_for', 'deliveries', 'tries',
    ];

    protected $casts = ['payment_gateway_account_id' => 'integer', 'says' => 'array', 'deliveries' => 'integer', 'tries' => 'integer'];
}
