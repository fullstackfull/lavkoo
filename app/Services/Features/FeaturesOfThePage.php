<?php

namespace App\Services\Features;

use App\Utils\Helpers;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\Route;

/** The features as the page of the panel draws them: grouped, counted, and each with the door to its settings where this administrator may open it. */
final class FeaturesOfThePage
{
    private const ASKS_FOR_A_MODULE = 'module:';

    public function __construct(private readonly FeatureStates $states)
    {
    }

    /** @return array<string, array{title: string, scene: string, features: array<string, array{feature: Feature, state: FeatureState, door: ?string}>}> */
    public function groups(?string $show = null): array
    {
        $groups = [];

        foreach ($this->states->all() as $group => $states) {
            $features = [];

            foreach ($states as $key => $state) {
                if ($show === null || $state->is === $show) {
                    $feature = FeatureRegistry::of($key);
                    $features[$key] = ['feature' => $feature, 'state' => $state, 'door' => $this->doorOf($feature)];
                }
            }

            if ($features !== []) {
                $groups[$group] = ['title' => translate('features_' . $group), 'scene' => FeatureRegistry::GROUPS[$group], 'features' => $features];
            }
        }

        return $groups;
    }

    /** @return array<string, int> how many are on, off and not usable yet */
    public function counts(): array
    {
        return array_merge(
            [FeatureState::ON => 0, FeatureState::OFF => 0, FeatureState::NOT_YET => 0],
            array_count_values(array_map(static fn (FeatureState $state): string => $state->is, array_merge(...array_values($this->states->all())))),
        );
    }

    private function doorOf(Feature $feature): ?string
    {
        [$name, $with] = ($feature->page ?? []) + [null, []];
        $route = $name === null ? null : Route::getRoutes()->getByName($name);

        return $route !== null && $this->mayOpen($route) ? route($name, $with) : null;
    }

    /** The door asks for its module where it stands, so the page asks for the same one. */
    private function mayOpen(OneRoute $route): bool
    {
        return collect($route->gatherMiddleware())
            ->filter(static fn (mixed $asks): bool => is_string($asks) && str_starts_with($asks, self::ASKS_FOR_A_MODULE))
            ->every(static fn (string $asks): bool => Helpers::module_permission_check(substr($asks, strlen(self::ASKS_FOR_A_MODULE))));
    }
}
