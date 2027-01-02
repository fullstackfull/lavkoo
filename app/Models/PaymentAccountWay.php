<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One way, programme or plan that an account carries in a shop. An empty programme speaks of the whole way, an empty plan of the whole programme, and an
 * off is an off for everything below it.
 *
 * @property int $account_id
 * @property string $market
 * @property int $company_id
 * @property string $currency
 * @property string $kind
 * @property string $programme
 * @property string $plan
 * @property bool $pays new payments
 * @property bool $shows on the product and in the basket
 * @property bool $refunds
 * @property string|null $min_amount
 * @property string|null $max_amount
 * @property int $priority which account carries it first, the smaller before
 * @property string|null $integration the provider's number of the account for this way
 * @property int|null $hold_hours how long the goods are kept for a code the customer pays later, null for the minutes of the whole shop
 */
class PaymentAccountWay extends Model
{
    protected $table = 'payment_account_ways';

    protected $guarded = ['id'];

    protected $casts = [
        'account_id' => 'integer',
        'company_id' => 'integer',
        'pays' => 'boolean',
        'shows' => 'boolean',
        'refunds' => 'boolean',
        'min_amount' => 'decimal:3',
        'max_amount' => 'decimal:3',
        'priority' => 'integer',
        'hold_hours' => 'integer',
    ];
}
