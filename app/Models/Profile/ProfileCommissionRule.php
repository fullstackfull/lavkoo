<?php

namespace App\Models\Profile;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One version of an agreement about what somebody earns. It is never edited: a change is a new version, so what held on a past day can be read. It counts from the
 * moment a second person approved it, until another version of it is approved.
 *
 * @property int $id
 * @property int $root_id
 * @property int $version
 * @property string $scope
 * @property int $scope_id
 * @property int|null $profile_id
 * @property string $storefront_country
 * @property string $kind
 * @property float $percent
 * @property float $fixed_amount
 * @property string|null $currency
 * @property float $min_amount
 * @property float $max_amount
 * @property string $base
 * @property list<array{from: float, percent: float}>|null $steps
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $refused_at
 */
class ProfileCommissionRule extends Model
{
    /** From the narrowest to the widest, which is the order they win in. */
    public const SCOPES = ['product', 'list', 'brand', 'category', 'profile', 'type', 'shop'];

    public const NONE = 'none';
    public const PERCENT = 'percent';
    public const EACH = 'each';
    public const ORDER = 'order';
    public const MIXED = 'mixed';
    public const STEPS = 'steps';

    public const KINDS = [self::PERCENT, self::EACH, self::ORDER, self::MIXED, self::STEPS, self::NONE];

    public const PAID_GOODS = 'paid_goods';
    public const BEFORE_COUPON = 'before_coupon';
    public const WITH_TAX = 'with_tax';

    public const BASES = [self::PAID_GOODS, self::BEFORE_COUPON, self::WITH_TAX];

    /** What the second person writes on it. The first version also gets its own number as the root. */
    private const WRITTEN_LATER = ['root_id', 'approved_at', 'approved_by', 'refused_at', 'updated_at'];

    protected $fillable = [
        'root_id', 'version', 'scope', 'scope_id', 'profile_id', 'storefront_country', 'kind', 'percent', 'fixed_amount', 'currency', 'min_amount', 'max_amount', 'base', 'steps',
        'starts_at', 'ends_at', 'note', 'created_by', 'approved_by', 'approved_at', 'refused_at',
    ];

    protected $casts = [
        'root_id' => 'integer', 'version' => 'integer', 'scope_id' => 'integer', 'profile_id' => 'integer', 'percent' => 'float', 'fixed_amount' => 'float', 'min_amount' => 'float',
        'max_amount' => 'float', 'steps' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'approved_at' => 'datetime', 'refused_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        self::updating(static function (self $rule): void {
            if (array_diff(array_keys($rule->getDirty()), self::WRITTEN_LATER) !== [] || $rule->getOriginal('approved_at') !== null) {
                throw new LogicException('A rule of commission is never edited. A change is a new version of it.');
            }
        });
        self::deleting(static fn () => throw new LogicException('A rule of commission is never deleted.'));
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }

    /** Whether any figure of it is an amount of money, which holds for its own currency alone. */
    public function namesAnAmount(): bool
    {
        return in_array($this->kind, [self::EACH, self::ORDER, self::MIXED, self::STEPS], true) || $this->min_amount > 0 || $this->max_amount > 0;
    }

    public function isWaiting(): bool
    {
        return $this->approved_at === null && $this->refused_at === null;
    }
}
