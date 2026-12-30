<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Model;

/** One published state of a sheet, as it was. */
class ProfileSettingRevision extends Model
{
    protected $fillable = ['sheet_id', 'revision', 'values', 'changed_by'];

    protected $casts = ['sheet_id' => 'integer', 'revision' => 'integer', 'values' => 'array'];
}
