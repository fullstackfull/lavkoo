<?php

namespace App\Services\Approvals;

use App\Models\ProviderFulfillment;
use App\Services\SalesChannels\Attention\AttentionRegistry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Request;

/**
 * Which order's goods a release of the panel lets go, and in which market: what the second person is asked about.
 *
 * The panel has two screens that let goods go, and no other. A shipment that is held, or whose first sending came to nothing, is sent to the
 * warehouse of the carrier by a person; and an order a marketplace took after our market had stopped waits until a person lets it through. The
 * stock a cart or a marketplace order holds is given back by the order itself, never by a button.
 */
final class GoodsWaitingToLeave
{
    private const SHIPMENTS = 'admin.fulfillment-providers.fulfillments.action';

    public function __construct(private readonly AttentionRegistry $sources)
    {
    }

    /** @return array{order: ?string, country: ?string} nothing at all for a row that is gone, which its own screen answers */
    public function behind(Request $request): array
    {
        return $request->routeIs(self::SHIPMENTS)
            ? $this->ofAShipment(id: (int) $request->route('id'))
            : $this->ofAnOrderHeldBack(source: (string) $request->route('source'), id: (int) $request->route('id'));
    }

    /** @return array{order: ?string, country: ?string} */
    private function ofAShipment(int $id): array
    {
        $order = ProviderFulfillment::query()->with('order')->find($id)?->order;

        if ($order === null) {
            return ['order' => null, 'country' => null];
        }

        $country = StorefrontCountry::of((string) ($order[OrderStorefrontSnapshot::COLUMN] ?? ''));

        return ['order' => '#' . $order->getKey(), 'country' => $country === '' ? StorefrontResolver::fromConfig()->defaultCountry() : $country];
    }

    /** @return array{order: ?string, country: ?string} */
    private function ofAnOrderHeldBack(string $source, int $id): array
    {
        $held = $this->sources->find($source);
        $row = $held?->rowsForAPerson()->find($id);

        return $row === null ? ['order' => null, 'country' => null] : [
            'order' => (string) $row->getAttribute((string) $held->column('reference')),
            'country' => $held->factsOf($row)['market'] ?? null,
        ];
    }
}
