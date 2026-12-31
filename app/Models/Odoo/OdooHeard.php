<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** The last that was heard of one record of Odoo, and what became of it here. It keeps no content of the record. */
class OdooHeard extends Model
{
    public const WAITING = 'waiting';

    public const TAKEN = 'taken';

    public const FAILED = 'failed';

    public const NEEDS_PERSON = 'needs_person';

    protected $table = 'odoo_heard';

    protected $guarded = [];

    protected $casts = ['scope_id' => 'integer', 'remote_id' => 'integer', 'attempts' => 'integer', 'due_at' => 'datetime', 'taken_at' => 'datetime'];
}
