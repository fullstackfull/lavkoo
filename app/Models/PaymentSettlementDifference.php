<?php

namespace App\Models;

use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\DifferenceReason;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What was expected beside what is there, for one payment, one transfer, one statement or one line of it. Two that would cancel each other out are two rows.
 *
 * @property DifferenceKind $kind
 * @property DifferenceState $state
 * @property DifferenceReason|null $reason
 * @property string|null $expected
 * @property string|null $real
 * @property string $difference what is there less what was expected
 * @property CarbonImmutable $since
 */
class PaymentSettlementDifference extends Model
{
    public const ABOUT_PAYMENT = 'payment';
    public const ABOUT_TRANSFER = 'transfer';
    public const ABOUT_LINE = 'line';
    public const ABOUT_STATEMENT = 'statement';
    public const ABOUT_ATTEMPT = 'attempt';

    protected $table = 'payment_settlement_differences';

    protected $guarded = ['id'];

    protected $casts = [
        'item_id' => 'integer',
        'merchant_account_id' => 'integer',
        'profile_id' => 'integer',
        'company_id' => 'integer',
        'kind' => DifferenceKind::class,
        'state' => DifferenceState::class,
        'reason' => DifferenceReason::class,
        'expected' => 'string',
        'real' => 'string',
        'difference' => 'string',
        'since' => 'immutable_date',
        'responsible_id' => 'integer',
        'proposed_by' => 'integer',
        'approved_by' => 'integer',
        'proposed_at' => 'datetime',
        'approved_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PaymentSettlementItem::class, 'item_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewayAccount::class, 'merchant_account_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'proposed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'responsible_id');
    }
}
