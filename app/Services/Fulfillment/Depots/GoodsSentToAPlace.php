<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierGood;
use App\Models\CarrierGoodsSent;
use App\Models\CarrierGoodsSentLine;
use App\Models\CarrierPlace;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Goods on their way to a place of a shipping company, or asked to leave it.
 *
 * That the company took the request says that goods are EXPECTED. They have arrived when a person has written down what was counted, with the batch and the
 * day it expires, which the company is not told and is not presumed to keep.
 */
class GoodsSentToAPlace
{
    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly StockPlaces $places,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param list<array{product_id: int, variant_key: string, units: int, batch_number?: ?string, expiry_date?: ?string}> $lines
     * @param string $form the one form this was sent with: sent twice, it is one sending
     *
     * @throws NotDone
     */
    public function announce(CarrierPlace $place, string $direction, string $form, array $lines, ?string $waybill, ?Carbon $day, ?string $note, ?int $by): CarrierGoodsSent
    {
        $this->desks->mustBeOn($place->provider, $place->account_key, 'sends_goods_in');
        $this->places->mustBeStorage($place);
        if ($this->desks->of($place->provider, $place->account_key)->has_a_warehouse_system !== true) {
            throw new NotDone(translate('the_company_has_not_said_that_this_account_has_a_warehouse_system'));
        }
        $goods = CarrierGood::query()->ofAccount($place->provider, $place->account_key)->where('state', CarrierGood::MATCHED)
            ->whereIn('product_id', array_column($lines, 'product_id'))->get()->keyBy(static fn (CarrierGood $good): string => ThingsOfTheShop::key($good->product_id, $good->variant_key));
        $reference = 'G' . strtoupper(substr(hash('sha256', $place->id . '|' . $form), 0, 20));
        $known = CarrierGoodsSent::query()->where('reference', $reference)->first();
        if ($known !== null) {
            return $known;
        }
        if ($lines === []) {
            throw new NotDone(translate('write_at_least_one_product_and_its_units'));
        }
        foreach ($lines as $line) {
            $goods->has(ThingsOfTheShop::key($line['product_id'], $line['variant_key'])) || throw new NotDone(translate('match_this_product_with_the_list_of_the_carrier_first'));
            $line['units'] > 0 || throw new NotDone(translate('write_at_least_one_product_and_its_units'));
        }

        try {
            $sent = DB::transaction(static function () use ($place, $direction, $reference, $lines, $goods, $waybill, $day, $note, $by): CarrierGoodsSent {
                $sent = CarrierGoodsSent::query()->create([
                    'carrier_place_id' => $place->id, 'direction' => $direction, 'reference' => $reference, 'waybill' => $waybill, 'expected_on' => $day, 'note' => $note,
                    'state' => StateOfAnAsk::Unknown, 'sent_at' => now(), 'asked_by' => $by,
                ]);
                foreach ($lines as $line) {
                    $sent->lines()->create([
                        'product_id' => $line['product_id'], 'variant_key' => $line['variant_key'], 'sku' => $goods[ThingsOfTheShop::key($line['product_id'], $line['variant_key'])]->sku,
                        'units' => $line['units'], 'batch_number' => $line['batch_number'] ?? null, 'expiry_date' => $line['expiry_date'] ?? null,
                    ]);
                }

                return $sent;
            });
        } catch (UniqueConstraintViolationException) {
            return CarrierGoodsSent::query()->where('reference', $reference)->firstOrFail();
        }

        $units = $sent->lines()->get()->groupBy('sku')->map(static fn (Collection $same, string|int $sku): array => ['sku' => (string) $sku, 'units' => (int) $same->sum('units')])->values()->all();
        $answer = $this->desks->goods($place->provider)->announceGoods(
            $this->desks->account($place->provider, $place->account_key), $place->place_code, $direction === CarrierGoodsSent::IN, $reference, $waybill, $day?->format('Y-m-d'), $units,
        );
        $sent->fill(['state' => $answer->state, 'external_key' => $answer->reference, 'answer' => $answer->message, 'closed_at' => $answer->state === StateOfAnAsk::Refused ? now() : null])->save();
        $this->audit->record(action: 'carrier_goods.announced', subject: $sent, after: $sent->getAttributes());

        return $sent;
    }

    /**
     * What was counted when it arrived. It is written once and changes no stock by itself: the count of the place is what its owner says next.
     *
     * @param array<int, array{arrived: int, unfit: int, batch_number?: ?string, expiry_date?: ?string}> $counted by the id of the line
     */
    public function arrived(CarrierGoodsSent $sent, array $counted, ?int $by): void
    {
        DB::transaction(function () use ($sent, $counted, $by): void {
            $held = CarrierGoodsSent::query()->whereKey($sent->id)->lockForUpdate()->firstOrFail();
            if ($held->closed_at !== null) {
                throw new NotDone(translate('this_is_settled_already'));
            }
            foreach ($held->lines()->get() as $line) {
                $count = $counted[$line->id] ?? throw new NotDone(translate('write_what_was_counted_of_every_product'));
                if ($count['arrived'] < 0 || $count['unfit'] < 0 || $count['unfit'] > $count['arrived']) {
                    throw new NotDone(translate('the_unfit_units_are_part_of_those_that_arrived'));
                }
                $line->fill([
                    'units_arrived' => $count['arrived'], 'units_unfit' => $count['unfit'],
                    'batch_number' => $count['batch_number'] ?? $line->batch_number, 'expiry_date' => $count['expiry_date'] ?? $line->expiry_date,
                ])->save();
            }
            $held->fill(['closed_at' => now(), 'closed_by' => $by])->save();
            $this->audit->record(action: 'carrier_goods.arrived', subject: $held, after: ['counted' => $counted]);
        });
    }

    /**
     * The batches that were counted into a place, the one that expires first on top.
     *
     * @return Collection<int, CarrierGoodsSentLine>
     */
    public function batchesIn(CarrierPlace $place): Collection
    {
        return CarrierGoodsSentLine::query()
            ->whereIn('carrier_goods_sent_id', CarrierGoodsSent::query()->select('id')->where('carrier_place_id', $place->id)->where('direction', CarrierGoodsSent::IN)->whereNotNull('closed_at'))
            ->where('units_arrived', '>', 0)->whereNotNull('batch_number')
            ->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->orderBy('id')->get();
    }
}
