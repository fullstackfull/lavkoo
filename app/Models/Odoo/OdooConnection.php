<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What is known of one account: which database it leads to, how it does, and why it is held. */
class OdooConnection extends Model
{
    protected $table = 'odoo_connections';

    protected $guarded = [];

    protected $casts = ['database_id' => 'integer', 'failures' => 'integer', 'found' => 'array', 'rests_until' => 'datetime', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime', 'looked_at' => 'datetime'];

    public function database(): BelongsTo
    {
        return $this->belongsTo(OdooDatabase::class, 'database_id');
    }
}
