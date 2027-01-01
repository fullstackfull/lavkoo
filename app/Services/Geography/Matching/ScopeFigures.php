<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Services\Fulfillment\ProviderCityMappingService;

/** How one scope stands, counted over the places that are needed and no others. What nobody needs yet is no success: its share is not told. */
final readonly class ScopeFigures
{
    public function __construct(private PlaceQuestions $questions)
    {
    }

    /** @return array{needed: int, by_itself: int, by_a_person: int, held: int, conflict: int, not_served: int, coverage_unknown: int, open: int, orders: int, share_by_itself: int|null} */
    public function of(CarrierPlaceScope $scope): array
    {
        $waiting = $this->questions->ordersWaiting($scope);
        $list = CarrierPlacesList::ofScope($scope);
        $figures = ['needed' => 0, 'by_itself' => 0, 'by_a_person' => 0, 'held' => 0, 'conflict' => 0, 'not_served' => 0, 'coverage_unknown' => 0];

        foreach ($this->questions->neededIn(scope: $scope, waiting: $waiting) as $places) {
            $links = $list->links()->whereIn('address_city_id', $places->keys()->all())->get()->groupBy('address_city_id');
            $rows = $list->byId($links->flatten(1)->filter->isApproved()->pluck('external_city_id')->map(strval(...))->all());
            $figures['needed'] += $places->count();

            foreach ($links as $ofOne) {
                $standing = $ofOne->first(static fn ($link): bool => $link->status->takesThePlace());
                $row = $standing?->isApproved() ? $rows->get((string) $standing->external_city_id) : null;
                $figures['held'] += (int) $ofOne->contains(static fn ($link): bool => $link->status === MappingStatus::Held);
                $figures['not_served'] += (int) ($standing?->status === MappingStatus::NotServed || $row?->coverage === 'not_served');
                $figures['by_itself'] += (int) ($standing?->isApproved() && $standing->method === ProviderCityMappingService::METHOD_AUTO_UNIQUE);
                $figures['by_a_person'] += (int) ($standing?->isApproved() && $standing->method !== ProviderCityMappingService::METHOD_AUTO_UNIQUE);
                $figures['coverage_unknown'] += (int) ($row !== null && $row->coverage === null);
            }
        }

        $open = CarrierPlaceQuestion::query()->open()->where('scope_id', $scope->id);
        $figures['conflict'] = (clone $open)->where('reason', CarrierPlaceQuestion::CONFLICT)->count();

        return $figures + [
            'open' => $open->count(),
            'orders' => array_sum($waiting),
            'share_by_itself' => $figures['needed'] === 0 ? null : (int) floor($figures['by_itself'] * 100 / $figures['needed']),
        ];
    }
}
