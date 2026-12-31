<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One entry of what the shop owes a person: approved, taken back, or paid outside the shop. It stands apart from the ledger of the sellers.
 *
 * @property int $id
 * @property int $profile_id
 * @property int $legal_entity_id
 * @property string $currency
 * @property string $type
 * @property float $debit
 * @property float $credit
 * @property float $balance_after
 * @property string|null $note
 * @property Carbon $created_at
 */
class ProfileLedgerEntry extends Model
{
    use OnlyEverAdded;

    public const UPDATED_AT = null;

    public const COMMISSION = 'commission';
    public const REVERSAL = 'reversal';
    public const CAMPAIGN_FEE = 'campaign_fee';
    public const BONUS = 'bonus';
    public const CORRECTION = 'correction';
    public const PAID = 'paid';

    /** What a person enters by hand, and a second one approves. */
    public const BY_HAND = [self::CAMPAIGN_FEE, self::BONUS, self::CORRECTION];

    protected $guarded = ['id'];

    protected $casts = ['profile_id' => 'integer', 'legal_entity_id' => 'integer', 'debit' => 'float', 'credit' => 'float', 'balance_after' => 'float', 'reference_id' => 'integer', 'made_by' => 'integer'];

    public function scopeOfTheChain(Builder $entries, int $profileId, int $companyId, string $currency): Builder
    {
        return $entries->where(['profile_id' => $profileId, 'legal_entity_id' => $companyId, 'currency' => $currency]);
    }

    public function change(): float
    {
        return round($this->credit - $this->debit, 4);
    }
}
