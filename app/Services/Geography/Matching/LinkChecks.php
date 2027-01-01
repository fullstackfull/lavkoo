<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\AuditLogger;
use App\Services\Fulfillment\ProviderCityMappingService;
use Illuminate\Support\Collection;

/**
 * Looks at every approved link of a list after the whole of it was read again, and holds the ones that no longer point at what they were made for. A held link
 * routes nothing, says why, and waits for a person; it is never made good again by the same name coming back.
 */
final readonly class LinkChecks
{
    public const GONE = 'no_longer_listed';

    public const NEW_NUMBER = 'number_changed';

    public const REUSED_NUMBER = 'number_reused';

    public const OTHER_PARENT = 'parent_changed';

    public const NOT_SELECTABLE = 'no_longer_selectable';

    public const OTHER_ACCOUNT = 'account_changed';

    private const PART = 200;

    public function __construct(private AuditLogger $audit)
    {
    }

    /** @return int how many were held */
    public function afterAWholeReading(CarrierPlaceScope $scope): int
    {
        $list = CarrierPlacesList::ofScope($scope);

        return $this->through(list: $list, scope: $scope, whyNot: function (Collection $links) use ($list): array {
            $rows = $list->byId($links->pluck('external_city_id')->map(strval(...))->all());
            $reasons = [];
            foreach ($links as $link) {
                $was = (array) data_get($link->evidence, 'provider_city', []);
                $row = $rows->get((string) $link->external_city_id);
                $reasons[$link->id] = $row === null || $row->missing_since !== null ? $this->whereItWent(list: $list, link: $link, was: $was) : $this->whatChanged(row: $row, was: $was);
            }

            return $reasons;
        });
    }

    /** Another account stands behind the number of this one: nothing proves that its numbers mean the same places. @return int how many were held */
    public function afterTheAccountChanged(CarrierPlaceScope $scope): int
    {
        return $this->through(list: CarrierPlacesList::ofScope($scope), scope: $scope, whyNot: static fn (Collection $links): array => $links->mapWithKeys(static fn (ProviderCityMapping $link): array => [$link->id => self::OTHER_ACCOUNT])->all());
    }

    /** @param callable(Collection<int, ProviderCityMapping>): array<int, string|null> $whyNot */
    private function through(CarrierPlacesList $list, CarrierPlaceScope $scope, callable $whyNot): int
    {
        $held = [];
        // A link that names no country was made when the platform served one.
        ProviderCityMappingService::ofCountry($list->links()->approved(), $list->key, $scope->country)->chunkById(self::PART, function (Collection $links) use ($scope, $whyNot, &$held): void {
            foreach (array_filter($whyNot($links)) as $id => $reason) {
                $isHeld = ProviderCityMapping::query()->whereKey($id)->where('status', MappingStatus::Approved->value)->toBase()
                    ->update(['status' => MappingStatus::Held->value, 'approved_slot' => null, 'held_reason' => $reason, 'held_at' => now(), 'updated_at' => now()]);
                if ($isHeld === 1) {
                    $held[$reason] = ($held[$reason] ?? 0) + 1;
                    $this->audit->record(
                        action: 'provider_city_mapping.held',
                        subject: ['type' => 'provider_city_mapping', 'id' => $id],
                        before: ['status' => MappingStatus::Approved->value],
                        after: ['status' => MappingStatus::Held->value, 'reason' => $reason],
                        context: ['scope_id' => $scope->id],
                        country: $scope->country,
                    );
                }
            }
        });

        return array_sum($held);
    }

    /** @param array<string, mixed> $was */
    private function whatChanged(ProviderCity $row, array $was): ?string
    {
        $before = PlaceNames::allWide([$was['name_ar'] ?? null, $was['name_en'] ?? null]);
        $now = PlaceNames::allWide([$row->name_ar, $row->name_en, ...array_values((array) $row->names)]);
        $parentBefore = (string) ($was['parent'] ?? $was['region_id'] ?? '');
        $parentNow = (string) ($row->parent_ref ?? $row->region_external_id ?? '');

        return match (true) {
            $before !== [] && array_intersect($before, $now) === [] => self::REUSED_NUMBER,
            $parentBefore !== '' && $parentNow !== '' && $parentBefore !== $parentNow => self::OTHER_PARENT,
            $row->is_selectable === false => self::NOT_SELECTABLE,
            default => null,
        };
    }

    /** @param array<string, mixed> $was */
    private function whereItWent(CarrierPlacesList $list, ProviderCityMapping $link, array $was): string
    {
        $named = $list->named(keys: PlaceNames::allWide([$was['name_ar'] ?? null, $was['name_en'] ?? null]), level: (string) ($link->level ?? PlacesToLink::CITY));

        return $named === [] ? self::GONE : self::NEW_NUMBER;
    }
}
