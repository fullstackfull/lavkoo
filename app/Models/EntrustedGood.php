<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which SKU of a company is which product and variant of the shop, on one account. Only a pair a person agreed to is ever sent. */
class EntrustedGood extends Model
{
    public const PROPOSED = 'proposed';
    public const AGREED = 'agreed';
    public const REFUSED = 'refused';

    protected $table = 'entrusted_goods';

    protected $guarded = ['id'];

    protected $casts = ['decided_at' => 'datetime'];
}
