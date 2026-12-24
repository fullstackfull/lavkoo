<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryRiderMoneyScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class UserTransaction
 *
 * @property int $id Primary
 * @property int $delivery_man_id
 * @property int $user_id
 * @property string $user_type
 * @property string $transaction_id
 * @property float $debit
 * @property float $credit
 * @property string $transaction_type
 * @property string|null $currency_code
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class DeliveryManTransaction extends Model
{
    use HasFactory;

    protected $casts = [
        'id' => 'integer',
        'delivery_man_id' => 'integer',
        'user_id' => 'integer',
        'debit' => 'float',
        'credit' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $fillable = [
        'delivery_man_id',
        'user_id',
        'user_type',
        'transaction_id',
        'debit',
        'credit',
        'transaction_type',
        'currency_code',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryRiderMoneyScope());
    }

    /** The answer of an app names the currency of a row only while a rider's money is kept apart; before that every row is the platform's own. */
    protected function hiddenWhileMoneyIsOneBalance(): array
    {
        return config('gcc.couriers.cash_is_kept_per_currency') === true ? [] : ['currency_code'];
    }

    public function getHidden(): array
    {
        return [...parent::getHidden(), ...$this->hiddenWhileMoneyIsOneBalance()];
    }

}
