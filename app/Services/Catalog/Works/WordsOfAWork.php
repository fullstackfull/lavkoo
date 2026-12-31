<?php

namespace App\Services\Catalog\Works;

use App\Models\ProductWork;

/** A work on many products as its readers are told of it. */
final class WordsOfAWork
{
    private const MODES = [
        ProductWork::PRICE => ['up_percent' => 'raise_by_percent', 'down_percent' => 'lower_by_percent', 'up' => 'raise_by_an_amount', 'down' => 'lower_by_an_amount', 'set' => 'one_price_for_all'],
        ProductWork::STOCK => ['up' => 'add_pieces', 'down' => 'take_pieces_off', 'set' => 'set_the_count'],
    ];

    public function of(ProductWork $work): string
    {
        $mode = $work->settings['mode'] ?? '';
        $value = round((float) ($work->settings['value'] ?? 0), 3) . (str_ends_with($mode, 'percent') ? '%' : '');
        $what = translate($work->kind === ProductWork::STOCK ? 'the_stock' : 'the_prices');

        return $what . ': ' . translate(self::MODES[$work->kind][$mode] ?? $work->kind) . ' (' . $value . ')';
    }

    public function state(ProductWork $work): string
    {
        return translate(match ($work->state) {
            ProductWork::FINISHED => $work->refused > 0 ? 'done_but_not_for_all' : 'done',
            ProductWork::TAKING_BACK => 'being_taken_back',
            ProductWork::TAKEN_BACK => 'taken_back',
            default => 'being_worked_on',
        });
    }

    public function tone(ProductWork $work): string
    {
        return match ($work->state) {
            ProductWork::FINISHED => $work->refused > 0 ? 'warning' : 'success',
            ProductWork::TAKEN_BACK => 'neutral',
            default => 'info',
        };
    }
}
