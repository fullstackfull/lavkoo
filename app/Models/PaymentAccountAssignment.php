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
 * @property list<string>|null $order_countries where the goods may go, empty for wherever the contract says
 * @property list<string>|null $products of the provider, empty for all the contract has
 * @property list<int>|null $closed_categories goods the contract does not cover
 * @property string|null $branch_code instead of the one of the account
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
        'order_countries' => 'array',
        'products' => 'array',
        'closed_categories' => 'array',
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
        return in_array($channel->value, $this->channelsOpen(), true);
    }

    /** @return list<string> what it opens and its contract does not close */
    public function channelsOpen(): array
    {
        return self::both(one: $this->channels ?? [], other: $this->account?->contract()->channels ?? []);
    }

    /** @return list<string>|null null where neither it nor its contract names a country */
    public function orderCountriesOpen(): ?array
    {
        $own = $this->order_countries ?: null;
        $ofTheContract = $this->account?->contract()->orderCountries ?: null;

        return $own === null ? $ofTheContract : self::both(one: $own, other: $ofTheContract ?? []);
    }

    /** From when to when a payment may go through it, by its own days and those of the contract. @return array{?DateTimeInterface, ?DateTimeInterface} */
    public function daysOpen(): array
    {
        $starts = array_filter([$this->starts_at, $this->account?->contract_starts_at]);
        $ends = array_filter([$this->ends_at, $this->account?->contract_ends_at]);

        return [$starts === [] ? null : max($starts), $ends === [] ? null : min($ends)];
    }

    public function branch(): ?string
    {
        return $this->branch_code ?? $this->account?->branch_code;
    }

    /** @param list<string> $one @param list<string> $other empty where nothing is said @return list<string> */
    private static function both(array $one, array $other): array
    {
        return $other === [] ? $one : array_values(array_intersect($one, $other));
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
