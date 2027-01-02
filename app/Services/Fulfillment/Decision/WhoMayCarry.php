<?php

namespace App\Services\Fulfillment\Decision;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\ParcelJob;
use App\Models\CarrierGoodsClearance;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Contracts\RefusesAParcel;
use App\Services\Fulfillment\Decision\Contracts\TellsPricesKeptHere;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\LineAsked;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Prices\ContractTariff;
use App\Services\Fulfillment\Decision\Prices\PriceLookedUp;
use App\Services\Fulfillment\Decision\Rules\BanOnAParcel;
use App\Services\Fulfillment\Decision\Rules\CompanyOfARule;
use App\Services\Fulfillment\Decision\Rules\OwnersRule;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\TransportClearance;
use App\Services\Fulfillment\ProviderRegistry;
use Illuminate\Support\Collection;
use WeakMap;

/** Looks at one company for one parcel and says everything that stands in its way, so that all of it can be repaired at once. It prefers nobody. */
final readonly class WhoMayCarry
{
    /** @var WeakMap<ParcelAsked, array{kinds: list<string>, clearances: Collection<int, CarrierGoodsClearance>}> read once for a parcel, however many companies are looked at */
    private WeakMap $goodsOfParcels;

    public function __construct(private ProviderRegistry $registry, private PlaceOfAParcel $places, private KeptDecisions $kept, private TransportClearance $clearance, private ContractTariff $tariff)
    {
        $this->goodsOfParcels = new WeakMap();
    }

    /**
     * @param array<string, StandingOfAnAccount> $standing of every account that is named, by its key
     * @param list<BanOnAParcel> $bans
     * @param OwnersRule|null $rule null for a person's choice and for a supplier that sends its own goods
     */
    public function look(CompanyOfARule $one, ParcelAsked $parcel, array $standing, array $bans, ?OwnersRule $rule): Candidate
    {
        $account = $standing[$one->account->key()];
        $isDelivery = $parcel->job === ParcelJob::Deliver;
        $isSupplied = $isDelivery && $parcel->suppliedByHolder;
        $preparesItself = $isDelivery && ($isSupplied || ($one->preparedBy === null && $account->describes?->service($one->service)?->preparesAndDelivers === true));
        $role = $isSupplied ? CarrierRole::Supply : $parcel->job->role((string) $parcel->from, (string) $parcel->to->country);
        $operation = $preparesItself ? CarrierOperation::OrderPreparing : $parcel->job->operation();
        $mode = $account->modeOf($operation, $one->service);
        $booking = HowItIsBooked::ofMode($mode);

        $reasons = [
            ...$account->whyItCannotBook(),
            ...$this->whyNotForTheService($account, $one->service),
            ...$account->whyNotInRole($role, $one->service),
            ...($booking === null ? [$this->reason('this_operation_is_closed_on_this_account', 'open_the_operation_for_the_account', $account, ['operation' => translate($operation->labelKey())])] : []),
            ...$this->whyNotOnTheRoad($account, $one->service, $parcel),
            ...($isDelivery ? $this->whyNotWithWhoHoldsTheGoods($one, $parcel, $account, $standing, $preparesItself) : []),
            ...$this->whyTheCompanyDoesNotTakeIt($account, $one->service, $parcel),
            ...$this->whyItsGoodsMayNotTravelSo($account, $one->service, $parcel),
            ...$this->whyBanned($one, $parcel, $bans),
            ...$this->whyItIsFull($one, $parcel, $account, $rule),
        ];

        return new Candidate(
            account: $one->account, role: $role, service: $one->service, booking: $booking?->stricterOf($one->booking), name: $account->name(),
            ruleId: $rule?->id, ruleTitle: $rule?->title, priority: $rule?->priority ?? 0, place: $one->place, isShownToCustomer: $one->isShownToCustomer,
            preparedBy: $one->preparedBy, preparedByService: $one->preparedByService, bookedWithPreparing: $preparesItself, reasons: $reasons,
        );
    }

    public function priceOf(Candidate $one, ParcelAsked $parcel): ?KeptPrice
    {
        return $this->lookUpPrice($one, $parcel)->price;
    }

    /**
     * What the company asks for it, out of what is kept here: an offer it gave for this parcel, and otherwise the contract the shop wrote down. An offer that
     * ran out is no price. Where somebody else prepares the goods, what that costs stands beside it.
     */
    public function lookUpPrice(Candidate $one, ParcelAsked $parcel): PriceLookedUp
    {
        $preparer = $one->preparedBy !== null && !$one->preparedBy->is($one->account) ? $one->preparedBy : null;
        $offer = $this->offerOf($one, $parcel);
        $found = $offer === null ? $this->tariff->ofCarrying($one->account, $one->service, $parcel, isPreparedByAnother: $preparer !== null) : PriceLookedUp::found($offer);

        return $preparer === null || $found->price === null || $parcel->job !== ParcelJob::Deliver
            ? $found
            : PriceLookedUp::found($found->price->with(preparing: $this->tariff->ofPreparing($preparer, $one->preparedByService, $parcel)->price));
    }

    private function offerOf(Candidate $one, ParcelAsked $parcel): ?KeptPrice
    {
        $connector = $this->registry->connector($one->account->provider);
        $price = $connector instanceof TellsPricesKeptHere ? $connector->priceOf($one->account, $one->service, $parcel) : null;

        return $price?->until?->isPast() ? null : $price;
    }

    /** @return list<Reason> */
    private function whyNotForTheService(StandingOfAnAccount $account, ?string $service): array
    {
        return $account->describes === null || $account->describes->knowsService($service)
            ? []
            : [$this->reason('this_company_has_no_such_service', 'choose_a_service_of_the_company', $account)];
    }

    /** @return list<Reason> */
    private function whyNotOnTheRoad(StandingOfAnAccount $account, ?string $service, ParcelAsked $parcel): array
    {
        $there = $account->road($parcel->from, $parcel->to->country, $service);
        $back = $account->road($parcel->to->country, $parcel->from, $service);
        $roads = match ($parcel->job) {
            ParcelJob::Deliver => [$there],
            ParcelJob::BringBack => [$back],
            ParcelJob::Exchange => $there->from === $there->to ? [$there] : [$there, $back],
        };
        $reasons = array_merge(...array_map(static fn ($road): array => $road->reasons, $roads));
        $place = $reasons === [] ? $this->places->whyNotThere($account, $service, $parcel) : null;
        if ($place !== null) {
            $reasons[] = $place;
        }
        if ($parcel->job === ParcelJob::BringBack || !$parcel->payment->collectsCash()) {
            return $reasons;
        }

        $isOverTheMost = $there->mostCash !== null && (float) $parcel->payment->cash > (float) $there->mostCash;
        $isAnotherCurrency = $there->cashCurrency !== null && $parcel->payment->cashCurrency !== $there->cashCurrency;

        return [
            ...$reasons,
            ...($there->isOpen ? $there->cashReasons : []),
            ...$account->whyNotInRole(CarrierRole::CashAtTheDoor, $service),
            ...($isOverTheMost ? [$this->reason('the_cash_is_more_than_this_account_collects', 'offer_another_way_to_pay', $account)] : []),
            ...($isAnotherCurrency ? [$this->reason('this_account_collects_another_currency', 'offer_another_way_to_pay', $account)] : []),
        ];
    }

    /**
     * Goods in a company's store leave it either by that company's own service, which then books once, or with the waybill of another where its documents say
     * that it takes one.
     *
     * @param array<string, StandingOfAnAccount> $standing
     * @return list<Reason>
     */
    private function whyNotWithWhoHoldsTheGoods(CompanyOfARule $one, ParcelAsked $parcel, StandingOfAnAccount $account, array $standing, bool $preparesItself): array
    {
        if ($parcel->suppliedByHolder) {
            return $one->account->is($parcel->heldBy) ? [] : [$this->reason('a_supplier_sends_its_own_goods', 'choose_the_supplier', $account)];
        }
        if ($one->preparedBy === null) {
            $isInItsStore = $one->account->is($parcel->heldBy);

            return match (true) {
                $preparesItself === $isInItsStore && ($isInItsStore || $parcel->heldBy === null) => [],
                $preparesItself => [$this->reason('the_goods_do_not_lie_with_this_account', 'choose_who_holds_the_goods', $account)],
                default => [$this->reason('the_goods_lie_with_a_company_and_nobody_says_who_prepares_them', 'say_in_the_rule_who_prepares', $account)],
            };
        }

        $prepares = $standing[$one->preparedBy->key()];
        $operation = CarrierOperation::OrderPreparing;

        return [
            ...($one->preparedBy->is($parcel->heldBy) ? [] : [$this->reason('the_goods_do_not_lie_with_this_account', 'choose_who_holds_the_goods', $prepares)]),
            ...$prepares->whyItCannotBook(),
            ...$this->whyNotForTheService($prepares, $one->preparedByService),
            ...$prepares->whyNotInRole(CarrierRole::Packing, $one->preparedByService),
            ...($prepares->describes?->service($one->preparedByService)?->takesAWaybillOfAnother === true ? [] : [$this->reason('nothing_says_that_goods_leave_this_store_with_another_company', 'ask_the_company_for_its_documents', $prepares)]),
            ...(HowItIsBooked::ofMode($prepares->modeOf($operation, $one->preparedByService)) === null
                ? [$this->reason('this_operation_is_closed_on_this_account', 'open_the_operation_for_the_account', $prepares, ['operation' => translate($operation->labelKey())])] : []),
        ];
    }

    /** @return list<Reason> */
    private function whyTheCompanyDoesNotTakeIt(StandingOfAnAccount $account, ?string $service, ParcelAsked $parcel): array
    {
        $connector = $this->registry->connector($account->account->provider);

        return $connector instanceof RefusesAParcel ? $connector->refusals($account->account, $service, $parcel) : [];
    }

    /** Perfume, sprays and liquids wait for a clearance before they are booked, so a company without one is not chosen for them. @return list<Reason> */
    private function whyItsGoodsMayNotTravelSo(StandingOfAnAccount $account, ?string $service, ParcelAsked $parcel): array
    {
        if ($account->config === null || !ParcelsOfOwnGoods::isFor($account->account->provider)) {
            return [];
        }
        $goods = $this->goodsOfParcels[$parcel] ??= $this->goodsOf($parcel);
        $road = $parcel->from === null || $parcel->to->country === null ? '' : $parcel->from . ':' . $parcel->to->country;
        $missing = TransportClearance::missingAmong(clearances: $goods['clearances'], kinds: $goods['kinds'], provider: $account->account->provider, accountKey: CarrierDesks::keyOf($account->config), service: (string) $service, road: $road);

        return $missing === [] ? [] : [$this->reason('nothing_says_that_this_company_takes_these_goods', 'write_down_its_clearance', $account, [
            'kinds' => implode(', ', array_map(static fn (string $kind): string => translate('goods_kind_' . $kind), $missing)),
        ])];
    }

    /** @return array{kinds: list<string>, clearances: Collection<int, CarrierGoodsClearance>} */
    private function goodsOf(ParcelAsked $parcel): array
    {
        $categories = array_values(array_unique(array_merge([], ...array_map(static fn (LineAsked $line): array => $line->categoryIds ?? [], $parcel->lines))));
        $kinds = TransportClearance::kindsOf($categories);
        $kinds = $kinds === [] || !CarrierParcelSchema::ready() ? [] : $kinds;

        return ['kinds' => $kinds, 'clearances' => $this->clearance->ofTheseKinds($kinds)];
    }

    /** @param list<BanOnAParcel> $bans @return list<Reason> */
    private function whyBanned(CompanyOfARule $one, ParcelAsked $parcel, array $bans): array
    {
        $speaking = array_filter($bans, static fn (BanOnAParcel $ban): bool => ($ban->isOn($one->account) || ($one->preparedBy !== null && $ban->isOn($one->preparedBy))) && !$ban->isPassedBy($parcel->choice));

        return array_values(array_map(static fn (BanOnAParcel $ban): Reason => $ban->reason(), $speaking));
    }

    /** @return list<Reason> */
    private function whyItIsFull(CompanyOfARule $one, ParcelAsked $parcel, StandingOfAnAccount $account, ?OwnersRule $rule): array
    {
        return $rule === null || $one->mostADay === null || $this->kept->givenToday($one->account, $rule->id, $parcel) < $one->mostADay
            ? []
            : [$this->reason('this_account_has_its_most_parcels_for_today', 'raise_the_most_of_the_day_or_wait', $account)];
    }

    /** @param array<string, string> $with */
    private function reason(string $key, string $repair, StandingOfAnAccount $account, array $with = []): Reason
    {
        return new Reason(key: $key, with: ['account' => $account->name()] + $with, repairKey: $repair);
    }
}
