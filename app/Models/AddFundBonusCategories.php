<?php

namespace App\Models;

use App\Models\Scopes\OneMarketsSettingsRowScope;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketRows;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Bonus
 *
 * @property int $id Primary
 * @property string $title
 * @property string $description
 * @property string $bonus_type
 * @property float $bonus_amount
 * @property float $min_add_money_amount
 * @property float $max_bonus_amount
 * @property Carbon $start_date_time
 * @property Carbon $end_date_time
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class AddFundBonusCategories extends Model
{
    use HasFactory;

    /**
     * What the cap on a percentage bonus may be set to: money an operator types, so a number, and never below zero.
     *
     * Two admin screens write it, both through `App\Http\Requests\Admin\BonusSetupRequest`, and that rule set asked only
     * `required_if:bonus_type,percentage` -- while the two sibling figures beside it, `bonus_amount` and `min_add_money_amount`, each ask
     * `required|numeric|min:.01`. The cap was the one of the three nobody checked, and it is the one that can turn a credit into a debit:
     * {@see \App\Utils\Helpers::add_fund_to_wallet_bonus()} works out `(amount * bonus_amount) / 100` and then, finding it greater than
     * the cap, replaces it WITH the cap, so a cap below zero IS the bonus. `WalletPosting::movementOf()` hands that to the `add_fund`
     * posting and `CustomerWalletWriter` moves the balance by `bonus + credit - debit`: a customer who pays 100 under a cap of -20 is
     * credited 80. A word was worse still -- `currencyConverter(float|null $amount = 0, ...)` is typed, so both screens answered a 500.
     *
     * `min:0` and not the siblings' `min:.01`, deliberately: the edit form renders this field whatever the bonus type and prints
     * `usdToDefaultCurrency(...) ?? 0`, so editing a FIXED bonus posts a cap of 0, and `min:.01` would refuse every such edit. A
     * percentage band capped at nothing is useless rather than dangerous, and switching a band off is what `is_active` is for.
     *
     * `nullable` is part of the rule and not a loosening of it: for a bonus type that needs no cap the form posts an empty field, which
     * `ConvertEmptyStringsToNull` makes null, and without `nullable` the figure rules would refuse that null. Whether the field has to BE
     * there is a different question and is still answered where it was asked, by `required_if`.
     */
    public const BONUS_CAP_RULES = ['nullable', 'numeric', 'min:0'];

    protected $guarded = ['id'];

    /** Which market a row is of decides who reads it; it is no part of what an app or a page is answered. */
    protected $hidden = ['storefront_country'];

    protected $casts = [
        'id' => 'integer',
        'title' => 'string',
        'description' => 'string',
        'bonus_type' => 'string',
        'bonus_amount' => 'float',
        'min_add_money_amount' => 'float',
        'max_bonus_amount' => 'float',
        'start_date_time' => 'datetime',
        'end_date_time' => 'datetime',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $fillable = [
        'title',
        'description',
        'bonus_type',
        'bonus_amount',
        'min_add_money_amount',
        'max_bonus_amount',
        'start_date_time',
        'end_date_time',
        'is_active',
        'storefront_country',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new OneMarketsSettingsRowScope(ofACountry: true));
    }

    /**
     * The bonuses there are to give in the storefront whose money is in force: its own, and the ones that name no market in the default storefront alone. The
     * amounts of a bonus are in its market's money, so one market's is never another's: five riyals would become five dinars. A top-up a gateway confirms
     * belongs to no storefront request, which is why the market is asked of the money and not left to the scope above.
     *
     * Before bonuses can name a market they are all in the platform's money, and a storefront that sells in money of its own gives none.
     */
    public function scopeInTheMoneyInForce(Builder $query): Builder
    {
        $rows = app(StorefrontMarketRows::class);
        $money = app(StorefrontCurrency::class);

        return $rows->applies($this->getTable())
            ? $rows->narrow($query, $this->getTable(), $money->countryInForce() ?? $rows->defaultCountry())
            : $query->when($money->currencyCodeInForce() !== null, static fn (Builder $query): Builder => $query->whereRaw('1 = 0'));
    }

    /** Those of today, by the day of the market whose money is in force. */
    public function scopeOfToday(Builder $query): Builder
    {
        $today = DayOfTheMarket::todayIn(app(StorefrontCurrency::class)->countryInForce());

        return $query->whereDate('start_date_time', '<=', $today)->whereDate('end_date_time', '>=', $today);
    }

    public function scopeActive($query)
    {
        return $query->where(['is_active' => 1]);
    }
}
