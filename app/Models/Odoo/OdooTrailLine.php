<?php

namespace App\Models\Odoo;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who changed what of the connection with Odoo, and when. */
class OdooTrailLine extends Model
{
    protected $table = 'odoo_trail';

    protected $guarded = [];

    protected $casts = ['before' => 'array', 'after' => 'array'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}
