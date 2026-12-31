<?php

namespace App\Models\Profile;

use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one line of an order came to for one person, with the rule as it was when the order was made. What was taken back stands beside it and every change is a
 * movement. A line that was figured on trial stays a trial.
 *
 * @property int $id
 * @property int $order_id
 * @property int $order_details_id
 * @property int $profile_id
 * @property int|null $product_id
 * @property int $rule_id
 * @property array<string, mixed> $terms
 * @property float $share_percent
 * @property float $base_amount
 * @property float $amount
 * @property float $base_reversed
 * @property float $amount_reversed
 * @property float $amount_posted
 * @property string $currency
 * @property int $legal_entity_id
 * @property bool $is_trial
 * @property string $status
 * @property string|null $held_for
 * @property string|null $notice
 * @property Carbon $judged_at
 * @property Carbon|null $available_at
 * @property Carbon|null $approved_at
 */
class ProfileCommissionLine extends Model
{
    public const WAITING = 'waiting';
    public const HELD = 'held';
    public const READY = 'ready';
    public const APPROVED = 'approved';
    public const ON_A_STATEMENT = 'statement';
    public const PAID = 'paid';
    public const REVERSED = 'reversed';
    public const REFUSED = 'refused';
    public const NOTHING = 'nothing';

    public const STATES = [self::WAITING, self::HELD, self::READY, self::APPROVED, self::ON_A_STATEMENT, self::PAID, self::REVERSED, self::REFUSED, self::NOTHING];

    /** What may still come, and is owed to nobody yet. */
    public const EXPECTED = [self::WAITING, self::HELD, self::READY];

    /** What a person held, until a person lets it go. */
    public const BY_HAND = 'by_hand';
    public const PERSON_STOPPED = 'person_stopped';
    public const REFUND_OPEN = 'refund_open';

    /** The rule names an amount in another currency than the order. */
    public const OTHER_CURRENCY = 'other_currency';

    protected $guarded = ['id'];

    protected $casts = [
        'order_id' => 'integer', 'order_details_id' => 'integer', 'profile_id' => 'integer', 'product_id' => 'integer', 'rule_id' => 'integer', 'qty' => 'float', 'parts' => 'array', 'terms' => 'array',
        'share_percent' => 'float', 'base_amount' => 'float', 'amount' => 'float', 'base_reversed' => 'float', 'amount_reversed' => 'float', 'amount_posted' => 'float',
        'legal_entity_id' => 'integer', 'is_trial' => 'boolean', 'judged_at' => 'datetime', 'available_at' => 'datetime', 'approved_at' => 'datetime', 'statement_id' => 'integer',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withoutGlobalScopes();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ProfileCommissionMovement::class, 'line_id')->orderBy('id');
    }

    /** What is left of it after everything that was taken back. */
    public function left(): float
    {
        return round($this->amount - $this->amount_reversed, 4);
    }

    public function baseLeft(): float
    {
        return round($this->base_amount - $this->base_reversed, 4);
    }

    public function scopeReal(Builder $lines): Builder
    {
        return $lines->where('is_trial', false);
    }
}
