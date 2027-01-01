<?php

namespace App\Models;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\OperationMode;
use Illuminate\Database\Eloquent\Model;

/** How far one operation of one account may go. An operation without a row is closed. */
class CarrierAccountOperation extends Model
{
    protected $table = 'carrier_account_operations';

    protected $guarded = ['id'];

    protected $casts = [
        'account_id' => 'integer',
        'operation' => CarrierOperation::class,
        'mode' => OperationMode::class,
    ];
}
