<?php

namespace App\Models;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use Brick\Math\BigDecimal;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One account takes the money of one market, company and currency. An empty list of channels or ways opens nothing.
 *
 * @property int $id
 * @property int $account_id
 * @property string $gateway
 * @property string $market
 * @property int $company_id 0 for a shop that registers no companies
 * @property string $currency
 * @property list<string>|null $channels
 * @property list<string>|null $methods
 * @property string|null $min_amount
 * @property string|null $max_amount
 * @property int $priority the smaller first
 * @property bool $is_on
 */
class PaymentAccountAssignment extends Model
{
    protected $table = 'payment_account_assignments';

    protected $guarded = ['id'];

    protected $casts = [
        'account_id' => 'integer',
        'company_id' => 'integer',
        'channels' => 'array',
        'methods' => 'array',
        'min_amount' => 'decimal:3',
        'max_amount' => 'decimal:3',
        'priority' => 'integer',
        'is_on' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewayAccount::class, 'account_id');
    }

    public function isInForceAt(DateTimeInterface $moment): bool
    {
        return $this->is_on && ($this->starts_at === null || $this->starts_at <= $moment) && ($this->ends_at === null || $this->ends_at > $moment);
    }

    public function serves(PaymentChannel $channel): bool
    {
        return in_array($channel->value, $this->channels ?? [], true);
    }

    public function isBelowItsLimit(string $amount): bool
    {
        return $this->min_amount !== null && BigDecimal::of($amount)->isLessThan($this->min_amount);
    }

    public function isAboveItsLimit(string $amount): bool
    {
        return $this->max_amount !== null && BigDecimal::of($amount)->isGreaterThan($this->max_amount);
    }

    /** @return list<PaymentMethodKind> */
    public function ways(): array
    {
        return array_values(array_filter(array_map(PaymentMethodKind::tryFrom(...), $this->methods ?? [])));
    }
}
