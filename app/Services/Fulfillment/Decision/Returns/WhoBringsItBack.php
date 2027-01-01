<?php

namespace App\Services\Fulfillment\Decision\Returns;

use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsReturn;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\PaymentAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\ParcelsOfAnOrder;
use App\Services\Fulfillment\Decision\Parcels\UnitsOfAShipment;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Who brings goods of a shipment back, or exchanges them. The owner's rules for returns and exchanges are asked first. Where none speaks, whoever brought the
 * parcel takes it back, and where that account may not, it waits for a person with the reason.
 *
 * It decides and keeps the answer. It asks no company and makes no parcel.
 */
final class WhoBringsItBack
{
    private const TABLE = 'who_ships_returns';

    public function __construct(
        private readonly DecidesWhoShips $decides,
        private readonly ParcelsOfAnOrder $parcels,
        private readonly KeptDecisions $kept,
        private readonly ShipmentAccounts $accounts,
        private readonly StandingOfAccounts $standing,
        private readonly TablesOfTheShop $tables,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isAsked(): bool
    {
        return OwnersRules::areOn() && $this->tables->has(self::TABLE);
    }

    /**
     * @param string $reference the one ask this is: asked twice, it is one decision
     * @param array<int, int> $units by order line; empty for all that is in the shipment
     * @param string|null $broughtByService the service it went out with, where whoever asks knows it better than the kept decision
     * @param bool $isByAPerson a person stands before the page and approves by asking
     * @return WayBack|null null while the rules are off: then everything goes as it went
     */
    public function ask(ProviderFulfillment $shipment, ParcelJob $job, string $reference, array $units = [], ?string $broughtByService = null, bool $isByAPerson = false): ?WayBack
    {
        return $this->isAsked() ? $this->decide($shipment, $job, $reference, $units, $broughtByService, $isByAPerson, changes: null) : null;
    }

    /**
     * A person names the company for this one return. What its contract does not cover, and what the owner forbids, stays refused, and nothing is changed.
     *
     * @param array<int, int> $units
     * @param string|null $why in the words of whoever chose; kept where {@see keepsWhy()}
     * @throws NotAllowed with every reason
     */
    public function choose(ProviderFulfillment $shipment, ParcelJob $job, string $reference, ManualChoice $choice, array $units = [], ?string $why = null): WayBack
    {
        if (!$this->isAsked()) {
            throw new NotAllowed([new Reason(key: 'who_ships_for_whom_is_switched_off', repairKey: 'switch_it_on_first')]);
        }

        return $this->decide($shipment, $job, $reference, $units, broughtByService: null, isByAPerson: true, changes: $choice, why: $why);
    }

    /** Takes back what a person chose for a return nobody was asked for yet. The next ask follows the rules again. @throws NotAllowed */
    public function leaveToTheRules(ProviderFulfillment $shipment, string $reference): void
    {
        DB::transaction(function () use ($shipment, $reference): void {
            Order::query()->whereKey($shipment->order_id)->lockForUpdate()->firstOrFail();
            $row = $this->rowOf($shipment, $reference)->lockForUpdate()->first();
            if ($row?->choice === null) {
                return;
            }
            if ($row->asked_at !== null) {
                throw self::staysWithItsCompany();
            }
            $chosen = $row->choice['account'];
            $row->forceFill(['choice' => null, 'chosen_by' => null] + ($row->choice_why === null ? [] : ['choice_why' => null]))->save();
            $this->audit->record(
                action: 'shipping.return_left_to_the_rules', subject: ['type' => 'order', 'id' => $shipment->order_id],
                before: ['shipment' => $shipment->id, 'company' => $chosen], after: ['shipment' => $shipment->id, 'company' => null],
            );
        });
    }

    /** What a person chose for this return and nobody was asked for yet. */
    public function chosenByHand(ProviderFulfillment $shipment, string $reference): ?WhoShipsReturn
    {
        return $this->rowOf($shipment, $reference)->whereNotNull('choice')->whereNull('asked_at')->first();
    }

    public function keepsWhy(): bool
    {
        return $this->isAsked() && Schema::hasColumn(self::TABLE, 'choice_why');
    }

    /** From here on the decision stays. Called where the ask is written down, before the company hears of it. */
    public function noteAsked(WayBack $way): void
    {
        $way->row->forceFill(['asked_at' => now()])->save();
    }

    /** @param array<int, int> $units */
    private function decide(ProviderFulfillment $shipment, ParcelJob $job, string $reference, array $units, ?string $broughtByService, bool $isByAPerson, ?ManualChoice $changes, ?string $why = null): WayBack
    {
        if ($job === ParcelJob::Deliver) {
            throw new LogicException('Who delivers a parcel is asked of WhoShipsAnOrder.');
        }

        return DB::transaction(function () use ($shipment, $job, $reference, $units, $broughtByService, $isByAPerson, $changes, $why): WayBack {
            $order = Order::query()->whereKey($shipment->order_id)->lockForUpdate()->firstOrFail();
            $row = $this->rowOf($shipment, $reference)->lockForUpdate()->first();
            $broughtBy = $this->whoBrought($shipment);
            if ($row?->asked_at !== null) {
                if ($changes !== null) {
                    throw self::staysWithItsCompany();
                }

                return $this->wayBack($row, WhoShips::fromArray($row->decision), $broughtBy, $isByAPerson);
            }

            $units = $units === [] ? ($row?->units ?? UnitsOfAShipment::of($shipment)) : array_map(intval(...), $units);
            $choice = $changes ?? ($row?->choice === null ? null : ManualChoice::fromArray($row->choice));
            $parcel = $this->parcelOf($shipment, $order, $units, $job, $broughtBy, $broughtByService, $choice);
            $answer = $parcel === null
                ? new WhoShips(outcome: WhoShipsOutcome::NobodyMay, reasons: [new Reason(key: 'nobody_says_which_goods_are_in_this_shipment', repairKey: 'choose_the_goods_that_come_back')])
                : $this->decides->decide($parcel);
            if ($changes !== null && $answer->outcome !== WhoShipsOutcome::AsBefore && !($answer->isChosen() && $answer->chosen->account->is($changes->account))) {
                throw new NotAllowed($answer->everyReason() ?: [new Reason(key: 'nobody_you_named_may_carry_this_parcel')]);
            }

            $row ??= new WhoShipsReturn(['order_id' => $order->id, 'provider_fulfillment_id' => $shipment->id, 'reference' => $reference]);
            $before = $row->provider === null ? null : $row->provider . ':' . $row->account_id;
            $row->forceFill([
                'job' => $job, 'outcome' => $answer->outcome, 'provider' => $answer->chosen?->account->provider, 'account_id' => $answer->chosen?->account->id, 'service' => $answer->chosen?->service,
                'rule_id' => $answer->chosen?->ruleId, 'version' => $answer->version, 'decision' => $answer->toArray(), 'units' => $units,
                'choice' => $choice?->toArray(), 'chosen_by' => $choice?->by, 'decided_at' => now(),
            ] + ($why === null ? [] : ['choice_why' => $why]))->save();
            if ($changes !== null) {
                $this->audit->record(
                    action: 'shipping.return_given_by_hand', subject: ['type' => 'order', 'id' => $order->id],
                    before: ['shipment' => $shipment->id, 'company' => $before], after: ['shipment' => $shipment->id, 'company' => $changes->account->key(), 'why' => $why],
                );
            }

            return $this->wayBack($row, $answer, $broughtBy, $isByAPerson);
        });
    }

    private function rowOf(ProviderFulfillment $shipment, string $reference): Builder
    {
        return WhoShipsReturn::query()->where('provider_fulfillment_id', $shipment->id)->where('reference', $reference);
    }

    private static function staysWithItsCompany(): NotAllowed
    {
        return new NotAllowed([new Reason(key: 'this_return_was_asked_for_and_stays_with_its_company', repairKey: 'cancel_the_return_first')]);
    }

    /** The goods as they went out: from the place they left to the customer. Goods of several places keep their country only where it is one. @param array<int, int> $units */
    private function parcelOf(ProviderFulfillment $shipment, Order $order, array $units, ParcelJob $job, AccountOfACompany $broughtBy, ?string $service, ?ManualChoice $choice): ?ParcelAsked
    {
        $asked = [];
        foreach ($this->parcels->of($order, $this->kept->ofOrder((int) $order->id)) as $parcel) {
            if (array_intersect(array_column($parcel->kept()['lines'], 'line'), array_keys($units)) !== []) {
                $asked[] = $this->parcels->part(whole: $parcel, order: $order, units: $units, name: $parcel->key, cash: '0', currency: '', choice: $choice)->asked;
            }
        }
        if ($asked === []) {
            return null;
        }
        $countries = array_unique(array_map(static fn (ParcelAsked $one): ?string => $one->from, $asked), SORT_REGULAR);
        $kept = $this->kept->ofShipment((int) $shipment->id);
        $changes = [
            'job' => $job, 'payment' => new PaymentAsked(how: HowItIsPaid::Paid), 'customerPays' => null, 'broughtBy' => $broughtBy, 'reference' => null,
            'broughtByService' => $service ?? ($kept?->provider === $broughtBy->provider && $kept->account_id === $broughtBy->id ? $kept->service : null),
        ];
        if (count($asked) > 1) {
            $changes += [
                'from' => count($countries) === 1 ? $countries[0] : null, 'warehouseId' => null, 'heldBy' => null, 'suppliedByHolder' => false,
                'lines' => array_merge(...array_map(static fn (ParcelAsked $one): array => $one->lines, $asked)),
            ];
        }

        return new ParcelAsked(...$changes + get_object_vars($asked[0]));
    }

    private function whoBrought(ProviderFulfillment $shipment): AccountOfACompany
    {
        $account = $this->accounts->settingsOf($shipment);

        return $account === null ? new AccountOfACompany($shipment->provider, (int) $shipment->accountId()) : StandingOfAccounts::named($account);
    }

    private function wayBack(WhoShipsReturn $row, WhoShips $answer, AccountOfACompany $broughtBy, bool $isByAPerson): WayBack
    {
        $account = $answer->chosen?->account ?? $broughtBy;

        return new WayBack(
            row: $row, answer: $answer, account: $account, service: $answer->chosen?->service, isByWhoBroughtIt: $account->is($broughtBy),
            waitsFor: match (true) {
                $answer->outcome === WhoShipsOutcome::AsBefore => [],
                !$answer->isChosen() => $answer->everyReason(),
                $answer->chosen->booking === HowItIsBooked::ByItself, $answer->chosen->booking === HowItIsBooked::AfterApproval && $isByAPerson => [],
                $answer->chosen->booking === HowItIsBooked::AfterApproval => [new Reason(key: 'this_company_is_asked_after_a_person_approved', with: ['account' => $answer->chosen->name], repairKey: 'approve_the_return')],
                default => [new Reason(key: 'this_company_only_rehearses_for_this_parcel', with: ['account' => $answer->chosen->name], repairKey: 'open_the_operation_for_the_account')],
            },
        );
    }
}
