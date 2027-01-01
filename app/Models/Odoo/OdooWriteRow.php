<?php

namespace App\Models\Odoo;

use Illuminate\Database\Eloquent\Model;

/** One write to Odoo. The row says `sending` before anything leaves, so that a process that died while it sent is never taken for one that did not. */
class OdooWriteRow extends Model
{
    public const WAITING = 'waiting';

    public const SENDING = 'sending';

    public const DONE = 'done';

    public const FOUND = 'found';

    public const NOT_DONE = 'not_done';

    public const UNKNOWN = 'unknown';

    public const HELD = 'held';

    /** After these it is only looked for, and never sent. */
    public const MAY_BE_THERE = [self::SENDING, self::UNKNOWN];

    /** From these alone a run may take it up and send it. */
    public const NOT_SENT = [self::WAITING, self::NOT_DONE, self::HELD];

    protected $table = 'odoo_writes';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer', 'event_id' => 'integer', 'on_id' => 'integer', 'remote_id' => 'integer', 'attempts' => 'integer',
        'sent_at' => 'datetime', 'answered_at' => 'datetime', 'decided_at' => 'datetime',
    ];
}
