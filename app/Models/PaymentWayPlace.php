<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Where a customer finds a way or a programme among the others, whichever account carries it. A row of the market speaks before the one for every market.
 *
 * @property string $market
 * @property string $kind
 * @property string $programme
 * @property int $position the smaller first
 */
class PaymentWayPlace extends Model
{
    protected $table = 'payment_way_places';

    protected $guarded = ['id'];

    protected $casts = ['position' => 'integer'];
}
