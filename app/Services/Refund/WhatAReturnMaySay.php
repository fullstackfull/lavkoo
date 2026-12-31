<?php

namespace App\Services\Refund;

use App\Models\OrderDetail;

/** What the form of a return offers for one line, the same on the website, in the app and on a guest's tracking page. */
final readonly class WhatAReturnMaySay
{
    public function __construct(private PiecesOfALine $pieces, private ExchangeOfAReturn $exchange)
    {
    }

    /**
     * `worth` holds what one, two and more of the pieces that are left give back, so that nobody but the shop works a sum out.
     *
     * @return array{by_the_piece: bool, pieces_left: int, worth: list<float>, reasons: list<array{code: string, label: string}>, exchange: list<array{variant: ?string, label: string, left: int}>}
     */
    public function of(OrderDetail $line): array
    {
        $left = $this->pieces->left($line);

        return [
            'by_the_piece' => PiecesOfALine::mayBeSplit(),
            'pieces_left' => $left,
            'worth' => $left > 0 ? $this->pieces->worthOfEachNumber($line) : [],
            'reasons' => ReasonsForAReturn::inWords(),
            'exchange' => $left > 0 ? $this->exchange->choicesFor($line) : [],
        ];
    }
}
