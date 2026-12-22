<?php

namespace App\Services\PlatformAdmin;

use App\Enums\PlatformAdmin\AlertEntity;
use App\Exceptions\PlatformAdminApiException;

/**
 * The entities behind one alert, by kind, id and market, with the way to each (GCC-20: "in-app deep links from global alerts to the relevant store
 * and entity", with "permission checks on alert open").
 *
 *  - **The alert is looked for among the ones raised for this operator now.** An id nobody has, the id of another market's alert, that of a health
 *    alert asked for without `health` and that of an alert that is over are one answer, so an id says nothing to whoever may not see it.
 *  - **An entity is named only to a grant that holds that entity's own list.** The rows are read from the list the alert leads to, so what is named
 *    here is what the list shows, and a grant the list would refuse is refused here with the same words.
 *  - **It is a kind, an id and a market, and never a name.** Whose order it is and what the product is called are for the list, to whoever may open it.
 */
final class PlatformAlertEntities
{
    public function __construct(
        private readonly PlatformAlertService $alerts,
        private readonly PlatformAlertHealthFigures $healthFigures,
        private readonly PlatformConditionedLists $lists,
    ) {
    }

    /**
     * An alert that counts rows of two kinds leads to two places. The kinds the grant may open are named, the others are said to be there; when it may
     * open none of them there is nothing to name and the answer is the list's own refusal.
     *
     * @throws PlatformAdminApiException
     */
    public function behind(PlatformAdminPrincipal $principal, string $alertId, PlatformPagination $pagination): PlatformEntitiesOfAnAlert
    {
        $alert = $this->alerts->findIn(
            alerts: $this->alerts->forMarkets(selected: $principal->markets, health: $this->healthFigures->forPrincipal(principal: $principal)),
            id: $alertId,
        ) ?? throw PlatformAdminApiException::alertNotFound();

        [$open, $closed] = collect($alert['leads_to'])->partition(static fn (PlatformAlertWay $way): bool => $way->kind->capability() === null || $principal->can($way->kind->capability()));

        if ($closed->isNotEmpty() && $open->every(static fn (PlatformAlertWay $way): bool => $way->kind === AlertEntity::Market)) {
            throw PlatformAdminApiException::capabilityNotAllowed(capability: (string) $closed->first()->kind->capability());
        }

        $numbers = $open->map(fn (PlatformAlertWay $way): int => $this->numberOf(way: $way, alert: $alert))->values()->all();

        return new PlatformEntitiesOfAnAlert(
            alertId: $alertId,
            alertCode: $alert['code'],
            storefrontCountry: $alert['market'],
            severity: $alert['severity'],
            count: $alert['count'],
            entities: $this->page(ways: $open->values()->all(), numbers: $numbers, pagination: $pagination),
            total: array_sum($numbers),
            withheld: $closed->map(static fn (PlatformAlertWay $way): AlertEntity => $way->kind)->values()->all(),
            pagination: $pagination,
        );
    }

    /**
     * How many entities stand at the end of one way. Where the alert counted the entities themselves, its count is their number; where it counted what
     * happened to them, the reader of that figure names them.
     *
     * @param array<string, mixed> $alert
     */
    private function numberOf(PlatformAlertWay $way, array $alert): int
    {
        return $way->condition === null ? 1 : $this->lists->numberNamedBy(kind: $way->kind, condition: $way->condition, market: $way->market) ?? $alert['count'];
    }

    /**
     * One page across the ways, each beginning where the one before it ends.
     *
     * @param list<PlatformAlertWay> $ways
     * @param list<int> $numbers how many entities each way holds
     *
     * @return list<array{kind: string, id: ?int, market: string, link: string}>
     */
    private function page(array $ways, array $numbers, PlatformPagination $pagination): array
    {
        $entities = [];
        $skip = $pagination->offset();

        foreach ($ways as $index => $way) {
            $room = $pagination->perPage - count($entities);

            if ($room > 0 && $skip < $numbers[$index]) {
                $entities = [...$entities, ...array_map($way->entity(...), $this->idsOf(way: $way, offset: $skip, limit: $room))];
            }

            $skip = max(0, $skip - $numbers[$index]);
        }

        return $entities;
    }

    /** @return list<int|null> the ids of one page of the list a way leads to; the market has none */
    private function idsOf(PlatformAlertWay $way, int $offset, int $limit): array
    {
        $page = ['market' => $way->market, 'condition' => $way->condition, 'offset' => $offset, 'limit' => $limit];

        return match ($way->kind) {
            AlertEntity::Order => array_column($this->lists->orders(...$page)['orders'], 'id'),
            AlertEntity::Product => array_column($this->lists->products(...$page)['products'], 'id'),
            AlertEntity::Seller => array_column($this->lists->sellers(...$page)['sellers'], 'seller_id'),
            AlertEntity::Market => [null],
        };
    }
}
