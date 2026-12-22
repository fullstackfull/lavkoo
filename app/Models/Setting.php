<?php

namespace App\Models;

use App\Casts\CredentialSet;
use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;
    use HasUuid;
    use RecordsEveryChangeAsOneAction;

    protected $table = 'addon_settings';

    protected $casts = [
        'live_values' => CredentialSet::class,
        'test_values' => CredentialSet::class,
        'is_active' => 'integer',
    ];

    protected $fillable = ['id', 'key_name', 'live_values', 'test_values', 'settings_type', 'mode', 'is_active', 'additional_data', 'created_at', 'updated_at'];

}
