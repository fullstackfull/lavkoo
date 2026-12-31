<?php

namespace App\Services\Marketplace\Buying;

/** What the shop says about one kind: order so many, or why it names no number. */
final readonly class Advice
{
    public const ORDER = 'order';

    public const TOO_LITTLE_TO_GO_ON = 'too_little';

    public const WOULD_EXPIRE = 'would_expire';

    public const ENOUGH = 'enough';

    /** @param list<array{0: string, 1: array<string, int|float>}> $why sentences of the language files, in their order, each with its figures */
    public function __construct(
        public string $says,
        public int $number,
        public ?float $perDay,
        public ?int $daysLeft,
        public array $why,
    ) {
    }

    /** @return list<string> the same in the language of the reader, with its days and pieces counted as that language counts them */
    public function inWords(): array
    {
        return array_map(static fn (array $sentence): string => strtr(self::sentence(key: $sentence[0]), collect($sentence[1])->map(static fn (int|float $figure, string $of): string => match ($of) {
            ':rate' => (string) self::pace(perDay: $figure),
            ':days', ':delivery', ':cover', ':reserve' => countOf(of: 'day', count: (int) $figure),
            default => countOf(of: 'piece', count: (int) $figure),
        })->all()), $this->why);
    }

    /** Pieces a day as a person reads them. */
    public static function pace(float $perDay): float
    {
        return round($perDay, 2);
    }

    /** Each key is spelled out, so the count of the words finds the text of every sentence. */
    private static function sentence(string $key): string
    {
        return match ($key) {
            'it_sells_:rate_a_day_counted_over_:days_it_was_in_stock' => translate('it_sells_:rate_a_day_counted_over_:days_it_was_in_stock'),
            'what_is_left_lasts_:days_and_a_delivery_takes_:delivery' => translate('what_is_left_lasts_:days_and_a_delivery_takes_:delivery'),
            ':pieces_expire_before_they_are_sold_and_are_not_counted' => translate(':pieces_expire_before_they_are_sold_and_are_not_counted'),
            'it_is_down_to_:pieces_the_figure_written_on_the_product' => translate('it_is_down_to_:pieces_the_figure_written_on_the_product'),
            'only_:pieces_sold_in_:days_in_stock_so_no_number_is_suggested' => translate('only_:pieces_sold_in_:days_in_stock_so_no_number_is_suggested'),
            'the_supplier_sends_at_least_:pieces' => translate('the_supplier_sends_at_least_:pieces'),
            'it_comes_in_cartons_of_:pieces' => translate('it_comes_in_cartons_of_:pieces'),
            'no_more_than_:pieces_can_be_sold_before_a_new_delivery_expires' => translate('no_more_than_:pieces_can_be_sold_before_a_new_delivery_expires'),
            'less_than_the_supplier_sends_so_nothing_is_suggested' => translate('less_than_the_supplier_sends_so_nothing_is_suggested'),
            'for_:cover_with_:reserve_in_reserve_you_need_:wanted_and_have_:have' => translate('for_:cover_with_:reserve_in_reserve_you_need_:wanted_and_have_:have'),
        };
    }
}
