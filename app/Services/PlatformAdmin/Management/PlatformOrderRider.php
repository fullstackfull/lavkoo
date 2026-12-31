<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use Illuminate\Support\Collection;

/**
 * Appoints who carries an order, from the phone, with the panel's own action and its message to the rider.
 *
 * The riders are the ones the panel offers for that order: at work, and of the shop where the shop ships by itself. A name is all that is said of them.
 */
final class PlatformOrderRider
{
    public const NOTHING_TO_CARRY = 'nothing_to_carry';

    public const COMPANY_CARRIES_IT = 'a_company_carries_it';

    public const NOT_A_RIDER_OF_IT = 'not_a_rider_of_this_order';

    public const RIDER_CHANGED = 'rider_changed_meanwhile';

    private const BY_A_COMPANY = 'third_party_delivery';

    public function __construct(
        private readonly PlatformOrdersOfThePanel $orders,
        private readonly DeliveryManRepositoryInterface $riders,
        private readonly OrderService $service,
    ) {
    }

    /** @return array{id: int, market: string, status: string, rider_id: ?int, is_possible: bool, why_not: ?string, riders: list<array{id: int, name: string}>} */
    public function read(PlatformAdminPrincipal $principal, int $orderId): array
    {
        return $this->described(order: $this->orders->seenBy(principal: $principal, orderId: $orderId));
    }

    /**
     * @param int|null $seen the rider the operator saw on the order, null for nobody
     *
     * @return array{id: int, market: string, status: string, rider_id: ?int, is_possible: bool, why_not: ?string, riders: list<array{id: int, name: string}>, from: ?int}
     *
     * @throws PlatformAdminApiException
     */
    public function appoint(PlatformAdminPrincipal $principal, int $orderId, ?int $seen, int $riderId): array
    {
        $order = $this->orders->seenBy(principal: $principal, orderId: $orderId, forWriting: true);
        $now = $this->riderOf(order: $order);

        $whyNot = match (true) {
            $now !== $seen => self::RIDER_CHANGED,
            !$this->ridersFor(order: $order)->contains('id', $riderId) => $this->whyNot(order: $order) ?? self::NOT_A_RIDER_OF_IT,
            default => $this->whyNot(order: $order),
        };
        if ($whyNot !== null) {
            throw PlatformAdminApiException::notPossible(reason: $whyNot, extra: ['rider_id' => $now]);
        }

        $this->orders->appoint(orderId: $orderId, riderId: $riderId);

        return $this->described(order: $order->refresh()) + ['from' => $now];
    }

    private function whyNot(Order $order): ?string
    {
        return match (true) {
            !in_array($order->order_status, PlatformOrderSteps::STEPS, true) => PlatformOrderEnding::IS_OVER,
            $this->service->getCheckIsOrderOnlyDigital(order: $order) => self::NOTHING_TO_CARRY,
            $order->delivery_type === self::BY_A_COMPANY => self::COMPANY_CARRIES_IT,
            default => null,
        };
    }

    /** @return Collection<int, DeliveryMan> */
    private function ridersFor(Order $order): Collection
    {
        $isCarriedByItsShop = $order->seller_is === 'seller' && $order->shipping_responsibility === 'sellerwise_shipping';

        return collect($this->riders->getListWhere(filters: ['seller_id' => $isCarriedByItsShop ? $order->seller_id : 0], dataLimit: 'all'))
            ->filter(static fn (DeliveryMan $rider): bool => (bool) $rider->is_active)
            ->values();
    }

    private function riderOf(Order $order): ?int
    {
        return $order->delivery_man_id ? (int) $order->delivery_man_id : null;
    }

    /** @return array{id: int, market: string, status: string, rider_id: ?int, is_possible: bool, why_not: ?string, riders: list<array{id: int, name: string}>} */
    private function described(Order $order): array
    {
        $whyNot = $this->whyNot(order: $order);

        return [
            'id' => (int) $order->id,
            'market' => $this->orders->marketOf(order: $order),
            'status' => (string) $order->order_status,
            'rider_id' => $this->riderOf(order: $order),
            'is_possible' => $whyNot === null,
            'why_not' => $whyNot,
            'riders' => $whyNot === null
                ? $this->ridersFor(order: $order)->map(static fn (DeliveryMan $rider): array => ['id' => (int) $rider->id, 'name' => trim($rider->f_name . ' ' . $rider->l_name)])->all()
                : [],
        ];
    }
}
