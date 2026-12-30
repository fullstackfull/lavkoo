<?php

namespace App\Services\Loyalty;

use App\Models\OrderDetailsRewards;
use App\Services\Customer\CustomerPointsWriter;
use App\Services\Money\MoneyRules;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The points an order earns, recorded on its lines, credited from there when it is delivered and taken back from there when a line is
 * refunded (e:353).
 *
 * The record a line carries was never the record of what its customer was given. A line of 300 and a line of 100 at 10% record 22.5 and 2.5
 * points, because each share is scaled twice, while the delivery counts the order again and credits 40; refunding both lines then takes back
 * 25. So a customer who returned everything kept 15 points, and a line of an order that earned nothing had points taken back for it.
 *
 * With {@see SETTING} on, an order's points are counted once ({@see LoyaltyEarning::pointsOfTheOrder()}), in the order's own market, and
 * shared over its lines in proportion to their goods, in whole points that add up to exactly the order's. They are recorded when the order
 * is placed and again after every edit; the delivery credits the sum of the records and claims every one of them; a refund takes back what
 * its line recorded, and nothing for an order that was never credited.
 *
 * **What was given is read from the points ledger and not from the claim**, because three of the channels that credited a delivery never
 * claimed its record, and the two that did claimed one line of several. So an order credited before the setting was on is not credited
 * again, and a refund of one of its lines takes back that line's share of what its customer really received.
 */
final class PointsRecordedOnTheLines
{
    public const SETTING = 'gcc.loyalty.points_are_recorded_on_the_lines';

    private const REWARD_TYPE = 'loyalty_point';

    /** Marks a record written here, whose points are whole and add up to the order's, apart from the shares written before the setting. */
    private const WHOLE_POINTS = 'whole_points_of_the_order';

    public function __construct(private readonly LoyaltyEarning $earning, private readonly StorefrontCurrency $currency)
    {
    }

    public static function areInForce(): bool
    {
        return MoneyRules::isOn(rule: MoneyRules::POINTS_ARE_TAKEN_BACK_AS_GIVEN);
    }

    /**
     * Records the order's points on its lines, or, for an order whose customer already has them, shares out what they were given.
     *
     * @return bool false when nothing was recorded: the programme records none for this order, or the store holds no rate to count from
     */
    public function record(int|string $orderId, string $surface): bool
    {
        $order = DB::table('orders')->where('id', $orderId)->first();

        if ($order === null) {
            return false;
        }

        $given = $this->pointsGivenFor(order: $order);

        if ($given > 0) {
            $this->writeOnTheLines(order: $order, points: $given, areGiven: true);

            return true;
        }

        return $this->currency->withinOrder(order: $order, callback: function () use ($order, $surface): bool {
            if (!$this->theProgrammeRecordsPoints()) {
                return false;
            }

            $points = $this->earning->pointsOfTheOrder(order: $order, surface: $surface);

            if ($points === null) {
                return false;
            }

            $this->writeOnTheLines(order: $order, points: $points, areGiven: false);

            return true;
        });
    }

    /**
     * Credits a delivered order with the points its lines record, once.
     *
     * The records are locked before they are read, so of two deliveries of one order the second waits and then finds nothing left to claim.
     * Shares written before the setting was on are counted again first: credited as they stand they would give 25 points of 40.
     */
    public function creditTheDelivery(object $order, string $surface): void
    {
        $origin = LedgerOrigin::order(id: $order['id']);

        if (!$this->earning->programmeIsOn(origin: $origin)) {
            return;
        }

        try {
            DB::transaction(function () use ($order, $surface, $origin): void {
                $waiting = $this->recordsWaitingFor(orderId: $order['id']);

                if ($waiting->isEmpty()) {
                    return;
                }

                $given = $this->pointsGivenFor(order: $order);

                if ($given > 0 || $waiting->contains(fn (object $record): bool => !$this->isInWholePoints(record: $record))) {
                    if (!$this->record(orderId: $order['id'], surface: $surface) || $given > 0) {
                        return;
                    }

                    $waiting = $this->recordsWaitingFor(orderId: $order['id']);
                }

                $points = (int) $waiting->sum('reward_amount');

                if ($points > 0 && !CustomerPointsWriter::write(
                    customerId: $order['customer_id'],
                    reference: (string) $order['id'],
                    amount: 0,
                    transactionType: 'order_place',
                    origin: $origin,
                    pointsOfTheOrder: $points,
                )) {
                    throw new DeliveryPointsRefused();
                }

                DB::table('order_details_rewards')->whereIn('id', $waiting->pluck('id'))->update(['reward_delivered' => 1, 'updated_at' => now()]);
            });
        } catch (DeliveryPointsRefused) {
            // The claims went back with the transaction, so the points are still there to be credited.
        }
    }

    /** The points a refund of this line takes back: what the line recorded of what its customer was given, and nothing where they were given none. */
    public function pointsToTakeBack(object $record): int
    {
        $order = DB::table('orders')->where('id', $record->order_id)->first();
        $given = $order === null ? 0 : $this->pointsGivenFor(order: $order);

        return match (true) {
            $given <= 0 => 0,
            $this->isInWholePoints(record: $record) => (int) $record->reward_amount,
            default => $this->sharesOf(orderId: $order->id, points: $given)[$record->order_details_id] ?? 0,
        };
    }

    private function pointsGivenFor(object $order): int
    {
        return (int) DB::table('loyalty_point_transactions')
            ->where('user_id', data_get($order, 'customer_id'))
            ->where('transaction_type', 'order_place')
            ->where('reference', (string) data_get($order, 'id'))
            ->sum('credit');
    }

    /** The two switches and the rate an order has always needed for its points to be recorded, read in the market it was sold in. */
    private function theProgrammeRecordsPoints(): bool
    {
        return (int) getWebConfig(name: 'loyalty_point_status') === 1
            && (int) getWebConfig(name: 'loyalty_point_for_each_order') === 1
            && (float) getWebConfig(name: 'loyalty_point_item_purchase_point') > 0;
    }

    private function writeOnTheLines(object $order, int $points, bool $areGiven): void
    {
        $terms = [
            'loyalty_point_item_purchase_point' => getWebConfig(name: 'loyalty_point_item_purchase_point'),
            self::WHOLE_POINTS => $points,
        ];

        foreach ($this->sharesOf(orderId: $order->id, points: $points) as $orderDetailsId => $share) {
            OrderDetailsRewards::updateOrCreate([
                'order_id' => $order->id,
                'order_details_id' => $orderDetailsId,
                'reward_type' => self::REWARD_TYPE,
            ], [
                'reward_amount' => $share,
                'reward_details' => $terms + ['individual_loyalty_point' => $share],
                'reward_delivered' => $areGiven ? 1 : 0,
            ]);
        }
    }

    /**
     * An order's points over its lines by the size of their goods, in whole points: each line's part is cut down and the points left over go
     * to the parts that lost the most. An order whose goods came to nothing keeps its points on its first line.
     *
     * @return array<int, int> points by order line
     */
    private function sharesOf(int|string $orderId, int $points): array
    {
        $goods = DB::table('order_details')->where('order_id', $orderId)->orderBy('id')->get(['id', 'price', 'qty', 'discount'])
            ->mapWithKeys(static fn (object $line): array => [$line->id => max(0.0, (float) $line->price * (float) $line->qty - (float) $line->discount)]);
        $allGoods = $goods->sum();
        $firstLine = $goods->keys()->first();

        $exactParts = $goods->map(static fn (float $ofThisLine, int $lineId): float => match (true) {
            $allGoods > 0 => $points * $ofThisLine / $allGoods,
            $lineId === $firstLine => (float) $points,
            default => 0.0,
        })->all();

        return array_map(static fn (Money $share): int => (int) $share->toFloat(), Money::of($points)->acrossParts(exactParts: $exactParts, scale: 0));
    }

    /** @return Collection<int, object> */
    private function recordsWaitingFor(int|string $orderId): Collection
    {
        return DB::table('order_details_rewards')
            ->where('order_id', $orderId)
            ->where('reward_type', self::REWARD_TYPE)
            ->where('reward_delivered', '!=', 1)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function isInWholePoints(object $record): bool
    {
        $terms = $record->reward_details;

        return array_key_exists(self::WHOLE_POINTS, (array) (is_string($terms) ? json_decode($terms, true) : $terms));
    }
}
