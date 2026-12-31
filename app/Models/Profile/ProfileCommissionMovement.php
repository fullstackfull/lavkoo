<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Model;

/** One thing that happened to a line of commission. What it says of the money adds up to what is left of the line. */
class ProfileCommissionMovement extends Model
{
    use OnlyEverAdded;

    public const UPDATED_AT = null;

    public const WRITTEN = 'written';
    public const REFUND = 'refund';
    public const EDIT = 'edit';
    public const CANCEL = 'cancel';
    public const REOPEN = 'reopen';
    public const APPROVE = 'approve';
    public const REFUSE = 'refuse';
    public const HOLD = 'hold';
    public const RELEASE = 'release';

    protected $guarded = ['id'];

    protected $casts = ['line_id' => 'integer', 'base_change' => 'float', 'amount_change' => 'float', 'made_by' => 'integer'];
}
