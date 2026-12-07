<?php

namespace App\Models;

use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OfflinePaymentMethod extends Model
{
    use HasFactory;
    use RecordsEveryChangeAsOneAction;

    protected $guarded = ['id'];

    protected $casts = [
        'method_fields' => 'array',
        'method_informations' => 'array',
    ];

}
