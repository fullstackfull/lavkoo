<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row of such a file, with what was found about it before anything was done. */
class DirectFileRow extends Model
{
    protected $table = 'direct_file_rows';

    protected $guarded = ['id'];

    protected $casts = ['collected' => 'float', 'fees' => 'float', 'transferred' => 'float', 'expected' => 'float', 'happened_at' => 'datetime', 'transferred_on' => 'date'];
}
