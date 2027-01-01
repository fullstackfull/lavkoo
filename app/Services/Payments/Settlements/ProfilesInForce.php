<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementProfile;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Engine\Contracts\SettlementProfiles;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ProfileState;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Which approved profile answers for an account on a day.
 *
 * A profile made for a market goes before one made for a currency, that before one for a company, that before one for a channel, and all of them before the
 * general one. Of two for the same thing the one that started later answers. Nothing here stops, delays or reprices a payment.
 */
final class ProfilesInForce implements SettlementProfiles
{
    /** What a profile may be narrowed to, the weightiest first. */
    private const NARROWED_BY = ['market' => 8, 'currency' => 4, 'company_id' => 2, 'channel' => 1];

    public function __construct(
        private readonly SettlementSwitches $switches,
        private readonly AccountOfAnAssignment $accounts,
        private readonly TariffOfAProfile $tariffs,
    ) {
    }

    public function inForce(int $assignmentId, PaymentContext $context): ?int
    {
        return $this->forContext(assignmentId: $assignmentId, context: $context)?->id;
    }

    public function estimate(int $assignmentId, PaymentContext $context): array
    {
        $profile = $this->forContext(assignmentId: $assignmentId, context: $context);
        if ($profile === null || $context->amount === null || $context->currency !== $profile->settled_currency) {
            return ['fee' => null, 'net' => null, 'currency' => null];
        }
        $gross = Money::of($context->amount);
        $whole = $this->tariffs->charge(profile: $profile, for: ChargedFor::Collection, on: $gross, at: CarbonImmutable::now())->whole();

        return ['fee' => $whole?->toStorage(), 'net' => $whole === null ? null : $gross->minus($whole)->toStorage(), 'currency' => $profile->settled_currency];
    }

    public function forAccount(int $account, string $market, string $currency, ?int $company, ?string $channel, CarbonInterface $at): ?PaymentSettlementProfile
    {
        $facts = ['market' => $market, 'currency' => $currency, 'company_id' => $company, 'channel' => $channel];

        return PaymentSettlementProfile::query()->with('tariffs')->where('merchant_account_id', $account)->where('state', ProfileState::Approved->value)->get()
            ->filter(static function (PaymentSettlementProfile $profile) use ($facts, $at): bool {
                $day = CarbonImmutable::instance($at)->setTimezone($profile->time_zone)->toDateString();

                return $profile->starts_on->toDateString() <= $day && ($profile->ends_on === null || $profile->ends_on->toDateString() >= $day)
                    && collect($facts)->every(static fn (mixed $fact, string $name): bool => $profile->{$name} === null || $profile->{$name} === $fact);
            })
            ->sortByDesc(static fn (PaymentSettlementProfile $profile): array => [self::weightOf($profile), $profile->starts_on->toDateString(), $profile->id])
            ->first();
    }

    private static function weightOf(PaymentSettlementProfile $profile): int
    {
        return array_sum(array_filter(self::NARROWED_BY, static fn (string $name): bool => $profile->{$name} !== null, ARRAY_FILTER_USE_KEY));
    }

    private function forContext(int $assignmentId, PaymentContext $context): ?PaymentSettlementProfile
    {
        $account = $this->switches->areKept() ? $this->accounts->of($assignmentId) : null;

        return $account === null ? null : $this->forAccount(
            account: $account, market: $context->market, currency: $context->currency, company: $context->company, channel: $context->channel->value, at: CarbonImmutable::now(),
        );
    }
}
