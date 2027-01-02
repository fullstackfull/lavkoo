<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementProfile;
use App\Models\PaymentSettlementTariff;
use App\Services\Approvals\AnotherPerson;
use App\Services\AuditLogger;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\Enums\ProfileState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Writes a profile and its charges, and lets it into force once a second person agreed to it. */
final class ProfileBook
{
    private const APPROVED = 'payment_settlement.profile_approved';

    private const WHAT_IT_IS_FOR = ['merchant_account_id', 'market', 'currency', 'company_id', 'channel', 'starts_on'];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param array<string, mixed> $says the fields of the profile
     * @param list<array<string, mixed>> $charges
     * @throws NotSettled
     */
    public function write(?PaymentSettlementProfile $profile, array $says, array $charges): PaymentSettlementProfile
    {
        return DB::transaction(function () use ($profile, $says, $charges): PaymentSettlementProfile {
            $profile = $profile === null ? new PaymentSettlementProfile() : PaymentSettlementProfile::query()->lockForUpdate()->findOrFail($profile->id);
            if ($profile->exists && $profile->state !== ProfileState::Draft) {
                throw new NotSettled(translate('only_a_draft_can_be_changed'));
            }
            $profile->fill($says)->save();
            $profile->tariffs()->get()->each->delete();
            foreach ($charges as $charge) {
                $profile->tariffs()->create($charge + ['currency' => $profile->settled_currency]);
            }

            return $profile->load('tariffs');
        });
    }

    /** What stood until now, as a draft that starts today: an approved profile is never changed. */
    public function startFrom(PaymentSettlementProfile $profile): PaymentSettlementProfile
    {
        $says = collect($profile->getAttributes())->except(['id', 'state', 'proposed_by', 'proposed_at', 'approved_by', 'approved_at', 'ends_on', 'closed_until', 'created_at', 'updated_at', 'books', 'tolerances'])->all();

        return $this->write(
            profile: null,
            says: ['starts_on' => CarbonImmutable::now($profile->time_zone)->toDateString(), 'books' => $profile->books, 'tolerances' => $profile->tolerances] + $says,
            charges: $profile->tariffs->map(static fn (PaymentSettlementTariff $tariff): array => $tariff->only(['charged_for', 'way', 'programme', 'origin', 'method', 'percent', 'fixed', 'steps', 'least', 'most', 'tax_percent', 'is_given_back']))->all(),
        );
    }

    /** @throws NotSettled */
    public function propose(PaymentSettlementProfile $profile, int $by): void
    {
        $this->move(profile: $profile, from: ProfileState::Draft, says: static function (PaymentSettlementProfile $locked) use ($by): array {
            self::isWhole($locked);

            return ['state' => ProfileState::Proposed, 'proposed_by' => $by, 'proposed_at' => now()];
        }, action: 'payment_settlement.profile_proposed');
    }

    /** @throws NotSettled where the same person proposed it, or another one is in force for the very same thing from the same day */
    public function approve(PaymentSettlementProfile $profile, int $by): void
    {
        $this->move(profile: $profile, from: ProfileState::Proposed, says: static function (PaymentSettlementProfile $locked) use ($by): array {
            if (!AnotherPerson::mayApprove(writtenBy: $locked->proposed_by, approvedBy: $by)) {
                throw new NotSettled(translate(AnotherPerson::REFUSED));
            }
            self::isWhole($locked);
            // Two people who approve two profiles for the same thing at once are asked one after the other.
            PaymentSettlementProfile::query()->where('merchant_account_id', $locked->merchant_account_id)->lockForUpdate()->pluck('id');
            $same = PaymentSettlementProfile::query()->where('state', ProfileState::Approved->value)->whereDate('starts_on', $locked->starts_on->toDateString())
                ->where(collect(self::WHAT_IT_IS_FOR)->reject(static fn (string $name): bool => $name === 'starts_on')->mapWithKeys(static fn (string $name): array => [$name => $locked->{$name}])->all());
            if ($same->exists()) {
                throw new NotSettled(translate('another_profile_starts_on_that_day_for_the_very_same_thing'));
            }

            return ['state' => ProfileState::Approved, 'approved_by' => $by, 'approved_at' => now()];
        }, action: self::APPROVED);
    }

    /** @throws NotSettled */
    public function sendBack(PaymentSettlementProfile $profile, int $by): void
    {
        $this->move(profile: $profile, from: ProfileState::Proposed, says: static fn (): array => ['state' => ProfileState::Draft, 'proposed_by' => null, 'proposed_at' => null], action: 'payment_settlement.profile_sent_back');
    }

    /** No payment of a later day is taken under it. Those taken already keep it. @throws NotSettled */
    public function end(PaymentSettlementProfile $profile, string $on): void
    {
        $this->move(profile: $profile, from: ProfileState::Approved, says: static function (PaymentSettlementProfile $locked) use ($on): array {
            if ($on < CarbonImmutable::now($locked->time_zone)->toDateString() || $on < $locked->starts_on->toDateString()) {
                throw new NotSettled(translate('it_can_end_today_or_later'));
            }

            return ['ends_on' => $on];
        }, action: 'payment_settlement.profile_ended');
    }

    /** The books of these days are closed: nothing here writes into them any more. The day only moves forward. @throws NotSettled */
    public function closeUntil(PaymentSettlementProfile $profile, string $day): void
    {
        $this->move(profile: $profile, from: ProfileState::Approved, says: static function (PaymentSettlementProfile $locked) use ($day): array {
            if ($day <= ($locked->closed_until?->toDateString() ?? '')) {
                throw new NotSettled(translate('a_closed_period_is_not_opened_here'));
            }

            return ['closed_until' => $day];
        }, action: 'payment_settlement.period_closed');
    }

    /** @param callable(PaymentSettlementProfile): array<string, mixed> $says */
    private function move(PaymentSettlementProfile $profile, ProfileState $from, callable $says, string $action): void
    {
        DB::transaction(function () use ($profile, $from, $says, $action): void {
            $locked = PaymentSettlementProfile::query()->lockForUpdate()->findOrFail($profile->id);
            if ($locked->state !== $from) {
                throw new NotSettled(translate('somebody_was_quicker_look_at_it_again'));
            }
            $locked->update($says($locked));
            $this->audit->record(action: $action, subject: $locked, context: ['profile' => $locked->id, 'account' => $locked->merchant_account_id]
                + ($action === self::APPROVED ? AnotherPerson::inTheAudit(writtenBy: $locked->proposed_by, approvedBy: $locked->approved_by) : []));
        });
        $profile->refresh();
    }

    /** @throws NotSettled where two charges would answer for the same movement, or one has no figure to count with */
    private static function isWhole(PaymentSettlementProfile $profile): void
    {
        $charges = $profile->tariffs()->get();
        if ($charges->unique(static fn (PaymentSettlementTariff $tariff): string => implode('|', [$tariff->charged_for->value, $tariff->way, $tariff->programme, $tariff->origin]))->count() !== $charges->count()) {
            throw new NotSettled(translate('two_charges_are_for_the_very_same_thing'));
        }
        foreach ($charges as $tariff) {
            $needs = match ($tariff->method) {
                ChargedHow::Percent => [$tariff->percent],
                ChargedHow::Fixed => [$tariff->fixed],
                ChargedHow::PercentAndFixed => [$tariff->percent, $tariff->fixed],
                ChargedHow::Steps => [$tariff->steps],
            };
            if (in_array(null, $needs, true) || in_array([], $needs, true)) {
                throw new NotSettled(translate('a_charge_has_no_figure') . ' ' . $tariff->charged_for->inWords());
            }
        }
    }
}
