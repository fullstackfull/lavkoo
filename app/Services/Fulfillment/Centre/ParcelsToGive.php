<?php

namespace App\Services\Fulfillment\Centre;

use App\Models\Admin;
use App\Models\OrderDetail;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\PlaceOfGoods;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use Illuminate\Support\Collection;

/** The parcels of one order with the company each was given to, by the rules or by hand, as the page of the choice shows them. */
final readonly class ParcelsToGive
{
    public function __construct(private KeptDecisions $kept, private WhoShipsAnOrder $whoShips, private WishesOfAParcel $wishes)
    {
    }

    /** What was kept, with nothing asked again. Empty while the rules are off, without a look at the order. @return Collection<int, array<string, mixed>> */
    public function kept(int $orderId): Collection
    {
        return $this->whoShips->isAsked() ? $this->inWords($this->kept->ofOrder($orderId)) : new Collection();
    }

    /** @param Collection<string, WhoShipsDecision> $rows @return Collection<int, array<string, mixed>> */
    private function inWords(Collection $rows): Collection
    {
        $names = $this->namesOf($rows);
        $people = Admin::query()->whereIn('id', $rows->pluck('chosen_by')->filter())->pluck('name', 'id');

        return $rows->map(fn (WhoShipsDecision $row): array => [
            'parcel' => $row->parcel,
            'answer' => WhoShips::fromArray($row->decision),
            'goods' => array_map(static fn (array $line): array => ['name' => $names[$line['line']] ?? '', 'units' => $line['units']], $row->goods['lines'] ?? []),
            'whyThisWarehouse' => PlaceOfGoods::fromArray($row->goods['place'] ?? [])->why,
            'by' => $row->choice === null ? null : ($people[$row->chosen_by] ?? translate('nobody_by_name')),
            'chosen' => $row->choice === null ? '' : $row->choice['account'] . '|' . $row->choice['service'],
            'isBooked' => KeptDecisions::isBooked($row),
            'shipment' => $row->provider_fulfillment_id,
            'takes' => $row->provider_fulfillment_id === null ? $this->takenBy(WhoShips::fromArray($row->decision)->chosen) : [],
        ])->values();
    }

    /** @return list<string> what may be said of a parcel that has no shipment yet */
    private function takenBy(?Candidate $chosen): array
    {
        return $chosen === null ? [] : $this->wishes->takenBy(provider: $chosen->account->provider, account: $chosen->account->id, service: $chosen->service);
    }

    /** @param Collection<string, WhoShipsDecision> $rows @return Collection<int, string> by order line */
    private function namesOf(Collection $rows): Collection
    {
        $lines = $rows->flatMap(static fn (WhoShipsDecision $row): array => array_column($row->goods['lines'] ?? [], 'line'));

        return OrderDetail::query()->whereIn('id', $lines)->pluck('product_details', 'id')
            ->map(static fn (mixed $product): string => (string) ((is_array($product) ? $product : json_decode((string) $product, true))['name'] ?? ''));
    }
}
