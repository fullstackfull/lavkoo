<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How much of a payout is for one statement: a payout may be for several, and a statement may be paid by several. */
class ChannelPayoutPart extends Model
{
    protected $table = 'channel_payout_parts';

    protected $fillable = ['payout_id', 'statement_id', 'amount'];

    protected $casts = ['payout_id' => 'integer', 'statement_id' => 'integer', 'amount' => 'decimal:6'];

    public function payout(): BelongsTo
    {
        return $this->belongsTo(ChannelPayout::class, 'payout_id');
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(ChannelStatement::class, 'statement_id');
    }
}
