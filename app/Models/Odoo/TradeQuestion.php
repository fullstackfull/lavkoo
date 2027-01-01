<?php

namespace App\Models\Odoo;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;
use Illuminate\Database\Eloquent\Model;

/** Something the trade with Odoo cannot decide by itself: which article it is, which of two values stands, or why it was left. */
class TradeQuestion extends Model
{
    public const KIND_TIE = 'tie';

    public const KIND_CONFLICT = 'conflict';

    public const KIND_REFUSED = 'refused';

    public const OPEN = 'open';

    public const DECIDED = 'decided';

    public const CLOSED = 'closed';

    protected $table = 'odoo_trade_questions';

    protected $fillable = [
        'scope_id', 'domain', 'kind', 'model', 'remote_id', 'local_type', 'local_id', 'local_line', 'label', 'reason', 'details', 'fingerprint', 'state', 'decision', 'decided_by', 'decided_at',
    ];

    protected $casts = [
        'scope_id' => 'integer',
        'remote_id' => 'integer',
        'details' => 'array',
        'decision' => 'array',
        'decided_by' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function remote(): ?RemoteRef
    {
        return $this->remote_id > 0 ? new RemoteRef(model: $this->model, id: $this->remote_id) : null;
    }

    public function local(): ?LocalRef
    {
        return $this->local_type === '' ? null : new LocalRef(type: $this->local_type, id: $this->local_id, line: $this->local_line);
    }
}
