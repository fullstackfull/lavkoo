<?php

namespace App\Services\Marketplace\Buying;

use App\Contracts\Repositories\BuyingRepositoryInterface;
use App\Models\PurchaseTerm;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Marketplace\WarehouseMarkets;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\ProductCountry;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** What the pages of the suggested orders show: the list as it was asked for, and everything a line of it names. */
final readonly class BuyingDesk
{
    public const TO_ORDER = 'to_order';

    public const UNSURE = 'unsure';

    private const ON_A_PAGE = 40;

    private const MINUTES_A_FIGURE_IS_KEPT = 10;

    /** After these many days the goods are gone; the last step is everything after them. */
    private const STEPS = ['gone' => 0, 'this_week' => 7, 'next_week' => 14, 'later' => PHP_INT_MAX];

    public function __construct(
        private BuyingRule $rule,
        private WhatToOrder $whatToOrder,
        private CountsThePaces $paces,
        private DraftsForSuppliers $drafts,
        private BuyingRepositoryInterface $buying,
        private StaffCountryScope $staffScope,
        private WarehouseMarkets $warehouseMarkets,
    ) {
    }

    /** @return array{view: string, supplier: ?int, country: ?string, warehouse: ?int, search: string} what the address asks for, with what is not offered left out */
    public function asked(): array
    {
        $country = requestString('country');
        $warehouse = (int) requestString('warehouse');

        return [
            ...$this->askedByASeller(),
            'supplier' => is_numeric(requestString('supplier')) ? (int) requestString('supplier') : null,
            'country' => isset($this->countries()[$country]) ? $country : null,
            'warehouse' => $this->warehouses()->has($warehouse) ? $warehouse : null,
        ];
    }

    /** @return array{view: string, supplier: null, country: null, warehouse: null, search: string} the suppliers and the warehouses of the house are not a seller's */
    public function askedByASeller(): array
    {
        return [
            'view' => requestString('view') === self::UNSURE ? self::UNSURE : self::TO_ORDER,
            'supplier' => null,
            'country' => null,
            'warehouse' => null,
            'search' => trim(requestString('search')),
        ];
    }

    /**
     * @param array{view: string, supplier: ?int, country: ?string, warehouse: ?int, search: string} $asked
     * @return Collection<int, array{kind: Kind, advice: Advice}>
     */
    public function lines(array $asked, ?int $sellerId = null): Collection
    {
        $this->paces->countIfNobodyDid();

        return $this->asAskedFor(everything: $this->everything(asked: $asked, sellerId: $sellerId), asked: $asked);
    }

    /**
     * @param array{view: string, supplier: ?int, country: ?string, warehouse: ?int, search: string} $asked
     * @return array<string, mixed>
     */
    public function page(array $asked, int $page, string $address, ?int $sellerId = null): array
    {
        $this->paces->countIfNobodyDid();
        $everything = $this->everything(asked: $asked, sellerId: $sellerId);
        $toOrder = $this->ofTheView(lines: $everything, view: self::TO_ORDER);
        $shown = $this->asAskedFor(everything: $everything, asked: $asked);
        $lines = $shown->forPage($page, self::ON_A_PAGE)->values();
        $productIds = $lines->map(static fn (array $line): int => $line['kind']->productId)->unique()->values()->all();
        $suppliers = Supplier::ownedBy($sellerId)->where('status', Supplier::STATUS_ACTIVE)->orderBy('name')->get()->keyBy('id');

        return [
            'lines' => new LengthAwarePaginator($lines, $shown->count(), self::ON_A_PAGE, $page, ['path' => $address, 'query' => array_filter($asked, filled(...))]),
            'toOrder' => $toOrder->count(),
            'unsure' => $everything->count() - $toOrder->count(),
            'steps' => $this->whenTheyRunOut(lines: $toOrder),
            'ofSuppliers' => $toOrder->countBy(static fn (array $line): int => (int) $line['kind']->supplierId)->sortDesc(),
            'suppliers' => $suppliers,
            'money' => $this->drafts->moneyOf(suppliers: $suppliers),
            'goods' => GoodsByNumber::of(productIds: $productIds),
            'standsIn' => $this->buying->standsIn(productIds: $productIds)->groupBy('product_id'),
            'terms' => PurchaseTerm::query()->whereIn('product_id', $productIds)->get()->groupBy('product_id'),
            'rule' => $this->rule,
            'asked' => $asked,
        ];
    }

    /** How many kinds are to be ordered, for the start page; the figure is some minutes old at most. */
    public function howMany(): int
    {
        return Cache::remember($this->placeOfTheFigure(), now()->addMinutes(self::MINUTES_A_FIGURE_IS_KEPT), fn (): int => $this->ofTheView(lines: $this->whatToOrder->lines(), view: self::TO_ORDER)->count());
    }

    public function forgetHowMany(): void
    {
        Cache::forget($this->placeOfTheFigure());
    }

    /** @return array<string, string> the countries the list can be narrowed to, none where there is one */
    public function countries(): array
    {
        $offered = ProductCountry::isTracked() ? ProductCountry::offered() : [];

        return count($offered) < 2 ? [] : collect($offered)->mapWithKeys(static fn (string $country): array => [$country => ProductCountry::label(country: $country)])->all();
    }

    /** @return Collection<int, string> the names of the warehouses by their number */
    public function warehouses(): Collection
    {
        $warehouses = Warehouse::ownedBy(null)->where('status', Warehouse::STATUS_ACTIVE)->orderByDesc('is_default')->orderBy('name');
        $countries = $this->staffScope->boundCountries();

        return ($countries === null ? $warehouses : $this->warehouseMarkets->narrow(query: $warehouses, countries: $countries))->pluck('name', 'id');
    }

    private function placeOfTheFigure(): string
    {
        return 'buying.to_order.' . implode('-', $this->staffScope->boundCountries() ?? ['all']);
    }

    /** @return Collection<int, array{kind: Kind, advice: Advice}> */
    private function everything(array $asked, ?int $sellerId): Collection
    {
        return $this->whatToOrder->lines(
            sellerId: $sellerId,
            country: $asked['country'],
            warehouseId: $asked['warehouse'],
            search: $asked['search'],
        );
    }

    /** @param Collection<int, array{kind: Kind, advice: Advice}> $everything @return Collection<int, array{kind: Kind, advice: Advice}> */
    private function asAskedFor(Collection $everything, array $asked): Collection
    {
        return $this->ofTheView(lines: $everything, view: $asked['view'])
            ->filter(static fn (array $line): bool => $asked['supplier'] === null || (int) $line['kind']->supplierId === $asked['supplier'])
            ->values();
    }

    /** @param Collection<int, array{kind: Kind, advice: Advice}> $lines */
    private function ofTheView(Collection $lines, string $view): Collection
    {
        return $lines->filter(static fn (array $line): bool => ($line['advice']->says === Advice::ORDER) === ($view === self::TO_ORDER));
    }

    /** @param Collection<int, array{kind: Kind, advice: Advice}> $lines @return array<string, int> */
    private function whenTheyRunOut(Collection $lines): array
    {
        $steps = array_fill_keys(array_keys(self::STEPS), 0);
        foreach ($lines as $line) {
            $steps[array_key_first(array_filter(self::STEPS, static fn (int $days): bool => $line['advice']->daysLeft <= $days))]++;
        }

        return $steps;
    }
}
