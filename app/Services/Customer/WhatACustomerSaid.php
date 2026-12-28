<?php

namespace App\Services\Customer;

use App\Models\RefundRequest;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a customer told the shop: the reviews they wrote, the tickets they opened and what they sent back, the newest first. Each of the three is read through its model,
 * which narrows it to the countries of the employee who reads.
 */
final class WhatACustomerSaid
{
    private const LAST = 4;

    /** @return array{counts: array{reviews: int, tickets: int, returns: int}, last: Collection<int, array{kind: string, when: mixed, row: mixed}>} */
    public static function of(User $customer): array
    {
        $reviews = Review::query()->where('customer_id', $customer['id'])->whereNull('delivery_man_id');
        $tickets = SupportTicket::query()->where('customer_id', $customer['id']);
        $returns = RefundRequest::query()->where('customer_id', $customer['id']);

        return [
            'counts' => ['reviews' => $reviews->clone()->count(), 'tickets' => $tickets->clone()->count(), 'returns' => $returns->clone()->count()],
            'last' => Collection::make()
                ->concat(self::tellingWhen(kind: 'review', rows: $reviews->with('product')->latest('id')->limit(self::LAST)->get()))
                ->concat(self::tellingWhen(kind: 'ticket', rows: $tickets->latest('id')->limit(self::LAST)->get()))
                ->concat(self::tellingWhen(kind: 'return', rows: $returns->latest('id')->limit(self::LAST)->get()))
                ->sortByDesc(static fn (array $said): int => Carbon::parse($said['when'])->getTimestamp())
                ->take(self::LAST)
                ->values(),
        ];
    }

    /** @return Collection<int, array{kind: string, when: mixed, row: mixed}> */
    private static function tellingWhen(string $kind, Collection $rows): Collection
    {
        return $rows->toBase()->map(static fn (mixed $row): array => ['kind' => $kind, 'when' => $row['created_at'], 'row' => $row]);
    }
}
