<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which carriers the owner allows for a shop, a market, a warehouse and a destination, and by what they are ranked. */
class OtoChoiceRule extends Model
{
    public const CHEAPEST = 'cheapest';
    public const FASTEST = 'fastest';
    public const OWN_ORDER = 'own_order';
    /** The customer takes one of the allowed at the checkout. Where nobody took one, the cheapest stands first. */
    public const CUSTOMER = 'customer';
    public const RANKS = [self::CHEAPEST, self::FASTEST, self::OWN_ORDER, self::CUSTOMER];

    protected $table = 'oto_choice_rules';

    protected $guarded = ['id'];

    protected $casts = ['carriers' => 'array', 'direct_carriers' => 'array', 'is_used' => 'boolean', 'shop_id' => 'integer'];
}
