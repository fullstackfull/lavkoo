<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** Something that happened in the shop and is to be told to Odoo. */
class OdooEvent extends Model
{
    public const WAITING = 'waiting';

    public const TOLD = 'told';

    /** A switch, a policy or an approval holds it. It is looked at again by itself and costs no attempt. */
    public const HELD = 'held';

    /** It was not done, for certain, as often as it may be tried. */
    public const FAILED = 'failed';

    /** Nobody but a person can say how it goes on. No worker takes it. */
    public const NEEDS_PERSON = 'needs_person';

    /** A person said that it is not to be told. */
    public const LEFT_OUT = 'left_out';

    protected $table = 'odoo_events';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer', 'legal_entity_id' => 'integer', 'facts' => 'array', 'attempts' => 'integer', 'asked_by' => 'integer',
        'due_at' => 'datetime', 'claimed_at' => 'datetime', 'told_at' => 'datetime',
    ];
}
