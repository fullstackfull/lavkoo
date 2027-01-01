<?php

namespace App\Models;

use App\Services\Fulfillment\Providers\Direct\DirectService;
use Illuminate\Database\Eloquent\Model;

/** One account at a company the shop speaks to directly. Its keys are sealed in `credentials` and never leave through an array, a page or a log. */
class DirectAccount extends Model
{
    protected $table = 'direct_accounts';

    protected $fillable = ['provider', 'service', 'environment', 'name', 'enabled', 'country', 'currency', 'contract_number', 'public_key', 'settings', 'checked_at', 'last_error_message'];

    protected $hidden = ['credentials'];

    protected $casts = ['service' => DirectService::class, 'enabled' => 'boolean', 'settings' => 'array', 'checked_at' => 'datetime'];
}
