<?php

namespace Tests\Support\Fulfillment;

use App\Models\BusinessSetting;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\VersionOfTheRules;
use App\Services\Fulfillment\Decision\Trying\DraftOfAnOrder;

/** Rules and parcels in a line each, for tests of who ships for whom. Nothing of it is ever a seed. */
trait AsksWhoShips
{
    protected function rulesAreOn(bool $areOn = true): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => OwnersRules::SWITCH], ['value' => $areOn ? 1 : 0]);
        clearWebConfigCacheKeys();
    }

    /** @param list<array<string, mixed>> $rules */
    protected function rules(array $rules, ?int $by = 1): VersionOfTheRules
    {
        $book = app(OwnersRules::class);

        return $book->save(rules: $rules, basedOn: $book->current()?->number ?? 0, by: $by);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function gives(string $title, array $companies, array $conditions = [], array $more = []): array
    {
        return ['title' => $title, 'kind' => 'assign', 'conditions' => $conditions, 'companies' => array_map(
            static fn (mixed $one): array => (is_array($one) ? $one : ['account' => $one->key()]) + ['booking' => 'by_itself'], $companies,
        )] + $more;
    }

    /** @param list<string> $banned @return array<string, mixed> */
    protected function bans(string $title, array $banned, array $conditions = [], array $more = []): array
    {
        return ['title' => $title, 'kind' => 'ban', 'conditions' => $conditions, 'banned' => $banned] + $more;
    }

    /** A paid parcel inside Egypt out of the shop's own warehouse, with what the test says instead. @param array<string, mixed> $said */
    protected function parcel(array $said = []): ParcelAsked
    {
        return DraftOfAnOrder::parcel(array_replace_recursive([
            'seller' => ['market' => 'EG', 'seller_id' => 0], 'from' => 'EG', 'to' => ['country' => 'EG', 'governorate_id' => 1, 'city_id' => 11],
            'lines' => [['product_id' => 5, 'quantity' => 1, 'weight_grams' => 400, 'value' => '250']], 'currency' => 'EGP', 'warehouse_id' => 1,
        ], $said));
    }

    /** @param array<string, mixed> $said */
    protected function whoShips(array $said = []): WhoShips
    {
        return app(DecidesWhoShips::class)->decide($this->parcel($said));
    }

    /** @return list<string> */
    protected function reasonKeys(WhoShips $answer): array
    {
        return array_map(static fn (Reason $reason): string => $reason->key, $answer->everyReason());
    }
}
