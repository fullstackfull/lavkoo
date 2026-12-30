<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Model;

/** A word of the shop's own for a type of profile (type 0: for all of them), in one place, form and language. */
class ProfileName extends Model
{
    protected $fillable = ['type_id', 'storefront_country', 'place', 'form', 'locale', 'value'];

    protected $casts = ['type_id' => 'integer'];
}
