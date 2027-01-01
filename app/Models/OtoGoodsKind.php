<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A category whose goods a carrier may refuse: perfume, liquids, sprays, cosmetics. */
class OtoGoodsKind extends Model
{
    public const KINDS = ['perfume', 'liquid', 'spray', 'cosmetics'];

    protected $table = 'oto_goods_kinds';

    protected $guarded = ['id'];

}
