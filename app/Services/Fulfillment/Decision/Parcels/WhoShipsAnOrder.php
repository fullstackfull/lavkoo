<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Models\WhoShipsDecision;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\WhoShipsByTheOwnersRules;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\LineOfAParcel;
use App\Services\Fulfillment\FulfillmentMoney;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Who ships each parcel of an order that was placed: decided when it is placed, kept with it, asked again while nothing is booked, and never moved afterwards.
 * While the rules are off nothing here reads or writes anything.
 */
final class WhoShipsAnOrder
{
    public function __construct(
        private readonly DecidesWhoShips $decides,
        private readonly WhoShipsByTheOwnersRules $rules,
        private readonly ParcelsOfAnOrder $parcels,
        private readonly KeptDecisions $kept,
        private readonly StandingOfAccounts $standing,
        private readonly FulfillmentMoney $money,
        private readonly CarrierDesks $desks,
        private readonly TablesOfTheShop $tables,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isAsked(): bool
    {
        return OwnersRules::areOn() && $this->tables->has('who_ships_decisions');
    }

    /**
     * Decides every parcel that is not booked by the rules of now, and keeps the answers.
     *
     * @return Collection<string, WhoShipsDecision> of all its parcels
     */
    public function ask(int|string $orderId): Collection
    {
        if (!$this->isAsked()) {
            return new Collection();
        }

        return DB::transaction(function () use ($orderId): Collection {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
            if ($order === null) {
                return new Collection();
            }
            $before = $this->kept->ofOrder((int) $order->id, isLocked: true);
            $parcels = $this->parcels->of($order, $before);
            foreach ($parcels as $name => $parcel) {
                $row = $before->get($name);
                if ($row === null || !KeptDecisions::isBooked($row)) {
                    $this->kept->keep((int) $order->id, $parcel, $this->decides->decide($parcel->asked));
                }
            }
            $this->kept->forgetOthers((int) $order->id, array_keys($parcels));

            return $this->kept->ofOrder((int) $order->id);
        });
    }

    /**
     * The same inside the transaction that writes the order. A failure of ours costs nobody the order, and it is asked again before any booking. A deadlock is
     * handed on: the database has taken back the whole order by then, and only its writer can write it again.
     */
    public function askWhenPlaced(int|string $orderId): void
    {
        try {
            $this->ask($orderId);
        } catch (DeadlockException $deadlock) {
            throw $deadlock;
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /**
     * A person gives one parcel to a company. What its contract does not cover, and what the owner forbids, stays refused, and then nothing is changed.
     *
     * @throws NotAllowed with every reason
     */
    public function choose(int $orderId, string $parcel, AccountOfACompany $account, ?string $service, ?int $by, ?int $role): WhoShipsDecision
    {
        return $this->changeTheChoice($orderId, $parcel, new ManualChoice($account, $service, $by, $role));
    }

    /** @throws NotAllowed where it is booked */
    public function leaveToTheRules(int $orderId, string $parcel): WhoShipsDecision
    {
        return $this->changeTheChoice($orderId, $parcel, null);
    }

    private function changeTheChoice(int $orderId, string $name, ?ManualChoice $choice): WhoShipsDecision
    {
        if (!$this->isAsked()) {
            throw new NotAllowed([new Reason(key: 'who_ships_for_whom_is_switched_off', repairKey: 'switch_it_on_first')]);
        }

        return DB::transaction(function () use ($orderId, $name, $choice): WhoShipsDecision {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $rows = $this->kept->ofOrder($orderId, isLocked: true);
            $parcel = $this->parcels->of($order, $rows)[$name] ?? throw new NotAllowed([new Reason(key: 'this_parcel_is_not_in_the_order', repairKey: 'open_the_order_again')]);
            $row = $rows->get($name);
            if ($row !== null && KeptDecisions::isBooked($row)) {
                throw new NotAllowed([new Reason(key: 'this_parcel_is_booked_and_stays_with_its_company', repairKey: 'cancel_the_booking_first')]);
            }
            $parcel = $parcel->with($choice, $parcel->asked->reference);
            $answer = $this->decides->decide($parcel->asked);
            if ($choice !== null && !($answer->isChosen() && $answer->chosen->account->is($choice->account)) && $answer->outcome !== WhoShipsOutcome::AsBefore) {
                throw new NotAllowed($answer->everyReason() ?: [new Reason(key: 'nobody_you_named_may_carry_this_parcel')]);
            }
            $this->audit->record(
                action: 'shipping.parcel_given_by_hand', subject: ['type' => 'order', 'id' => $orderId],
                before: ['parcel' => $name, 'company' => $row?->decision['chosen']['account'] ?? null, 'by_hand' => $row?->choice !== null], after: ['parcel' => $name, 'company' => $choice?->account->key()],
            );

            return $this->kept->keep($orderId, $parcel, $answer);
        });
    }

    /**
     * The same question once more, in the transaction that claims the booking: leave may have been taken back since the order was placed. The shipment waits
     * where nobody may, where another company was chosen, and where the one that was chosen only rehearses or waits for a person.
     *
     * @return LeaveToBook|null null while the rules are off
     */
    public function beforeBooking(ProviderFulfillment $shipment, Order $order, ProviderIdentity $provider, ProviderConfig $config, bool $isByAPerson): ?LeaveToBook
    {
        if (!$this->isAsked()) {
            return null;
        }
        $units = $this->unitsOf($shipment, $provider);
        $rows = $this->kept->ofOrder((int) $order->id, isLocked: true);
        $whole = null;
        foreach ($this->parcels->of($order, $rows) as $parcel) {
            if (array_intersect(array_column($parcel->kept()['lines'], 'line'), array_keys($units)) !== []) {
                // Goods of two places in one shipment: nobody was ever asked about such a parcel.
                $whole = $whole === null ? $parcel : false;
            }
        }
        if (!$whole instanceof ParcelOfGoods) {
            return $this->heldWithout($shipment, $order, $rows);
        }
        $money = $this->money->ofShipment($order, $provider, $shipment, $config);
        $name = $this->nameFor($shipment, $whole, $units, $rows);
        $parcel = $this->parcels->part(
            whole: $whole, order: $order, units: $units, name: $name, cash: (string) $money->codAmount, currency: $money->currency,
            choice: $this->parcels->choiceOf($rows->get($name)) ?? $whole->asked->choice,
        );
        $answer = $this->decides->decide($parcel->asked);
        $row = $this->kept->keep((int) $order->id, $parcel, $answer, (int) $shipment->id);
        $account = StandingOfAccounts::named($config);

        return new LeaveToBook(decision: $row, hold: $this->holdOf($answer, $parcel, $account, $config, $isByAPerson), isGiven: $answer->isChosen());
    }

    public function noteBooked(LeaveToBook $leave): void
    {
        $this->kept->noteBooked($leave->decision);
    }

    /** @return array<int, int> units by order line */
    private function unitsOf(ProviderFulfillment $shipment, ProviderIdentity $provider): array
    {
        $lines = $this->desks->parcels($provider->code())?->linesOf($shipment);

        return $lines === null
            ? $shipment->loadMissing('items')->items->mapWithKeys(static fn (ProviderFulfillmentItem $item): array => [(int) $item->order_detail_id => (int) $item->quantity])->all()
            : collect($lines)->groupBy(static fn (LineOfAParcel $line): int => $line->orderLineId)->map(static fn (Collection $same): int => (int) $same->sum('units'))->all();
    }

    /** A shipment of the whole parcel is the parcel; one that took a part of it, or stands beside another one, is a parcel of its own. */
    private function nameFor(ProviderFulfillment $shipment, ParcelOfGoods $whole, array $units, Collection $rows): string
    {
        $row = $rows->get($whole->key);
        $isWhole = array_column($whole->kept()['lines'], 'units', 'line') == $units;
        $isFree = $row === null || $row->provider_fulfillment_id === null || $row->provider_fulfillment_id === (int) $shipment->id || ($row->booked_at !== null && !KeptDecisions::isBooked($row));

        return $isWhole && $isFree ? $whole->key : KeptDecisions::OF_A_SHIPMENT . $shipment->id;
    }

    /** @return array{0: string, 1: string}|null */
    private function holdOf(WhoShips $answer, ParcelOfGoods $parcel, AccountOfACompany $account, ProviderConfig $config, bool $isByAPerson): ?array
    {
        $say = static fn (Reason ...$reasons): array => [HoldReason::WHO_SHIPS, implode(' ', array_map(static fn (Reason $reason): string => $reason->text(), $reasons))];
        if ($answer->outcome === WhoShipsOutcome::AsBefore) {
            $reasons = $this->rules->whyForbidden($account, $parcel->asked) ?: ($this->standing->of($account)->stoodBefore ? [] : [new Reason('no_rule_gives_this_parcel_to_a_company')]);

            return $reasons === [] ? null : $say(...$reasons);
        }
        if (!$answer->isChosen()) {
            return $say(...$answer->everyReason());
        }
        $chosen = $answer->chosen;
        if (!$chosen->account->is($account) && !($chosen->preparedBy?->is($account) ?? false)) {
            return $say(new Reason('another_company_was_chosen_for_this_parcel', ['account' => $chosen->name]));
        }

        return match (true) {
            $config->bool('dry_run', true), $chosen->booking === HowItIsBooked::ByItself => null,
            $chosen->booking === HowItIsBooked::AfterApproval => $isByAPerson ? null : [HoldReason::AWAITING_APPROVAL, null],
            default => $say(new Reason('this_company_only_rehearses_for_this_parcel', ['account' => $chosen->name])),
        };
    }

    /** @param Collection<string, WhoShipsDecision> $rows */
    private function heldWithout(ProviderFulfillment $shipment, Order $order, Collection $rows): LeaveToBook
    {
        $reason = new Reason(key: 'the_goods_of_this_shipment_lie_in_different_places', repairKey: 'make_one_shipment_for_each_place');
        $row = $rows->firstWhere('provider_fulfillment_id', $shipment->id) ?? new WhoShipsDecision(['order_id' => $order->id]);

        return new LeaveToBook(decision: $row, hold: [HoldReason::WHO_SHIPS, $reason->text()], isGiven: false);
    }
}
