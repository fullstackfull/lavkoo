<?php

namespace App\Services\Analytics\Reporting;

use App\Models\ThemeSection;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\WayToTheBasket;
use App\Services\Commerce\OrdersThatCount;
use App\Services\Marketplace\SellerMoney;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ThemeStudioWords;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What came of each part of a page: how many visitors saw it, took something from it and put it into the basket, and which orders hold a product that was taken from it.
 *
 * The first three are people, counted once each. What was bought is read from the lines of the orders themselves, in each currency by itself and without the orders that were
 * cancelled, failed or came back. A section keeps its figures when the theme is published anew, although it gets a new number then.
 */
final class WhatThePartsSold
{
    /** Below these nothing is said of two versions. */
    private const FEWEST_VISITORS = 100;

    private const FEWEST_BUYERS = 10;

    /** How many times its own spread a difference has to be, for one in twenty and one in a hundred to come of chance. */
    private const MORE_THAN_CHANCE = 1.96;

    private const MORE_THAN_CHANCE_AMONG_SEVERAL = 2.58;

    private const STEPS = ['seen' => AnalyticsEvent::SECTION_VIEWED, 'clicked' => AnalyticsEvent::SECTION_CLICKED];

    public function __construct(
        private readonly RealTraffic $traffic,
        private readonly TakingsByCurrency $takings,
        private readonly SellerMoney $money,
        private readonly SectionRegistry $registry,
    ) {
    }

    /** @return list<array{name: string, title: string|null, page: string|null, seen: int, clicked: int, added: int, orders: int, buyers: int, pieces: int, taken: array<string, float>}> the part that is in the most orders first */
    public function of(Window $window): array
    {
        $parts = $this->partsOf(numbers: $this->numbersIn(window: $window));
        if ($parts === []) {
            return [];
        }

        $people = [
            ...array_map(fn (string $event): array => $this->peopleOfEach(events: $this->eventsAbout(event: $event, window: $window), number: 'entity_id', parts: $parts), self::STEPS),
            'added' => $this->peopleOfEach(events: $this->added(window: $window), number: 'properties->section', parts: $parts),
        ];
        $bought = $this->bought(window: $window);
        $shown = [];

        foreach ($parts as $index => $part) {
            $shown[] = [
                'name' => $part['name'],
                'title' => $part['title'],
                'page' => $part['page'],
                ...array_map(static fn (array $ofEach): int => $ofEach[$index] ?? 0, $people),
                ...$this->sum($bought->filter(static fn (array $line): bool => in_array($line['section'], $part['numbers'], true))),
            ];
        }

        usort($shown, static fn (array $one, array $other): int => [$other['orders'], $other['added'], $other['clicked'], $other['seen']] <=> [$one['orders'], $one['added'], $one['clicked'], $one['seen']]);

        return $shown;
    }

    /**
     * @param list<string> $versions the keys of its versions
     * @return array<string, array{seen: int, clicked: int, added: int, orders: int, buyers: int, pieces: int, taken: array<string, float>}> version => what came of it, the one that is as published first
     */
    public function ofExperiment(string $key, array $versions, Window $window): array
    {
        $bought = $this->bought(window: $window);
        $parts = array_map(static fn (string $version): array => ['numbers' => [$key . ':' . $version]], [WayToTheBasket::AS_PUBLISHED, ...$versions]);
        $people = [
            ...array_map(fn (string $event): array => $this->peopleOfEach(events: $this->eventsAbout(event: $event, window: $window), number: 'properties->experiment', parts: $parts), self::STEPS),
            'added' => $this->peopleOfEach(events: $this->added(window: $window), number: 'properties->experiment', parts: $parts),
        ];
        $shown = [];

        foreach ([WayToTheBasket::AS_PUBLISHED, ...$versions] as $index => $version) {
            $shown[$version] = [...array_map(static fn (array $ofEach): int => $ofEach[$index] ?? 0, $people), ...$this->sum($bought->where('experiment', $key . ':' . $version))];
        }

        return $shown;
    }

    /**
     * Which version was bought from more often than the section as it was published, where that is more than chance makes of it. Null while the figures do not say.
     *
     * Two shares beside each other: the visitors who bought of those who saw it. Asked of several versions at once a difference has to be larger, because one of them is
     * always ahead.
     *
     * @param array<string, array{seen: int, buyers: int}> $figures of ofExperiment()
     */
    public static function better(array $figures): ?string
    {
        $published = $figures[WayToTheBasket::AS_PUBLISHED];
        $others = array_diff_key($figures, [WayToTheBasket::AS_PUBLISHED => true]);
        $needed = count($others) > 1 ? self::MORE_THAN_CHANCE_AMONG_SEVERAL : self::MORE_THAN_CHANCE;
        $ahead = array_filter(array_map(static fn (array $version): float => self::distance(version: $version, published: $published), $others), static fn (float $distance): bool => $distance >= $needed);
        arsort($ahead);

        return $ahead === [] ? null : (string) array_key_first($ahead);
    }

    /** @param array{seen: int, buyers: int} $version  @param array{seen: int, buyers: int} $published */
    private static function distance(array $version, array $published): float
    {
        if (min($version['seen'], $published['seen']) < self::FEWEST_VISITORS || $version['buyers'] + $published['buyers'] < self::FEWEST_BUYERS) {
            return 0.0;
        }

        $share = min(1, ($version['buyers'] + $published['buyers']) / ($version['seen'] + $published['seen']));
        $spread = sqrt($share * (1 - $share) * (1 / $version['seen'] + 1 / $published['seen']));

        return $spread > 0 ? ($version['buyers'] / $version['seen'] - $published['buyers'] / $published['seen']) / $spread : 0.0;
    }

    /** @return list<string> every number a part was seen, clicked or bought under */
    private function numbersIn(Window $window): array
    {
        $numbers = $this->traffic->eventsOf($window)->whereIn('name', array_values(self::STEPS))->where('entity_type', 'theme_section')->whereNotNull('entity_id')
            ->distinct()->pluck('entity_id')->map(strval(...));

        return $numbers->merge($this->bought(window: $window)->pluck('section'))->unique()->values()->all();
    }

    /**
     * @param list<string> $numbers
     * @return list<array{name: string, title: string|null, page: string|null, numbers: list<string>}>
     */
    private function partsOf(array $numbers): array
    {
        $sections = Schema::hasTable('theme_sections') ? ThemeSection::query()->whereIn('id', array_filter($numbers, ctype_digit(...)))->get(['id', 'uuid', 'type', 'page', 'settings'])->keyBy('id') : new Collection();
        $types = $this->registry->types();
        $pages = ThemeStudioWords::pages();
        $parts = [];

        foreach ($numbers as $number) {
            $section = $sections->get((int) $number);
            $key = $section === null ? $number : 'section-' . $section->uuid;
            $title = $section?->settings['title'] ?? null;
            $parts[$key] ??= [
                'name' => match (true) {
                    isset(WayToTheBasket::PARTS[$number]) => translate(WayToTheBasket::PARTS[$number]),
                    $section !== null => translate($types[$section->type]['label'] ?? $section->type),
                    default => (string) WordsOfTheVisits::ofThing(kind: 'theme_section', id: $number),
                },
                'title' => is_string($title) && trim($title) !== '' ? trim($title) : null,
                'page' => match (true) {
                    isset(WayToTheBasket::PARTS[$number]) => translate('page_of_a_product'),
                    $section !== null => $pages[$section->page] ?? $section->page,
                    default => null,
                },
                'numbers' => [],
            ];
            $parts[$key]['numbers'][] = $number;
        }

        return array_values($parts);
    }

    private function eventsAbout(string $event, Window $window): Builder
    {
        return $this->traffic->eventsOf($window)->where('name', $event)->where('entity_type', 'theme_section');
    }

    private function added(Window $window): Builder
    {
        return $this->traffic->eventsOf($window)->where('name', AnalyticsEvent::CART_ADDED);
    }

    /**
     * Whoever met a part under two of its numbers is one person.
     *
     * @param list<array{numbers: list<string>}> $parts
     * @return array<int, int> index of the part => people
     */
    private function peopleOfEach(Builder $events, string $number, array $parts): array
    {
        $partOf = [];
        foreach ($parts as $index => $part) {
            $partOf += array_fill_keys($part['numbers'], $index);
        }
        $column = $this->traffic->connection()->getQueryGrammar()->wrap($number);
        $cases = str_repeat(' WHEN ? THEN ?', count($partOf));
        $named = [];
        foreach ($partOf as $name => $index) {
            array_push($named, (string) $name, $index);
        }

        return $events->whereIn($number, array_map(strval(...), array_keys($partOf)))
            ->selectRaw("CASE {$column}{$cases} END as part, COUNT(DISTINCT NULLIF(visitor_id, '')) as people", $named)
            ->groupBy('part')->pluck('people', 'part')->map(static fn (mixed $people): int => (int) $people)->all();
    }

    /** @return Collection<int, array{section: string, experiment: string|null, code: string, order: int, buyer: string, pieces: int, taken: float}> the lines of orders that know the part they were taken from */
    private function bought(Window $window): Collection
    {
        if (!Schema::hasColumn('order_details', WayToTheBasket::COLUMN)) {
            return new Collection();
        }

        return once(fn (): Collection => OrdersThatCount::kept(orders: DB::table('order_details')->join('orders', 'orders.id', '=', 'order_details.order_id'))
            ->whereNotNull('order_details.' . WayToTheBasket::COLUMN)
            ->whereBetween('order_details.created_at', [$window->from->copy()->startOfDay(), $window->to->copy()->endOfDay()])
            ->selectRaw('order_details.came_from way, order_details.order_id, orders.customer_id, orders.is_guest, orders.currency_code code, order_details.qty pieces, order_details.price * order_details.qty - order_details.discount taken')
            ->get()
            ->map(function (object $line): ?array {
                $parts = WayToTheBasket::parts($line->way);

                return $parts === null ? null : [
                    'section' => $parts['section'], 'experiment' => $parts['experiment'] ?? null, 'code' => $this->takings->codeOf(recorded: $line->code),
                    'order' => (int) $line->order_id, 'buyer' => $line->is_guest . '-' . $line->customer_id, 'pieces' => (int) $line->pieces, 'taken' => (float) $line->taken,
                ];
            })->filter()->values());
    }

    /**
     * @param Collection<int, array<string, mixed>> $lines
     * @return array{orders: int, buyers: int, pieces: int, taken: array<string, float>}
     */
    private function sum(Collection $lines): array
    {
        return [
            'orders' => $lines->pluck('order')->unique()->count(),
            'buyers' => $lines->pluck('buyer')->unique()->count(),
            'pieces' => $lines->sum('pieces'),
            'taken' => $lines->groupBy('code')->map(fn (Collection $ofOneMoney, string $code): float => $this->money->shown(amount: $ofOneMoney->sum('taken'), currency: $code))->sortKeys()->all(),
        ];
    }
}
