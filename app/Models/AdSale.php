<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A sale of the website that the server tells to the houses the shop advertises with.
 *
 * @property int $id
 * @property int $order_id
 * @property string|null $market
 * @property array<string, string|null>|null $marks
 * @property string $status
 * @property int $tried
 * @property array<string, string>|null $answers house => "told", or what it answered instead
 * @property Carbon $created_at
 */
class AdSale extends Model
{
    public const WAITING = 'waiting';
    public const TOLD = 'told';
    public const REFUSED = 'refused';
    public const LEFT_OUT = 'left_out';

    protected $fillable = ['order_id', 'market', 'marks', 'status', 'tried', 'answers'];

    protected $attributes = ['status' => self::WAITING, 'tried' => 0];

    protected $hidden = ['marks'];

    protected $casts = [
        'marks' => 'encrypted:array',
        'answers' => 'array',
        'tried' => 'integer',
    ];
}
