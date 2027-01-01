<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierBox;
use App\Models\CarrierGood;
use App\Models\CarrierListedGood;
use App\Models\PackingUnit;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * What a shipping company calls the goods of the shop.
 *
 * Its whole list is read first. A thing is matched by itself only where its sku is the sku of exactly one thing on each side and nothing speaks against
 * it; an equal barcode is a suggestion for a person; an equal name is nothing at all, so two variants that are called alike never become one. Only what is
 * certainly not in the list is made there, once, because a sku that is sent a second time writes over the thing that has it.
 */
class GoodsOfACarrier
{
    private const MOST_PAGES = 500;

    /** A list older than this may miss what somebody made there since. */
    private const LIST_IS_FRESH_FOR_MINUTES = 60;

    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly ThingsOfTheShop $things,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Reads the list to its end. A list that breaks off in the middle removes nothing and does not count as read.
     *
     * @throws NotDone|DeskDidNotAnswer
     */
    public function readTheList(string $provider, string $accountKey): int
    {
        $desk = $this->desks->mustBeOn($provider, $accountKey, 'matches_goods');
        $account = $this->desks->account($provider, $accountKey);
        $began = now();
        $seen = [];
        for ($page = 1; ; $page++) {
            if ($page > self::MOST_PAGES) {
                throw new NotDone(translate('the_list_is_longer_than_can_be_read_at_once'));
            }
            $read = $this->desks->goods($provider)->listedGoods($account, $page);
            foreach ($read['goods'] as $good) {
                CarrierListedGood::query()->updateOrCreate(
                    ['provider' => $provider, 'account_key' => $accountKey, 'sku' => $good['sku']],
                    ['name' => $good['name'], 'barcode' => $good['barcode'], 'external_key' => $good['external_key'], 'seen_at' => $began],
                );
                $seen[$good['sku']] = true;
            }
            if ($read['is_last']) {
                break;
            }
        }
        CarrierListedGood::query()->ofAccount($provider, $accountKey)->where('seen_at', '<', $began)->delete();
        $desk->fill(['goods_listed_at' => $began])->save();
        $this->settleWhatWasAsked($provider, $accountKey);

        return count($seen);
    }

    /** @return array{matched: int, suggested: int} */
    public function match(string $provider, string $accountKey, ?int $by): array
    {
        $this->desks->mustBeOn($provider, $accountKey, 'matches_goods');
        $things = $this->things->all($this->desks->account($provider, $accountKey));
        $ours = collect($things)->filter(static fn (array $thing): bool => $thing['sku'] !== '')->groupBy(static fn (array $thing): string => mb_strtolower($thing['sku']));
        $barcodes = collect($things)->filter(static fn (array $thing): bool => $thing['barcode'] !== null)->groupBy('barcode');
        $decided = CarrierGood::query()->ofAccount($provider, $accountKey)->get()->keyBy(static fn (CarrierGood $good): string => ThingsOfTheShop::key($good->product_id, $good->variant_key));
        $taken = $decided->pluck('sku_in_force')->filter()->map(static fn (string $sku): string => mb_strtolower($sku))->flip();
        $listed = CarrierListedGood::query()->ofAccount($provider, $accountKey)->get();
        $theirBarcodes = $listed->whereNotNull('barcode')->countBy('barcode');

        $counts = ['matched' => 0, 'suggested' => 0];
        foreach ($listed->groupBy(static fn (CarrierListedGood $good): string => mb_strtolower($good->sku)) as $sku => $same) {
            if ($taken->has($sku)) {
                continue;
            }
            $good = $same->first();
            $bySku = $ours->get($sku, collect());
            $byBarcode = $good->barcode === null ? collect() : $barcodes->get($good->barcode, collect());
            $isCertain = $same->count() === 1 && $bySku->count() === 1 && $this->nothingSpeaksAgainst($bySku->first(), $good, $byBarcode);
            $thing = match (true) {
                $isCertain, $bySku->count() === 1 => $bySku->first(),
                $bySku->isEmpty() && $byBarcode->count() === 1 && $theirBarcodes[$good->barcode] === 1 => $byBarcode->first(),
                default => null,
            };
            if ($thing === null || $decided->has(ThingsOfTheShop::key($thing['product_id'], $thing['variant_key']))) {
                continue;
            }
            $this->write($provider, $accountKey, $thing, $good, $isCertain ? CarrierGood::MATCHED : CarrierGood::SUGGESTED, $bySku->isEmpty() ? 'barcode' : 'sku', $by);
            $counts[$isCertain ? 'matched' : 'suggested']++;
        }

        return $counts;
    }

    /** A person says that this thing of the shop is that thing of the list. */
    public function approve(string $provider, string $accountKey, int $productId, string $variantKey, string $sku, ?int $by): CarrierGood
    {
        $this->desks->mustBeOn($provider, $accountKey, 'matches_goods');
        $thing = $this->things->one($productId, $variantKey) ?? throw new NotDone(translate('this_product_cannot_stand_in_a_place_of_a_carrier'));
        $good = CarrierListedGood::query()->ofAccount($provider, $accountKey)->where('sku', $sku)->first() ?? throw new NotDone(translate('the_list_of_the_carrier_has_no_such_sku'));

        return $this->write($provider, $accountKey, $thing, $good, CarrierGood::MATCHED, 'person', $by);
    }

    /** They are not the same thing. It stays refused until a person matches it. */
    public function refuse(CarrierGood $good, ?int $by): void
    {
        $good->fill(['state' => CarrierGood::REFUSED, 'sku_in_force' => null, 'updated_by' => $by])->save();
        $this->audit->record(action: 'carrier_good.refused', subject: $good);
    }

    /**
     * Makes one thing of the shop at the company, where its whole list was just read and has neither its sku nor its barcode. The price and the tax are what
     * a person says they are there: the company asks for both, and its account may be in another money than the shop's.
     *
     * @throws NotDone
     */
    public function make(string $provider, string $accountKey, int $productId, string $variantKey, string $price, string $tax, ?int $by): CarrierGood
    {
        $desk = $this->desks->mustBeOn($provider, $accountKey, 'makes_goods');
        $thing = $this->things->one($productId, $variantKey) ?? throw new NotDone(translate('this_product_cannot_stand_in_a_place_of_a_carrier'));
        if ($thing['sku'] === '') {
            throw new NotDone(translate('give_this_product_a_sku_of_its_own_first'));
        }
        if ($desk->goods_listed_at === null || $desk->goods_listed_at->lt(now()->subMinutes(self::LIST_IS_FRESH_FOR_MINUTES))) {
            throw new NotDone(translate('read_the_list_of_the_carrier_first_it_may_be_there_already'));
        }
        $isThere = CarrierListedGood::query()->ofAccount($provider, $accountKey)
            ->where(static fn ($either) => $either->whereRaw('LOWER(sku) = ?', [mb_strtolower($thing['sku'])])->when($thing['barcode'] !== null, static fn ($query) => $query->orWhere('barcode', $thing['barcode'])))->exists();
        $sameSku = collect($this->things->all($this->desks->account($provider, $accountKey)))->filter(static fn (array $other): bool => mb_strtolower($other['sku']) === mb_strtolower($thing['sku']))->count();
        if ($isThere || $sameSku !== 1) {
            throw new NotDone(translate($isThere ? 'it_is_in_the_list_already_match_it_instead' : 'another_product_has_the_same_sku'));
        }

        $good = $this->claim($provider, $accountKey, $thing, $by);
        $answer = $this->desks->goods($provider)->makeGood($this->desks->account($provider, $accountKey), [
            'sku' => $thing['sku'], 'name' => $thing['name'], 'price' => $price, 'tax' => $tax, 'barcode' => $thing['barcode'],
        ]);
        $good->fill([
            'state' => match ($answer->state) {
                StateOfAnAsk::Done => CarrierGood::MATCHED,
                StateOfAnAsk::Refused => CarrierGood::REFUSED,
                default => CarrierGood::ASKED,
            },
            'sku_in_force' => $answer->state === StateOfAnAsk::Refused ? null : $thing['sku'],
            'external_key' => $answer->reference, 'answer' => $answer->message,
        ])->save();
        $this->audit->record(action: 'carrier_good.made', subject: $good, after: $good->getAttributes());

        return $good;
    }

    /** @param array{name: string, length: float, width: float, height: float} $box */
    public function makeBox(string $provider, string $accountKey, array $box): CarrierBox
    {
        $this->desks->mustBeOn($provider, $accountKey, 'makes_goods');
        try {
            $row = CarrierBox::query()->create([
                'provider' => $provider, 'account_key' => $accountKey, 'name' => $box['name'], 'length_cm' => $box['length'], 'width_cm' => $box['width'],
                'height_cm' => $box['height'], 'state' => StateOfAnAsk::Sent,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new NotDone(translate('a_box_of_this_name_is_written_down_already'));
        }
        $answer = $this->desks->goods($provider)->makeBox($this->desks->account($provider, $accountKey), $box);
        $row->fill(['state' => $answer->isAlreadyThere ? StateOfAnAsk::Done : $answer->state, 'answer' => $answer->message])->save();

        return $row;
    }

    /** @param array<string, mixed> $unit a carton or a pack: its name, how many pieces are in it, its own barcode, weight and sides */
    public function keepUnit(int $productId, string $variantKey, array $unit): PackingUnit
    {
        $thing = $this->things->one($productId, $variantKey) ?? throw new NotDone(translate('this_product_cannot_stand_in_a_place_of_a_carrier'));
        // A carton that is scanned as one piece would sell a carton for the price of a piece.
        if (($unit['barcode'] ?? null) !== null && ($unit['barcode'] === $thing['barcode'] || $unit['barcode'] === $thing['sku'])) {
            throw new NotDone(translate('a_carton_needs_a_barcode_that_is_not_the_one_of_its_pieces'));
        }

        return PackingUnit::query()->updateOrCreate(['product_id' => $productId, 'variant_key' => $variantKey, 'name' => $unit['name']], $unit);
    }

    /** What was asked for and not answered is looked for in the list, and never asked for again. */
    private function settleWhatWasAsked(string $provider, string $accountKey): void
    {
        $listed = CarrierListedGood::query()->ofAccount($provider, $accountKey)->get()->keyBy('sku');
        foreach (CarrierGood::query()->ofAccount($provider, $accountKey)->where('state', CarrierGood::ASKED)->get() as $good) {
            $there = $listed->get($good->sku);
            $good->fill($there === null
                ? ['state' => CarrierGood::REFUSED, 'sku_in_force' => null, 'answer' => translate('the_list_does_not_have_it')]
                : ['state' => CarrierGood::MATCHED, 'external_key' => $there->external_key, 'answer' => null])->save();
        }
    }

    /** @param array<string, mixed> $thing */
    private function nothingSpeaksAgainst(array $thing, CarrierListedGood $good, Collection $byBarcode): bool
    {
        $isSameBarcode = $thing['barcode'] === null || $good->barcode === null || $thing['barcode'] === $good->barcode;
        $isBarcodeOfAnother = $byBarcode->contains(static fn (array $other): bool => $other['product_id'] !== $thing['product_id']);

        return $isSameBarcode && !$isBarcodeOfAnother;
    }

    /** @param array<string, mixed> $thing */
    private function claim(string $provider, string $accountKey, array $thing, ?int $by): CarrierGood
    {
        $known = CarrierGood::query()->ofAccount($provider, $accountKey)->where('product_id', $thing['product_id'])->where('variant_key', $thing['variant_key'])->first();
        if ($known !== null && $known->state !== CarrierGood::REFUSED) {
            throw new NotDone(translate('it_is_matched_or_was_asked_for_already'));
        }
        $claim = ['sku' => $thing['sku'], 'barcode' => $thing['barcode'], 'state' => CarrierGood::ASKED, 'found_by' => 'made', 'sku_in_force' => $thing['sku'], 'updated_by' => $by];
        try {
            if ($known === null) {
                return CarrierGood::query()->create(['provider' => $provider, 'account_key' => $accountKey, 'product_id' => $thing['product_id'], 'variant_key' => $thing['variant_key']] + $claim);
            }
            $isMine = CarrierGood::query()->whereKey($known->id)->where('state', CarrierGood::REFUSED)->update($claim) === 1;
        } catch (UniqueConstraintViolationException) {
            $isMine = false;
        }

        return $isMine ? $known->refresh() : throw new NotDone(translate('it_is_matched_or_was_asked_for_already'));
    }

    /** @param array<string, mixed> $thing */
    private function write(string $provider, string $accountKey, array $thing, CarrierListedGood $good, string $state, string $foundBy, ?int $by): CarrierGood
    {
        try {
            $row = CarrierGood::query()->updateOrCreate(
                ['provider' => $provider, 'account_key' => $accountKey, 'product_id' => $thing['product_id'], 'variant_key' => $thing['variant_key']],
                ['sku' => $good->sku, 'barcode' => $good->barcode, 'external_key' => $good->external_key, 'state' => $state, 'found_by' => $foundBy,
                    'sku_in_force' => $state === CarrierGood::MATCHED ? $good->sku : null, 'answer' => null, 'updated_by' => $by],
            );
        } catch (UniqueConstraintViolationException) {
            throw new NotDone(translate('this_sku_is_matched_to_another_product_already'));
        }
        $this->audit->record(action: 'carrier_good.' . $state, subject: $row, after: $row->getAttributes());

        return $row;
    }
}
