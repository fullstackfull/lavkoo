<?php

namespace App\Services\Profiles\Commission;

use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * How far the shop has gone with what people earn: off, on trial, or real. Off is a look at the settings that are read already, and nothing of the commission is asked.
 *
 * On trial the same figures are worked out and owed to nobody. Real can only follow a trial, and begins with the orders made from that moment on: a line keeps
 * the word it was written under, so a trial never becomes money.
 */
class CommissionStage
{
    public const OFF = 'off';
    public const TRIAL = 'trial';
    public const REAL = 'real';

    public function __construct(private readonly ProfileSettings $settings, private readonly ProfileSheets $sheets, private readonly CommissionRules $rules)
    {
    }

    public function now(): string
    {
        return match (true) {
            $this->settings->get('commission.trial') === null => self::OFF,
            $this->settings->get('commission.real') === null => self::TRIAL,
            default => self::REAL,
        };
    }

    public function isOn(): bool
    {
        return $this->now() !== self::OFF;
    }

    public function isReal(): bool
    {
        return $this->now() === self::REAL;
    }

    /** Whether they may read what they earn themselves. */
    public function isSeen(): bool
    {
        return $this->isOn() && $this->settings->get('commission.seen');
    }

    public function since(string $stage): ?Carbon
    {
        $since = $this->settings->get($stage === self::REAL ? 'commission.real' : 'commission.trial');

        return $since === null ? null : Carbon::parse($since);
    }

    /** Whether an order of this moment is figured on trial, or null where it is not figured at all. */
    public function isTrialAt(CarbonInterface $moment): ?bool
    {
        $trial = $this->since(self::TRIAL);
        $real = $this->since(self::REAL);

        return $trial === null || $moment->lt($trial) ? null : $real === null || $moment->lt($real);
    }

    /** @throws ProfileRefusedException */
    public function turn(string $to, ?int $by = null): void
    {
        $now = $this->now();
        if ($to === $now) {
            return;
        }
        if ($to === self::REAL) {
            $now === self::TRIAL || throw new ProfileRefusedException(translate('let_it_run_on_trial_first'));
            $this->rules->anyHoldsNow() || throw new ProfileRefusedException(translate('no_agreement_is_approved_yet_so_nobody_would_earn_anything'));
        }
        $moment = now()->toDateTimeString();
        $this->sheets->setTheCommission(by: $by, values: match ($to) {
            self::OFF => ['commission.trial' => null, 'commission.real' => null],
            self::TRIAL => ['commission.trial' => $now === self::OFF ? $moment : $this->settings->get('commission.trial'), 'commission.real' => null],
            self::REAL => ['commission.real' => $moment],
        });
    }

    /** @param array<string, mixed> $values what holds beside the stage */
    public function agree(array $values, ?int $by = null): void
    {
        $this->sheets->setTheCommission(values: array_diff_key($values, ['commission.trial' => 0, 'commission.real' => 0]), by: $by);
    }
}
