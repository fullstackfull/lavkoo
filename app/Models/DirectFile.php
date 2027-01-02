<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A file somebody brought from a carrier: looked at first, and taken once. */
class DirectFile extends Model
{
    public const SEEN = 'seen';
    public const TAKEN = 'taken';

    protected $table = 'direct_files';

    protected $guarded = ['id'];

    protected $casts = ['taken_at' => 'datetime'];

    public function rows(): HasMany
    {
        return $this->hasMany(DirectFileRow::class, 'direct_file_id');
    }
}
