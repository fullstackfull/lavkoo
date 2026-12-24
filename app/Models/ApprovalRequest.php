<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * One approval request against any subject (Phase 3 — spec item 82).
 */
class ApprovalRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'reference', 'workflow', 'subject_type', 'subject_id', 'status',
        'amount', 'currency', 'required_approvals', 'approvals_count',
        'requested_by_type', 'requested_by', 'request_note', 'payload',
        'decided_at', 'decision_note',
        'permission', 'country', 'live_key', 'expires_at', 'used_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'required_approvals' => 'integer',
        'approvals_count' => 'integer',
        'requested_by' => 'integer',
        // Kept as it is written and not as \u escapes, which would take three times the room for Arabic: the text of a page has to fit whole.
        'payload' => 'json:unicode',
        'decided_at' => 'datetime',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function decisions(): HasMany
    {
        return $this->hasMany(ApprovalDecision::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** A request that names no end never lapses, which is every request of a payout. */
    public function hasLapsed(): bool
    {
        return $this->expires_at !== null && !$this->expires_at->isFuture();
    }

    /** The requests somebody may still decide: pending, and not past the moment they stop counting. */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING)
            ->when($this->rowsNameTheirEnd(), static fn (Builder $named): Builder => $named
                ->where(static fn (Builder $open): Builder => $open->whereNull('expires_at')->orWhere('expires_at', '>', now())));
    }

    /** The approvals that still let their change through: given, not used, and not past the moment they stop counting. */
    public function scopeUnspent(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED)->whereNull('used_at')->where('expires_at', '>', now());
    }

    /** The requests nobody decided in time. A table that cannot hold an end holds none of them. */
    public function scopeLapsed(Builder $query): Builder
    {
        return $this->rowsNameTheirEnd()
            ? $query->where('status', self::STATUS_PENDING)->where('expires_at', '<=', now())
            : $query->whereRaw('1 = 0');
    }

    private function rowsNameTheirEnd(): bool
    {
        return Schema::hasColumn($this->getTable(), 'expires_at');
    }
}
