<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The logo a provider gives its merchants, for a light and for a dark ground, with where it is from and what it may be used for. */
class PayPlanMark extends Model
{
    protected $fillable = ['gateway', 'light', 'dark', 'source', 'terms', 'admin_id'];

    protected $casts = ['admin_id' => 'integer'];
}
