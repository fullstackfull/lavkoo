<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsReturn;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Contracts\SaysWhatAStepNeeds;
use App\Services\Fulfillment\Contracts\TakesStepsOfAParcel;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Returns\WayBack;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\ShipmentAccounts;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Asks a company for what comes after the booking, one thing at a time and each of them once.
 *
 * The ask is written down before the company hears of it. An answer that never came leaves it "not known", and nobody asks for the same again until a person
 * has looked at the company's own page. None of these steps moves the status of the parcel: only what the company tells of the parcel does.
 */
class StepsOfAParcel
{
    public const SWITCH = 'asks_steps';

    private const ON_THE_WAY_OUT = [FulfillmentStatus::Submitted, FulfillmentStatus::Processing, FulfillmentStatus::NeedsAttention];

    private const WITH_THE_CUSTOMER = [FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered];

    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly ShipmentAccounts $accounts,
        private readonly UnitsOfAnOrder $units,
        private readonly GoodsComingBack $back,
        private readonly MoneyOfOwnGoods $money,
        private readonly WhoGoesForIt $whoGoes,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param string $form the one form this was sent with: sent twice, it is one ask
     * @param array<int, int> $units by order line, for what comes back; empty for all that is still out
     * @param string|null $reason one of {@see SaysWhatAStepNeeds::reasonsFor()}, where the company wants one
     * @param float $cash what the customer pays at the door, for a step that collects it and for no other
     *
     * @throws NotDone
     */
    public function ask(ProviderFulfillment $parcel, StepOfAParcel $kind, string $form, array $units = [], ?CarbonInterface $wantedOn = null, ?string $note = null, ?int $by = null, ?string $reason = null, float $cash = 0.0): CarrierParcelStep
    {
        $adapter = $this->whoTakes($parcel, $kind) ?? throw new NotDone(translate('this_company_takes_this_step_on_its_own_page'));
        if ($adapter instanceof SaysWhatAStepNeeds) {
            $adapter->mustBeAbleToTake($parcel, $kind);
        }
        $reasons = $this->reasonsFor($parcel, $kind);
        if ($reasons !== [] && !in_array($reason, $reasons, true)) {
            throw new NotDone(translate('entrusted_reason_is_missing'));
        }
        $way = $this->wayBack($parcel, $kind, $form, $units, $by);
        [$step, $isNew] = $this->write($parcel, $kind, $form, $units, StateOfAnAsk::Unknown, ['wanted_on' => $wantedOn, 'note' => $note, 'asked_by' => $by, 'reason' => $reason, 'cash' => $cash], $way);
        if (!$isNew) {
            return $step;
        }

        try {
            $answer = $adapter->take($parcel, $step);
        } catch (Throwable $silence) {
            report($silence);
            $answer = DeskAnswer::unknown(null);
        }
        $this->finish($step, $answer->state, $answer->reference, $answer->message, $by);

        return $step->refresh();
    }

    /** Whether the company can be asked for it from here. Where not, it is arranged on its own page and written down. */
    public function isTakenHere(ProviderFulfillment $parcel, StepOfAParcel $kind): bool
    {
        return $this->whoTakes($parcel, $kind) !== null;
    }

    /** @return list<string> the company's own words, of which one has to be named; empty where it asks for none */
    public function reasonsFor(ProviderFulfillment $parcel, StepOfAParcel $kind): array
    {
        $adapter = $this->whoTakes($parcel, $kind);

        return $adapter instanceof SaysWhatAStepNeeds ? $adapter->reasonsFor($parcel, $kind) : [];
    }

    private function whoTakes(ProviderFulfillment $parcel, StepOfAParcel $kind): ?TakesStepsOfAParcel
    {
        $adapter = $this->accounts->adapterFor($parcel);

        return $adapter instanceof TakesStepsOfAParcel && in_array($kind, $adapter->stepsItTakes(), true) ? $adapter : null;
    }

    /**
     * A person names who brings the goods of this parcel back next, or leaves it to the owner's rules again. It is kept and nobody is asked.
     *
     * @throws NotDone
     */
    public function chooseWhoGoes(ProviderFulfillment $parcel, StepOfAParcel $kind, ?ManualChoice $choice, string $why): void
    {
        $this->desks->mustBeOn($parcel->provider, CarrierDesks::accountKeyOf($parcel), self::SWITCH);
        $this->mustBePossible($parcel, $kind);
        $this->whoGoes->choose(shipment: $parcel, job: ParcelJob::from($kind->value), nth: self::nextOf($parcel), units: $this->unitsOf($parcel, []), choice: $choice, why: $why);
    }

    /** Who was named by hand for the next time; null where nobody was. */
    public function whoWasChosen(ProviderFulfillment $parcel, StepOfAParcel $kind): ?WhoShipsReturn
    {
        return $this->whoGoes->chosenByHand($parcel, ParcelJob::from($kind->value), self::nextOf($parcel));
    }

    /** Somebody arranged the step on the company's own page and writes down the number it has there. */
    public function writeDown(ProviderFulfillment $parcel, StepOfAParcel $kind, string $form, string $numberThere, array $units = [], ?CarbonInterface $wantedOn = null, ?string $note = null, ?int $by = null, float $cash = 0.0): CarrierParcelStep
    {
        [$step, $isNew] = $this->write($parcel, $kind, $form, $units, StateOfAnAsk::Unknown, ['wanted_on' => $wantedOn, 'note' => $note, 'asked_by' => $by, 'by_hand' => true, 'cash' => $cash]);
        $isNew && $this->finish($step, StateOfAnAsk::Done, $numberThere, null, $by);

        return $step->refresh();
    }

    /**
     * For a desk of the company that asks for one thing for many parcels at once, such as a visit of the courier: the same step, by the same rules, written
     * before the company hears of it.
     *
     * @throws NotDone
     */
    public function open(ProviderFulfillment $parcel, StepOfAParcel $kind, string $form, ?CarbonInterface $wantedOn = null, ?int $by = null): CarrierParcelStep
    {
        return $this->write($parcel, $kind, $form, [], StateOfAnAsk::Unknown, ['wanted_on' => $wantedOn, 'asked_by' => $by])[0];
    }

    /** What the company itself told later of an ask whose answer was lost. */
    public function learned(CarrierParcelStep $step, DeskAnswer $answer): bool
    {
        return $this->finish($step, $answer->state, $answer->reference, $answer->message, null);
    }

    /** The pickup that stands for a parcel, asked or arranged; one that was refused or called off stands no more. */
    public static function pickupOf(int $shipmentId): ?CarrierParcelStep
    {
        return CarrierParcelStep::where('provider_fulfillment_id', $shipmentId)->where('kind', StepOfAParcel::Pickup->value)->where('state', '!=', StateOfAnAsk::Refused->value)->latest('id')->first();
    }

    /** The company took back what was arranged: a visit, or the way for goods nobody has collected yet. Another one may be asked for. */
    public function calledOff(CarrierParcelStep $step, string $because): void
    {
        DB::transaction(function () use ($step, $because): void {
            if ($step->kind->bringsGoodsBack() && !$this->back->noLonger($step, $because)) {
                return;
            }
            $step->fill(['state' => StateOfAnAsk::Refused, 'open_key' => null, 'answer' => mb_substr($because, 0, 500)])->save();
            $this->audit->record(action: 'carrier_parcel.step', subject: $step, after: $step->only(['provider_fulfillment_id', 'kind', 'state', 'answer']));
        });
    }

    /** What became of an ask whose answer was lost, as a person saw it at the company. */
    public function settle(CarrierParcelStep $step, bool $wasDone, ?string $numberThere, string $whatWasChecked, ?int $by): void
    {
        $this->finish($step, $wasDone ? StateOfAnAsk::Done : StateOfAnAsk::Refused, $numberThere, $whatWasChecked, $by)
            || throw new NotDone(translate('this_is_settled_already'));
    }

    /**
     * What the company says happened: a try that failed, the proof of a delivery, or goods it is bringing back. Told twice, it is written once.
     *
     * @param array<int, int> $units by order line, for goods that come back
     */
    public function told(ProviderFulfillment $parcel, StepOfAParcel $kind, string $numberThere, ?CarbonInterface $happenedAt, ?string $note = null, array $units = []): CarrierParcelStep
    {
        $reference = self::referenceOf($parcel, $kind, 'told:' . $numberThere);
        $known = CarrierParcelStep::where('reference', $reference)->first();
        if ($known !== null) {
            return $known;
        }

        return DB::transaction(function () use ($parcel, $kind, $numberThere, $happenedAt, $note, $units, $reference): CarrierParcelStep {
            $parcel = ProviderFulfillment::whereKey($parcel->id)->lockForUpdate()->firstOrFail();
            $known = CarrierParcelStep::where('reference', $reference)->first();
            if ($known !== null) {
                return $known;
            }
            $step = CarrierParcelStep::create([
                'provider_fulfillment_id' => $parcel->id, 'order_id' => $parcel->order_id, 'kind' => $kind, 'reference' => $reference, 'state' => StateOfAnAsk::Done, 'external_key' => $numberThere,
                'units' => $kind->bringsGoodsBack() ? $this->unitsOf($parcel, $units) : null, 'note' => $note === null ? null : mb_substr($note, 0, 500), 'happened_at' => $happenedAt ?? now(), 'settled_at' => now(),
            ]);
            $kind->bringsGoodsBack() && $this->back->expect($step);

            return $step;
        });
    }

    /** @return Collection<int, object{left: int, title: string}> what of the parcel is still with the customer, by order line */
    public function stillOut(ProviderFulfillment $parcel): Collection
    {
        $back = CarrierParcelStep::where('provider_fulfillment_id', $parcel->id)->whereIn('kind', [StepOfAParcel::BringBack->value, StepOfAParcel::Exchange->value])
            ->where('state', '!=', StateOfAnAsk::Refused->value)->get()->pluck('units');

        return $this->units->of($parcel)->mapWithKeys(static fn (object $unit): array => [(int) $unit->order_detail_id => (object) [
            'left' => $unit->quantity - $back->sum(static fn (?array $units): int => (int) ($units[$unit->order_detail_id] ?? 0)), 'title' => $unit->title,
        ]])->filter(static fn (object $line): bool => $line->left > 0);
    }

    /**
     * @param array<string, mixed> $more
     * @return array{CarrierParcelStep, bool} the step, and whether it was written now
     */
    private function write(ProviderFulfillment $parcel, StepOfAParcel $kind, string $form, array $units, StateOfAnAsk $state, array $more, ?WayBack $way = null): array
    {
        if ($kind->isTold()) {
            throw new NotDone(translate('the_company_tells_this_and_nobody_asks_for_it'));
        }
        $this->desks->mustBeOn($parcel->provider, CarrierDesks::accountKeyOf($parcel), self::SWITCH);
        $reference = self::referenceOf($parcel, $kind, $form);

        try {
            return DB::transaction(function () use ($parcel, $kind, $units, $state, $more, $reference, $way): array {
                // The order first and then its parcel, as whoever makes another parcel of it takes them.
                $kind === StepOfAParcel::CollectCash && Order::whereKey($parcel->order_id)->lockForUpdate()->value('id');
                $parcel = ProviderFulfillment::whereKey($parcel->id)->lockForUpdate()->firstOrFail();
                $known = CarrierParcelStep::where('reference', $reference)->first();
                if ($known !== null) {
                    return [$known, false];
                }
                $this->mustBePossible($parcel, $kind);
                $this->mustBeOwed($parcel, $kind, $more['cash'] ?? 0.0);
                $step = CarrierParcelStep::create($more + [
                    'provider_fulfillment_id' => $parcel->id, 'order_id' => $parcel->order_id, 'kind' => $kind, 'reference' => $reference, 'open_key' => self::openKeyOf($parcel, $kind),
                    'state' => $state, 'units' => $kind->bringsGoodsBack() ? $this->unitsOf($parcel, $units) : null,
                ]);

                $this->whoGoes->noteAsked($way);

                return [$step, true];
            });
        } catch (UniqueConstraintViolationException) {
            throw new NotDone(translate('the_same_was_asked_and_its_answer_is_not_known_yet'));
        }
    }

    /** @throws NotDone where the owner's rules give these goods to another company, or to nobody yet */
    private function wayBack(ProviderFulfillment $parcel, StepOfAParcel $kind, string $form, array $units, ?int $by): ?WayBack
    {
        if (!$kind->bringsGoodsBack() || CarrierParcelStep::where('reference', self::referenceOf($parcel, $kind, $form))->exists()) {
            return null;
        }
        $this->mustBePossible($parcel, $kind);
        return $this->whoGoes->mustBeWhoBroughtIt(
            shipment: $parcel, job: ParcelJob::from($kind->value), nth: self::nextOf($parcel), units: $this->unitsOf($parcel, $units),
            service: CarrierParcel::where('provider_fulfillment_id', $parcel->id)->value('service'), isByAPerson: $by !== null,
        );
    }

    /** Which time something of this parcel would be asked back next. */
    private static function nextOf(ProviderFulfillment $parcel): int
    {
        return 1 + CarrierParcelStep::where('provider_fulfillment_id', $parcel->id)->whereIn('kind', [StepOfAParcel::BringBack->value, StepOfAParcel::Exchange->value])->count();
    }

    private function mustBePossible(ProviderFulfillment $parcel, StepOfAParcel $kind): void
    {
        $may = $kind->goesToTheCustomer() ? self::WITH_THE_CUSTOMER : self::ON_THE_WAY_OUT;
        if (!in_array($parcel->status, $may, true)) {
            throw new NotDone(translate($kind->goesToTheCustomer() ? 'only_what_was_delivered_comes_back' : 'a_pickup_is_for_a_booked_parcel_that_has_not_left'));
        }
        if (CarrierParcelStep::where('open_key', self::openKeyOf($parcel, $kind))->exists()) {
            throw new NotDone(translate('the_same_was_asked_and_its_answer_is_not_known_yet'));
        }
        $hasPickup = CarrierParcelStep::where('provider_fulfillment_id', $parcel->id)->where('kind', StepOfAParcel::Pickup->value)->where('state', StateOfAnAsk::Done->value)->exists();
        if ($kind === StepOfAParcel::Pickup && $hasPickup) {
            throw new NotDone(translate('a_pickup_stands_already_and_can_only_be_changed'));
        }
        if ($kind === StepOfAParcel::PickupChange && !$hasPickup) {
            throw new NotDone(translate('there_is_no_pickup_to_change'));
        }
    }

    /** Under the lock of the order: what is asked for here no parcel of the order collects any more. @throws NotDone */
    private function mustBeOwed(ProviderFulfillment $parcel, StepOfAParcel $kind, float $cash): void
    {
        if ($kind !== StepOfAParcel::CollectCash) {
            // What a customer gets back or pays on top of an exchange is settled by the shop's own refunds, and never at the door by this.
            $cash === 0.0 || throw new NotDone(translate('entrusted_errand_moves_no_money'));

            return;
        }
        $order = Order::findOrFail($parcel->order_id);
        $lines = $this->units->linesOf($order);
        $left = $this->money->ofPlan($order, $lines, $lines->pluck('left', 'id')->all(), $this->desks->account($parcel->provider, CarrierDesks::accountKeyOf($parcel)), CarrierParcel::where('provider_fulfillment_id', $parcel->id)->value('service'));
        if ($left->blockedReason !== null) {
            throw new NotDone(translate($left->blockedReason));
        }
        if ($cash <= 0 || $cash > $left->codAmount || $left->currency !== $parcel->currency) {
            throw new NotDone(translate('entrusted_cash_is_not_owed'));
        }
    }

    /** @return array<int, int> */
    private function unitsOf(ProviderFulfillment $parcel, array $units): array
    {
        $out = $this->stillOut($parcel);
        $units = array_filter($units === [] ? $out->map(static fn (object $line): int => $line->left)->all() : array_map(intval(...), $units), static fn (int $quantity): bool => $quantity !== 0);
        foreach ($units as $lineId => $quantity) {
            if ($quantity < 0 || $quantity > ($out[$lineId]->left ?? 0)) {
                throw new NotDone(translate('these_units_are_not_with_the_customer') . ': ' . ($out[$lineId]->title ?? '#' . $lineId));
            }
        }

        return $units === [] ? throw new NotDone(translate('nothing_of_this_parcel_is_left_to_bring_back')) : $units;
    }

    /** @return bool false where somebody settled it before */
    private function finish(CarrierParcelStep $step, StateOfAnAsk $state, ?string $numberThere, ?string $said, ?int $by): bool
    {
        return DB::transaction(function () use ($step, $state, $numberThere, $said, $by): bool {
            $held = CarrierParcelStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            if ($held->settled_at !== null) {
                return false;
            }
            $isKnown = $state !== StateOfAnAsk::Unknown;
            $held->fill([
                'state' => $state, 'external_key' => $numberThere ?? $held->external_key, 'answer' => $said === null ? $held->answer : mb_substr($said, 0, 500),
            ] + ($isKnown ? ['open_key' => null, 'settled_at' => now(), 'settled_by' => $by, 'happened_at' => now()] : []))->save();
            if ($state === StateOfAnAsk::Done && $held->kind->bringsGoodsBack()) {
                $this->back->expect($held);
            }
            $this->audit->record(action: 'carrier_parcel.step', subject: $held, after: $held->only(['provider_fulfillment_id', 'kind', 'state', 'external_key', 'units', 'by_hand']));

            return true;
        });
    }

    private static function referenceOf(ProviderFulfillment $parcel, StepOfAParcel $kind, string $form): string
    {
        return 'S' . $parcel->id . '-' . substr(hash('sha256', $kind->value . '|' . $form), 0, 24);
    }

    /** A pickup and its change wait for each other, and so do two ways of bringing goods back. */
    private static function openKeyOf(ProviderFulfillment $parcel, StepOfAParcel $kind): string
    {
        return $parcel->id . ':' . match (true) {
            $kind->bringsGoodsBack() => 'back',
            $kind === StepOfAParcel::CollectCash => 'cash',
            default => 'pickup',
        };
    }
}
