<?php

namespace App\Models;

use App\Services\CustomerMessages\MessageKind;
use App\Services\Marketing\MarketingConsent;
use App\Traits\HidesCustomerBalances;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing the shop has to say to one customer.
 *
 * @property int $id
 * @property string $once
 * @property MessageKind $kind
 * @property int|null $customer_id
 * @property string $recipient
 * @property string|null $market
 * @property int|null $order_id
 * @property int|null $product_id
 * @property int|null $subject_id
 * @property array<string, mixed>|null $facts
 * @property string $status
 * @property string|null $reason
 * @property string|null $channel
 * @property int $attempts
 * @property Carbon|null $not_before
 * @property Carbon|null $sent_at
 * @property Carbon|null $opened_at
 * @property Carbon $created_at
 */
class CustomerMessage extends Model
{
    use HidesCustomerBalances;

    public const WAITING = 'waiting';
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const HELD = 'held';
    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected $casts = [
        'kind' => MessageKind::class,
        'customer_id' => 'integer',
        'order_id' => 'integer',
        'product_id' => 'integer',
        'subject_id' => 'integer',
        'facts' => 'array',
        'attempts' => 'integer',
        'not_before' => 'datetime',
        'sent_at' => 'datetime',
        'opened_at' => 'datetime',
    ];

    /** What its reader has to have agreed to first, or null for what they asked for or are owed. The list of the newsletter is asked about the newsletter. */
    public function purpose(): ?string
    {
        return isset($this->facts['subscription']) ? MarketingConsent::PURPOSE_NEWSLETTER : $this->kind->purpose();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
}
