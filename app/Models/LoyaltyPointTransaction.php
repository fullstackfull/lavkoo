<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryLedgerScope;
use App\Services\Staff\StaffCountryScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class LoyaltyPointTransaction
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $transaction_id
 * @property float $credit
 * @property float $debit
 * @property float $balance
 * @property string|null $reference
 * @property string|null $transaction_type
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property string|null $storefront_country
 * @property string|null $currency_code
 * @property int|null $legal_entity_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @package App\Models
 */

class LoyaltyPointTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'transaction_id',
        'credit',
        'debit',
        'balance',
        'reference',
        'transaction_type',
        'source_type',
        'source_id',
        'actor_type',
        'actor_id',
        'storefront_country',
        'currency_code',
        'legal_entity_id',
    ];

    /**
     * A customer's statement keeps exactly the keys it had. RestAPI/v1/UserLoyaltyController::list() returns these models as they are, so a
     * column added to the ledger would otherwise appear in the customer app's answer the moment a migration ran, switch or no switch. The
     * list is the one gcc/p1-wallet-ledger-attribution (E-05) hides, so the two streams never fight over the shape.
     */
    protected $hidden = [
        'source_type',
        'source_id',
        'actor_type',
        'actor_id',
        'storefront_country',
        'currency_code',
        'legal_entity_id',
    ];


    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'credit' => 'float',
        'debit' => 'float',
        'balance'=>'float',
        'reference'=>'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        // A restricted employee reads this ledger narrowed to their own markets, on the screens that asked to be narrowed (A2-V1). It does
        // nothing anywhere else, a customer's own statement included.
        static::addGlobalScope(new StaffCountryLedgerScope(StaffCountryScope::SUBJECT_LOYALTY_TRANSACTIONS));
    }
}
