<?php

namespace App\Services\Reports;

/** The period a statement covers, in the language of who reads it: the choice of the list ("this_year"), two chosen days, or a part of the report's period ("January-2026"). */
final class PeriodInWords
{
    public static function of(string $period, ?string $from = null, ?string $to = null): string
    {
        [$first, $last] = [ReportWindow::dayOf(value: $from), ReportWindow::dayOf(value: $to)];

        if ($period !== 'custom_date' || $first === null || $last === null) {
            return translateIfKnown(str_replace('_', ' ', PlaceInWords::of(place: $period)));
        }

        return strtr(translate('from_one_day_to_another'), [
            ':from' => dateForItsReaders(date: $first, format: 'j F Y'),
            ':to' => dateForItsReaders(date: $last, format: 'j F Y'),
        ]);
    }
}
