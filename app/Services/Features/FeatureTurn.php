<?php

namespace App\Services\Features;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Services\AuditLogger;
use App\Services\Platform\Policy;
use DomainException;

/**
 * Switches a feature from the page of the features. It writes where the switch always was, so the page that held it before says the same afterwards.
 *
 * Off is always allowed. On is refused while something it needs is missing, because a switch that shows on and does nothing is a lie.
 */
final class FeatureTurn
{
    public const RECORDED_AS = 'platform.feature_switched';

    public function __construct(
        private readonly FeatureStates $states,
        private readonly Policy $policy,
        private readonly BusinessSettingRepositoryInterface $settings,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @throws DomainException with the words for the person who asked */
    public function turn(Feature $feature, bool $on): void
    {
        if (!$feature->here) {
            throw new DomainException(translate('this_feature_is_switched_on_its_own_page'));
        }

        $this->states->forget();
        $state = $this->states->of($feature);

        if ($on && $state->is === FeatureState::NOT_YET) {
            throw new DomainException($state->reasons()[0]);
        }

        [$before] = $feature->switch->stands();
        $this->write($feature->switch, $on);
        $this->states->forget();

        if ($before !== $on) {
            $this->audit->record(action: self::RECORDED_AS, before: [$feature->key => $before], after: [$feature->key => $on]);
        }
    }

    private function write(FeatureSwitch $switch, bool $on): void
    {
        if ($switch->policy !== null) {
            $this->policy->save([$switch->policy => $on]);

            return;
        }

        $this->settings->updateOrInsert(type: (string) $switch->setting, value: (int) $on);
    }
}
