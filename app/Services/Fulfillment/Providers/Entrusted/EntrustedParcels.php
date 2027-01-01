<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\EntrustedParcel;
use App\Models\EntrustedParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\Providers\Flextock\FlextockWarehouse;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Providers\Oto\OtoOrderGuard;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Storefront\HomeCountry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes a parcel for a company and hands it to the shipping engine, which takes it there when somebody, or the account, lets it. Making one here sends
 * nothing. A parcel that was booked by other means is followed: it is looked up at the company and never booked.
 */
class EntrustedParcels
{
    private const LENGTH_OF_A_MARK = 6;

    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly OtoOrderGuard $guard,
        private readonly EntrustedUnits $units,
        private readonly EntrustedMoney $money,
        private readonly EntrustedGoods $goods,
        private readonly OrderEligibility $eligibility,
        private readonly FulfillmentRouter $router,
        private readonly ShipmentTracker $tracker,
    ) {
    }

    /**
     * What the parcel would be. Nothing is written and nothing is sent.
     *
     * @return array{account: ProviderConfig, lines: Collection, units: array<int, int>, skus: array<int, string|null>, money: MoneyAssessment, destination: EntrustedDestination, weight: float|null, chargeable: float|null}
     * @throws EntrustedRefusal
     */
    public function plan(EntrustedParcelRequest $request): array
    {
        $account = $this->companies->opened($request->accountId, $request->service, $request->service->books());
        $contents = $this->contentsOf($request->order, $account, $request->units);
        $this->companies->mustBook($account, to: DestinationCountry::deliveryOf($request->order->id) ?? $account->country, cash: $contents['money']->codAmount);
        $door = EntrustedAddress::of($request->order, $account->country)->missing();
        if ($door !== null) {
            throw EntrustedRefusal::because($door);
        }
        $destination = $this->companies->places($account)->destinationOf($account, OtoOrderBody::addressOf($request->order), $request->placeIdentity)
            ?? throw EntrustedRefusal::because('entrusted_place_is_not_known');
        $weight = $request->weightKg ?? self::weightOf($contents['lines'], $contents['units']);

        return ['account' => $account, 'destination' => $destination, 'weight' => $weight, 'skus' => $this->skusOf($request->order, $account, $contents['lines'], $contents['units']),
            'chargeable' => EntrustedWeight::chargeable($account, $weight, $request->lengthCm, $request->widthCm, $request->heightCm)] + $contents;
    }

    /** @throws EntrustedRefusal where nothing was made */
    public function make(EntrustedParcelRequest $request): ProviderFulfillment
    {
        $plan = $this->plan($request);

        return DB::transaction(function () use ($request, $plan): ProviderFulfillment {
            $order = Order::whereKey($request->order->id)->lockForUpdate()->firstOrFail();
            $shipment = $this->write($order, $plan, $request->madeBy, [
                'leaves_from' => $request->leavesFrom, 'place_identity' => $plan['destination']->identity, 'place_fields' => $plan['destination']->fields, 'size_word' => $request->sizeWord,
                'weight_kg' => $plan['weight'], 'length_cm' => $request->lengthCm, 'width_cm' => $request->widthCm, 'height_cm' => $request->heightCm, 'chargeable_kg' => $plan['chargeable'],
                'may_be_opened' => $request->mayBeOpened, 'courier_note' => $request->note === null ? null : mb_substr(trim($request->note), 0, 255),
                'own_courier_code' => $request->ownCourierCode, 'own_waybill' => $request->ownWaybill,
            ]);
            $refusal = $this->companies->desk($plan['account'])->refusal($shipment, EntrustedParcel::ofShipment($shipment->id), $order, $plan['account']);
            if ($refusal !== null) {
                throw EntrustedRefusal::because($refusal);
            }

            return $shipment;
        });
    }

    /**
     * A parcel somebody booked in the company's own panel. Its number is asked for there first, and a number the company does not know makes nothing here.
     *
     * @param array<int, int> $units
     * @throws EntrustedRefusal
     */
    public function follow(Order $order, int $accountId, EntrustedService $service, string $number, array $units = [], ?int $madeBy = null): ProviderFulfillment
    {
        $account = $this->companies->opened($accountId, $service, CarrierOperation::Track);
        $contents = $this->contentsOf($order, $account, $units);
        $number = trim($number);
        $desk = $this->companies->desk($account);
        $isOurs = $desk->knowsOurNumber();
        if ($number === '' || EntrustedParcel::where('carrier_account_id', $accountId)->where($isOurs ? 'our_number' : 'remote_id', $number)->exists()) {
            throw EntrustedRefusal::because('entrusted_number_is_followed_already', $number);
        }
        $seen = $desk->look(new EntrustedParcel(['our_number' => $isOurs ? $number : '', 'remote_id' => $isOurs ? null : $number]), $account);
        if (!$seen->isFound()) {
            throw EntrustedRefusal::because('entrusted_company_does_not_know_the_number', $seen->message ?? $number);
        }

        $shipment = DB::transaction(function () use ($order, $account, $contents, $madeBy, $number, $isOurs): ProviderFulfillment {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            return $this->write($order, ['account' => $account, 'skus' => $this->skusOf($order, $account, $contents['lines'], $contents['units'], mayBeUnknown: true)] + $contents, $madeBy, [
                'state' => EntrustedParcel::MADE, 'place_fields' => [],
            ] + ($isOurs ? ['our_number' => $number] : ['remote_id' => $number]));
        });
        $this->tracker->recordAcceptance($shipment->id, SubmissionResult::accepted(
            providerReference: EntrustedParcel::ofShipment($shipment->id)->our_number,
            providerInternalId: $seen->facts->remoteId,
            trackingNumber: $seen->facts->trackingNumber,
        ));

        return $shipment->refresh();
    }

    /** The code Flextock gave an order, which its answer does not tell. It is asked for there before it is believed. @throws EntrustedRefusal */
    public function learnCode(int $fulfillmentId, string $code): void
    {
        $parcel = EntrustedParcel::ofShipment($fulfillmentId) ?? throw EntrustedRefusal::because('entrusted_parcel_was_not_planned');
        $account = $this->companies->accountOrRefuse($parcel->carrier_account_id, $parcel->service);
        $desk = $this->companies->desk($account);
        $code = trim($code);
        if (!$desk instanceof FlextockWarehouse || $parcel->state !== EntrustedParcel::MADE) {
            throw EntrustedRefusal::because('entrusted_waits_for_the_company');
        }
        if (EntrustedParcel::where('carrier_account_id', $account->accountId)->where('remote_code', $code)->whereKeyNot($parcel->id)->exists() || !$desk->isTheCodeOf($code, $parcel, $account)) {
            throw EntrustedRefusal::because('entrusted_company_does_not_know_the_number', $code);
        }
        $parcel->update(['remote_code' => $code]);
    }

    /** @param array<int, int> $wanted @return array{lines: Collection, units: array<int, int>, money: MoneyAssessment} @throws EntrustedRefusal */
    private function contentsOf(Order $order, ProviderConfig $account, array $wanted): array
    {
        if (!FulfillmentSchema::shipmentsNameTheirAccount()) {
            throw EntrustedRefusal::because('hold_provider_not_ready');
        }
        // An account is of one country. The shop of another one has an account of its own, or none.
        $market = DestinationCountry::ofOrder($order->id) ?? HomeCountry::code();
        if ($market !== $account->country || (DestinationCountry::deliveryOf($order->id) ?? $market) !== $account->country) {
            throw EntrustedRefusal::because('entrusted_account_is_of_another_country');
        }
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            throw EntrustedRefusal::because($refusal);
        }
        if (!$this->eligibility->isEligible($order, $account)) {
            throw EntrustedRefusal::because('entrusted_order_is_not_ready');
        }
        $lines = $this->units->linesOf($order);
        $units = self::unitsOf($lines, $wanted);
        $money = $this->money->ofPlan($order, $lines, $units, $account);
        if ($money->blockedReason !== null) {
            throw EntrustedRefusal::because($money->blockedReason);
        }
        if ($money->currency !== $account->string('currency')) {
            throw EntrustedRefusal::because('entrusted_currency_is_another');
        }

        return ['lines' => $lines, 'units' => $units, 'money' => $money];
    }

    /** @param array<string, mixed> $plan @param array<string, mixed> $facts */
    private function write(Order $order, array $plan, ?int $madeBy, array $facts): ProviderFulfillment
    {
        $account = $plan['account'];
        $lines = $this->units->linesOf($order);
        $money = $this->money->ofPlan($order, $lines, self::unitsOf($lines, $plan['units']), $account);
        if ($this->guard->refusal($order) !== null || $money->columns() !== $plan['money']->columns()) {
            throw EntrustedRefusal::because('entrusted_order_changed_meanwhile');
        }

        $taken = $this->units->inParcels((int) $order->id)->groupBy('order_detail_id');
        $shipment = $this->router->parcelOfOwnGoods(
            order: $order,
            provider: $account->provider,
            account: $account,
            contents: json_encode([$account->string('public_key'), $plan['units'], $facts['leaves_from'] ?? null], JSON_THROW_ON_ERROR),
            madeBy: $madeBy,
        );
        $shipment->forceFill($money->columns())->save();
        EntrustedParcel::create($facts + [
            'provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'carrier_account_id' => $account->accountId, 'service' => $account->string('service'), 'made_by' => $madeBy,
            // Seven shops count their orders each from one, and two of them may share an account: the mark keeps their numbers apart.
            'our_number' => $shipment->reference . '-' . substr(hash('sha256', $account->string('public_key') . '|' . config('app.url') . '|' . $shipment->idempotency_key), 0, self::LENGTH_OF_A_MARK),
        ]);
        foreach ($plan['units'] as $lineId => $quantity) {
            $line = $lines[$lineId];
            EntrustedParcelUnit::create([
                'provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'order_detail_id' => $lineId, 'product_id' => $line->product_id, 'quantity' => $quantity,
                'sku' => $line->sku, 'company_sku' => $plan['skus'][$lineId] ?? null, 'title' => $line->title,
                'line_total' => MoneyOfOwnGoods::worthOfUnits($line, $quantity, (float) ($taken[$lineId] ?? collect())->sum('line_total'), $money->decimals),
            ]);
        }

        return $shipment;
    }

    /** @param array<int, int> $wanted @return array<int, int> @throws EntrustedRefusal */
    private static function unitsOf(Collection $lines, array $wanted): array
    {
        $units = array_filter($wanted === [] ? $lines->pluck('left', 'id')->all() : array_map(intval(...), $wanted), static fn (int $quantity): bool => $quantity !== 0);
        foreach ($units as $lineId => $quantity) {
            if (!$lines->has($lineId) || $quantity < 0 || $quantity > $lines[$lineId]->left) {
                throw EntrustedRefusal::because('entrusted_units_are_not_free', $lines[$lineId]->title ?? '#' . $lineId);
            }
        }
        ksort($units);

        return $units === [] ? throw EntrustedRefusal::because('entrusted_nothing_left_to_send') : $units;
    }

    /** @param array<int, int> $units @return array<int, string|null> by order line; none for a courier, who carries a parcel and not SKUs @throws EntrustedRefusal */
    private function skusOf(Order $order, ProviderConfig $account, Collection $lines, array $units, bool $mayBeUnknown = false): array
    {
        if (EntrustedCompanies::serviceOf($account) !== EntrustedService::Fulfilment) {
            return [];
        }
        $variants = DB::table('order_details')->where('order_id', $order->id)->pluck('variant', 'id');
        $skus = [];
        foreach (array_keys($units) as $lineId) {
            $skus[$lineId] = $this->goods->skuOf((int) $account->accountId, $lines[$lineId]->product_id, $variants[$lineId] ?? '');
            if ($skus[$lineId] === null && !$mayBeUnknown) {
                throw EntrustedRefusal::because('hold_mapping_missing', $lines[$lineId]->title);
            }
        }

        return $skus;
    }

    /** @param array<int, int> $units */
    private static function weightOf(Collection $lines, array $units): ?float
    {
        $grams = 0;
        foreach ($units as $lineId => $quantity) {
            if (($lines[$lineId]->weight_grams ?? 0) <= 0) {
                return null;
            }
            $grams += $lines[$lineId]->weight_grams * $quantity;
        }

        return round($grams / 1000, 3);
    }
}
