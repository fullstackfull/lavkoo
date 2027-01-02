<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What was not taken or not told, and waits for a person with its reason. */
class OdooSetAside extends Model
{
    public const OPEN = 'open';

    public const TAKEN = 'taken';

    public const LEFT = 'left';

    protected $table = 'odoo_set_aside';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'facts' => 'array',
        'decided_by' => 'integer',
        'decided_at' => 'datetime',
    ];
}
