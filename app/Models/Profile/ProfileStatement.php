<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What one person is to be paid, in one currency, of the entries between two of the ledger. "Paid" says that somebody paid outside the shop and a second person agreed;
 * nothing here moves money.
 *
 * @property int $id
 * @property string $reference
 * @property int $profile_id
 * @property int $legal_entity_id
 * @property string $currency
 * @property int $after_entry_id
 * @property int $until_entry_id
 * @property float $opening
 * @property float $earned
 * @property float $reversed
 * @property float $fees
 * @property float $to_pay
 * @property float $carried
 * @property string $status
 * @property Carbon|null $paid_on
 * @property string|null $paid_note
 * @property int|null $paid_by
 */
class ProfileStatement extends Model
{
    public const DRAFT = 'draft';
    public const APPROVED = 'approved';
    public const PAID = 'paid';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $casts = [
        'profile_id' => 'integer', 'legal_entity_id' => 'integer', 'after_entry_id' => 'integer', 'until_entry_id' => 'integer', 'opening' => 'float', 'earned' => 'float', 'reversed' => 'float',
        'fees' => 'float', 'to_pay' => 'float', 'carried' => 'float', 'paid_on' => 'date', 'approved_at' => 'datetime', 'confirmed_at' => 'datetime',
        'drawn_by' => 'integer', 'approved_by' => 'integer', 'paid_by' => 'integer', 'confirmed_by' => 'integer',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }

    /** @return Builder<ProfileLedgerEntry> what stands on it, without what was paid of the statement before */
    public function entries(): Builder
    {
        return ProfileLedgerEntry::query()->ofTheChain($this->profile_id, $this->legal_entity_id, $this->currency)
            ->where('type', '!=', ProfileLedgerEntry::PAID)->where('id', '>', $this->after_entry_id)->where('id', '<=', $this->until_entry_id)->orderBy('id');
    }

    /** Somebody wrote that it was paid, and nobody else has agreed yet. */
    public function waitsForTheSecondWord(): bool
    {
        return $this->status === self::APPROVED && $this->paid_on !== null;
    }
}
