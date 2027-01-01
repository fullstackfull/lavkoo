<?php

namespace App\Services\Payments\Settlements;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementProfile;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Settlements\Data\Charge;
use App\Services\Payments\Settlements\Data\MoneyTaken;
use App\Services\Payments\Settlements\Data\MoneyTakenAway;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ItemKind;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Writes down what each payment, refund and dispute of a gateway is expected to bring, once, by the rules that were in force when it was started.
 *
 * It is told after the engine has its proof and answers nothing the engine waits for. Where no profile was set, the money is written down all the same and
 * its expectation stays empty until somebody approves one that was in force that day.
 */
final class MoneyOfPayments
{
    /** Where a rate came from. */
    public const SAME_CURRENCY = 'same_currency';
    public const OF_THE_PROVIDER = 'rate_of_the_provider';
    public const OF_THE_SHOP = 'rate_of_the_shop';

    public function __construct(
        private readonly SettlementSwitches $switches,
        private readonly ProfilesInForce $profiles,
        private readonly TariffOfAProfile $tariffs,
        private readonly DaysOfAProfile $days,
        private readonly FxConverter $fx,
        private readonly Rounded $rounded,
    ) {
    }

    public function taken(MoneyTaken $money): ?PaymentSettlementItem
    {
        if (!$this->switches->areKept()) {
            return null;
        }
        $route = $money->attempt->route;

        return $this->writeOnce(key: ItemKind::Collected->value . ':' . $money->attempt->id, row: fn (): array => $this->ofTheRoute($money->attempt) + [
            'kind' => ItemKind::Collected,
            'way' => $money->way?->value ?? $route->way?->kind->value,
            'programme' => $money->programme ?? $route->way?->programme,
            'origin' => $money->origin?->value,
            'order_id' => $money->orderId,
            'provider_reference' => $money->attempt->providerReference,
            'order_currency' => $money->orderCurrency ?? $route->currency,
            'order_amount' => $money->orderAmount ?? $route->amount,
            'paid_amount' => Money::of($route->amount)->toStorage(),
            'settled_currency' => $money->settledAmount === null ? null : $money->settledCurrency,
            'settled_amount' => $money->settledAmount,
            'happened_on' => $money->at,
        ]);
    }

    public function takenAway(MoneyTakenAway $money): ?PaymentSettlementItem
    {
        if (!$this->switches->areKept()) {
            return null;
        }
        $parent = PaymentSettlementItem::query()->where('event_key', ItemKind::Collected->value . ':' . $money->attempt->id)->first();

        return $this->writeOnce(key: $money->kind->value . ':' . $money->key, row: fn (): array => $this->ofTheRoute($money->attempt) + [
            'kind' => $money->kind,
            'parent_id' => $parent?->id,
            'way' => $parent?->way ?? $money->attempt->route->way?->kind->value,
            'programme' => $parent?->programme ?? $money->attempt->route->way?->programme,
            'origin' => $parent?->origin,
            'order_id' => $parent?->order_id,
            'provider_reference' => $money->reference,
            'order_currency' => $parent?->order_currency ?? $money->attempt->route->currency,
            'paid_amount' => Money::of($money->amount)->abs()->negated()->toStorage(),
            'settled_currency' => $money->settledAmount === null ? null : $parent?->settled_currency,
            'settled_amount' => $money->settledAmount === null ? null : Money::of($money->settledAmount)->abs()->negated()->toStorage(),
            'happened_on' => $money->at,
        ]);
    }

    /** Fills in what a payment waited for, by the profile that was in force on its own day. A figure that is there is not touched. */
    public function complete(PaymentSettlementItem $item): bool
    {
        if ($item->profile_id !== null || $item->merchant_account_id === null) {
            return false;
        }
        $at = CarbonImmutable::parse($item->happened_on->toDateString());
        $profile = $this->profiles->forAccount(account: $item->merchant_account_id, market: $item->market, currency: $item->paid_currency, company: $item->company_id, channel: $item->channel, at: $at);
        if ($profile === null || $this->isClosed(profile: $profile, day: $at->toDateString())) {
            return false;
        }
        $expected = $this->expected(profile: $profile, row: $item->getAttributes(), kind: $item->kind, at: $at);
        // The day is written already, by the calendar of the shop: which day the provider counted it to is not worked out from a date without an hour.
        unset($expected['happened_on']);

        return $item->fill(array_filter($expected, static fn (mixed $value, string $name): bool => $item->getRawOriginal($name) === null, ARRAY_FILTER_USE_BOTH))->save();
    }

    public function isClosed(?PaymentSettlementProfile $profile, string $day): bool
    {
        return $profile?->closed_until !== null && $day <= $profile->closed_until->toDateString();
    }

    /** @param callable(): array<string, mixed> $row */
    private function writeOnce(string $key, callable $row): PaymentSettlementItem
    {
        $before = PaymentSettlementItem::query()->where('event_key', $key)->first();
        if ($before !== null) {
            return $before;
        }
        $written = $row();
        $profile = $written['profile_id'] === null ? null : PaymentSettlementProfile::query()->with('tariffs')->find($written['profile_id']);
        $at = $written['happened_on'];
        $written['happened_on'] = CarbonImmutable::instance($at)->toDateString();
        $row = ($profile === null ? [] : $this->expected(profile: $profile, row: $written, kind: $written['kind'], at: $at)) + $written;

        try {
            // A point of its own to go back to: whoever tells it may be inside a transaction that has to live on when two tell it at once.
            return DB::transaction(static fn (): PaymentSettlementItem => PaymentSettlementItem::create(['event_key' => $key] + $row));
        } catch (UniqueConstraintViolationException) {
            return PaymentSettlementItem::query()->where('event_key', $key)->firstOrFail();
        }
    }

    /** @return array<string, mixed> */
    private function ofTheRoute(Attempt $attempt): array
    {
        $route = $attempt->route;

        return [
            'attempt_key' => $attempt->id,
            'payment_key' => $attempt->paymentRequestId,
            'order_group_id' => $attempt->orderGroupId === null ? null : (string) $attempt->orderGroupId,
            'merchant_account_id' => $route->accountId,
            'profile_id' => $route->settlementProfileId,
            'gateway' => $route->gateway,
            'environment' => $route->environment,
            'market' => $route->market,
            'company_id' => $route->company,
            'channel' => $route->channel,
            'paid_currency' => $route->currency,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function expected(PaymentSettlementProfile $profile, array $row, ItemKind $kind, CarbonInterface $at): array
    {
        $settled = $this->settled(profile: $profile, row: $row, day: CarbonImmutable::instance($at)->toDateString());
        $charge = $settled['settled_amount'] === null || $settled['settled_currency'] !== $profile->settled_currency
            ? new Charge(fee: null, tax: null)
            : $this->chargeOf(profile: $profile, row: $row, kind: $kind, on: Money::of($settled['settled_amount']), at: $at);
        $whole = $charge->whole();

        return $settled + $this->inTheBooks(profile: $profile, settled: $settled, day: CarbonImmutable::instance($at)->toDateString()) + [
            'profile_id' => $profile->id,
            'expected_fee' => $charge->fee?->toStorage(),
            'expected_share' => $charge->share?->toStorage(),
            'expected_fee_tax' => $charge->tax?->toStorage(),
            'expected_net' => $whole === null ? null : Money::of($settled['settled_amount'])->minus($whole)->toStorage(),
            'worked_out_by' => $charge->workedOutBy,
            'happened_on' => $this->days->dayOf(profile: $profile, at: $at)->toDateString(),
            'expected_on' => $this->days->dueOn(profile: $profile, at: $at)?->toDateString(),
        ];
    }

    /** What the payment comes to in the currency the provider pays in, before any charge, and by whose rate. @return array<string, string|null> */
    private function settled(PaymentSettlementProfile $profile, array $row, string $day): array
    {
        $paid = Money::of($row['paid_amount']);
        if (($row['settled_amount'] ?? null) !== null) {
            $settled = Money::of($row['settled_amount']);

            return [
                'settled_currency' => $row['settled_currency'] ?? $profile->settled_currency, 'settled_amount' => $settled->toStorage(),
                'rate' => $settled->dividedBy($paid, 10)->toScale(10), 'rate_from' => self::OF_THE_PROVIDER, 'rate_day' => $day,
            ];
        }
        if ($row['paid_currency'] === $profile->settled_currency) {
            return ['settled_currency' => $row['paid_currency'], 'settled_amount' => $paid->toStorage(), 'rate' => '1', 'rate_from' => self::SAME_CURRENCY, 'rate_day' => $day];
        }
        $converted = $this->byTheRateOfTheShop(amount: $paid, from: $row['paid_currency'], to: $profile->settled_currency, day: $day);

        return [
            'settled_currency' => $profile->settled_currency,
            'settled_amount' => $converted === null ? null : $this->rounded->in($converted['amount'], $profile->settled_currency)->toStorage(),
            'rate' => $converted === null ? null : $converted['rate']->toScale(10),
            'rate_from' => $converted === null ? null : self::OF_THE_SHOP,
            'rate_day' => $converted === null ? null : CarbonImmutable::now()->toDateString(),
        ];
    }

    /**
     * The shop knows the rate of now and keeps none of the past. It answers for a payment of today or of the night before, and for an older one nothing:
     * the amount then waits for the provider to say it, and is not worked out at the rate of another day.
     *
     * @return array{rate: Money, amount: Money}|null
     */
    private function byTheRateOfTheShop(Money $amount, string $from, string $to, string $day): ?array
    {
        return $from !== $to && $day < CarbonImmutable::yesterday()->toDateString() ? null : $this->fx->convert(amount: $amount, from: $from, to: $to);
    }

    /** @param array<string, string|null> $settled @return array<string, string|null> */
    private function inTheBooks(PaymentSettlementProfile $profile, array $settled, string $day): array
    {
        $books = $profile->books_currency;
        if ($books === null || $settled['settled_amount'] === null) {
            return ['books_currency' => $books, 'books_amount' => null, 'books_rate' => null];
        }
        $converted = $this->byTheRateOfTheShop(amount: Money::of($settled['settled_amount']), from: $settled['settled_currency'], to: $books, day: $day);

        return [
            'books_currency' => $books,
            'books_amount' => $converted === null ? null : $this->rounded->in($converted['amount'], $books)->toStorage(),
            'books_rate' => $converted === null ? null : $converted['rate']->toScale(10),
        ];
    }

    /** @param array<string, mixed> $row */
    private function chargeOf(PaymentSettlementProfile $profile, array $row, ItemKind $kind, Money $on, CarbonInterface $at): Charge
    {
        $charge = fn (ChargedFor $for, Money $on): Charge => $this->tariffs->charge(
            profile: $profile, for: $for, on: $on, at: $at, way: $row['way'] ?? null, origin: $row['origin'] ?? null, programme: $row['programme'] ?? null,
        );

        return match ($kind) {
            ItemKind::Collected => $this->withTheInstalments(fee: $charge(ChargedFor::Collection, $on), share: $charge(ChargedFor::Instalments, $on), way: $row['way'] ?? null),
            ItemKind::GivenBack => $this->withWhatComesBack(fee: $charge(ChargedFor::Refund, $on), row: $row, on: $on, charge: $charge, currency: $profile->settled_currency),
            ItemKind::Disputed => $charge(ChargedFor::Dispute, $on),
        };
    }

    /**
     * A share of the shop in the instalments is added where the rules name one. Where they name none, a fee written for this way or lender is the whole price;
     * the general fee alone is not taken for it, because what the instalments cost is then not known.
     */
    private function withTheInstalments(Charge $fee, Charge $share, ?string $way): Charge
    {
        $isByInstalments = in_array($way, [PaymentMethodKind::BANK_INSTALMENTS->value, PaymentMethodKind::PAY_LATER->value], true);

        return match (true) {
            !$isByInstalments => $fee,
            isset($share->workedOutBy['tariff']) => $fee->plus($share),
            $fee->workedOutBy['names_the_way'] ?? false => $fee,
            default => new Charge(fee: null, tax: null, workedOutBy: ['general_fee' => $fee->workedOutBy] + $share->workedOutBy),
        };
    }

    /**
     * Whether the first fee, or the share in the instalments, comes back is said by the tariff or not known. It is never taken for granted, and an unknown is
     * written beside the figure.
     *
     * @param array<string, mixed> $row
     * @param callable(ChargedFor, Money): Charge $charge
     */
    private function withWhatComesBack(Charge $fee, array $row, Money $on, callable $charge, string $currency): Charge
    {
        $parent = ($row['parent_id'] ?? null) === null ? null : PaymentSettlementItem::query()->find($row['parent_id']);
        $first = Money::of($parent?->settled_amount ?? '0');
        $before = ['fee' => $charge(ChargedFor::Collection, $first)] + ($parent?->expected_share === null ? [] : ['share' => $charge(ChargedFor::Instalments, $first)]);
        $isBack = array_map(static fn (Charge $one): ?bool => $one->workedOutBy['is_given_back'] ?? null, $before);
        $said = ['first_fee_comes_back' => $isBack['fee']] + (array_key_exists('share', $isBack) ? ['share_comes_back' => $isBack['share']] : []);
        $comes = array_filter($before, static fn (Charge $one, string $name): bool => $isBack[$name] === true && $one->whole() !== null, ARRAY_FILTER_USE_BOTH);
        if ($fee->whole() === null || $comes === [] || $parent?->expected_fee === null || $parent->expected_fee_tax === null) {
            return new Charge(fee: $fee->fee, tax: $fee->tax, workedOutBy: $fee->workedOutBy + $said);
        }
        $part = fn (Money $whole): Money => $this->rounded->in($whole->times($on->abs())->dividedBy($first), $currency);
        $back = Money::sum(array_map(static fn (Charge $one): string => $part($one->fee)->toStorage(), $comes));

        return new Charge(
            fee: $fee->fee->minus($back),
            tax: $fee->tax->minus(Money::sum(array_map(static fn (Charge $one): string => $part($one->tax)->toStorage(), $comes))),
            workedOutBy: $fee->workedOutBy + $said + ['given_back' => $back->toStorage()],
            share: isset($comes['share']) ? $part($comes['share']->fee)->negated() : null,
        );
    }
}
