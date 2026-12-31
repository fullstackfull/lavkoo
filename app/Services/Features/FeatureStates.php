<?php

namespace App\Services\Features;

use Throwable;

/**
 * Says of every feature whether it is on, off, or cannot be used yet, and why.
 *
 * Missing is stronger than switched: what lacks its table, its add-on or its key does not work however its switch stands, and all of it is said. A feature that
 * works through another one is off while that one is.
 */
final class FeatureStates
{
    public const COULD_NOT_BE_READ = 'its_state_could_not_be_read';

    public const WORKS_THROUGH_ANOTHER = 'it_works_only_with_the_other_feature_which_is_off';

    /** @var array<string, FeatureState> */
    private array $known = [];

    public function of(Feature $feature): FeatureState
    {
        return $this->known[$feature->key] ??= $this->read($feature);
    }

    public function forget(): void
    {
        $this->known = [];
    }

    /** @return array<string, array<string, FeatureState>> by group and key, in the order of the page */
    public function all(): array
    {
        $all = array_fill_keys(array_keys(FeatureRegistry::GROUPS), []);

        foreach (FeatureRegistry::all() as $key => $feature) {
            $all[$feature->group][$key] = $this->of($feature);
        }

        return $all;
    }

    /** What the apps of the customers are told beside the settings they already read. @return array<string, bool> */
    public function toldToTheApps(): array
    {
        return array_map(
            fn (Feature $feature): bool => $this->of($feature)->isOn(),
            array_filter(FeatureRegistry::all(), static fn (Feature $feature): bool => $feature->told),
        );
    }

    private function read(Feature $feature): FeatureState
    {
        try {
            [$isOn, $why] = $feature->switch->stands();
            $missing = $this->missing($feature);
        } catch (Throwable $failure) {
            report($failure);

            return new FeatureState(is: FeatureState::NOT_YET, why: [self::reason(self::COULD_NOT_BE_READ)], technical: array_filter([$feature->switch->variable]));
        }

        $before = $feature->after === null ? null : FeatureRegistry::of($feature->after);
        $waitsFor = $before === null || $this->of($before)->isOn() ? null : $before->key;
        $technical = array_values(array_filter([$feature->switch->variable, ...array_map(static fn (Need $need): ?string => $need->technical, $missing)]));
        $reasons = array_map(static fn (Need $need): array => self::reason($need->why), $missing);

        if ($waitsFor !== null) {
            $reasons[] = self::reason(self::WORKS_THROUGH_ANOTHER, with: $waitsFor);
        }
        if ($why !== FeatureSwitch::ALWAYS_ON || $reasons === []) {
            $reasons[] = self::reason($why);
        }

        return new FeatureState(
            is: match (true) {
                $missing !== [] => FeatureState::NOT_YET,
                $isOn && $waitsFor === null => FeatureState::ON,
                default => FeatureState::OFF,
            },
            why: $reasons,
            technical: $technical,
        );
    }

    /** What is not there. A key is looked for in its table, so nothing after a missing table or add-on is asked. @return list<Need> */
    private function missing(Feature $feature): array
    {
        $missing = [];

        foreach ($feature->needs as $need) {
            if (!$need->isThere()) {
                $missing[] = $need;

                if ($need->technical !== null) {
                    break;
                }
            }
        }

        return $missing;
    }

    /** @return array{key: string, with: ?string} */
    private static function reason(string $key, ?string $with = null): array
    {
        return ['key' => $key, 'with' => $with];
    }
}
