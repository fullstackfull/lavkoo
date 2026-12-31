<?php

namespace App\Services\Profiles\Credit;

use Illuminate\Support\Collection;

/** The people beside each other as a file: a line for each person, and a column of its own for every currency, because no two are ever added. */
class PeopleComparedSheet
{
    /** @return list<string> */
    public function headings(Collection $people): array
    {
        return [
            translate('name'), translate('type'), translate('times_a_link_was_opened'), translate('orders'), translate('orders_with_something_given_back'), translate('new_customers'), translate('customers_who_came_back'),
            ...array_map(static fn (string $currency): string => translate('paid_for_the_products') . " ($currency)", PeopleCompared::currencies($people, 'sales')),
            ...array_map(static fn (string $currency): string => translate('what_they_earned') . " ($currency)", PeopleCompared::currencies($people, 'earned')),
        ];
    }

    /** @return iterable<list<mixed>> */
    public function rows(Collection $people, int $least): iterable
    {
        [$sold, $earned] = [PeopleCompared::currencies($people, 'sales'), PeopleCompared::currencies($people, 'earned')];
        $told = static fn (int|string $figure): int|string => $figure === PeopleCompared::FEW ? translate('fewer_than') . " $least" : $figure;
        foreach ($people as $one) {
            yield [
                $one['name'], $one['type'], $one['openings'] ?? translate('nobody_counts_them'), $one['orders'], $one['back'], $told($one['new']), $told($one['again']),
                ...array_map(static fn (string $currency): string => amountForAFile(amount: $one['sales'][$currency] ?? 0, currencyCode: $currency), $sold),
                ...array_map(static fn (string $currency): string => amountForAFile(amount: $one['earned'][$currency] ?? 0, currencyCode: $currency), $earned),
            ];
        }
    }
}
