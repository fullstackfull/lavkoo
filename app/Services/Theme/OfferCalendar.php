<?php

namespace App\Services\Theme;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/** The offers a merchant wrote down with their dates: which are on now, which are coming and which are over, on the clock every other moment of a theme is read on. */
final class OfferCalendar
{
    public const NOW = 'now';

    public const COMING = 'coming';

    public const OVER = 'over';

    /** What is on stands before what is coming, and that before what is over. */
    private const ORDER = [self::NOW => 0, self::COMING => 1, self::OVER => 2];

    /** The languages this shop keeps under the name of a country, as dates are written in them. */
    private const LANGUAGES = ['sa' => 'ar', 'ae' => 'ar', 'ks' => 'ar', 'bd' => 'bn', 'in' => 'hi'];

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array{settings: array<string, mixed>}>  $offers
     * @return array<int, array{settings: array<string, mixed>, state: string, when: string}>
     */
    public static function shown(array $settings, array $offers): array
    {
        $dated = array_map(static fn (array $offer): array => $offer + self::momentOf($offer['settings']), $offers);
        if (!($settings['show_over'] ?? false)) {
            $dated = array_filter($dated, static fn (array $offer): bool => $offer['state'] !== self::OVER);
        }
        if (($settings['sort_by'] ?? 'date') === 'date') {
            usort($dated, static fn (array $one, array $other): int => self::placeOf($one) <=> self::placeOf($other));
        }

        return array_values($dated);
    }

    /**
     * The same moments for a client that keeps its own clock: it is sent when they are, and how the shop writes them.
     *
     * @param  array<string, mixed>  $offer
     * @return array{starts_at: ?string, ends_at: ?string, starts_said: ?string, ends_said: ?string}
     */
    public static function asSent(array $offer): array
    {
        [$starts, $ends] = self::datesOf($offer);

        return ['starts_at' => $starts?->toIso8601String(), 'ends_at' => $ends?->toIso8601String(), 'starts_said' => self::said($starts), 'ends_said' => self::said($ends)];
    }

    /** @return array{state: string, when: string} */
    private static function momentOf(array $offer): array
    {
        [$starts, $ends] = self::datesOf($offer);

        return match (true) {
            $ends?->isPast() ?? false => ['state' => self::OVER, 'when' => translate('this_offer_is_over')],
            $starts?->isFuture() ?? false => ['state' => self::COMING, 'when' => translate('coming_on') . ' ' . self::said($starts)],
            default => ['state' => self::NOW, 'when' => $ends === null ? '' : translate('until') . ' ' . self::said($ends)],
        };
    }

    /** @return array{0: int, 1: int} what is on by when it ends, what is coming by when it starts, and what is over with the last of it first */
    private static function placeOf(array $offer): array
    {
        [$starts, $ends] = self::datesOf($offer['settings']);
        $moment = match ($offer['state']) {
            self::COMING => $starts->getTimestamp(),
            self::OVER => -$ends->getTimestamp(),
            default => $ends?->getTimestamp() ?? PHP_INT_MAX,
        };

        return [self::ORDER[$offer['state']], $moment];
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private static function datesOf(array $offer): array
    {
        return array_map(static fn (?string $moment): ?Carbon => $moment === null || $moment === '' ? null : Carbon::parse($moment), [$offer['starts_on'] ?? null, $offer['ends_on'] ?? null]);
    }

    private static function said(?Carbon $moment): ?string
    {
        $locale = App::getLocale();

        return $moment?->locale(self::LANGUAGES[$locale] ?? $locale)->translatedFormat($moment->isCurrentYear() ? 'j F' : 'j F Y');
    }
}
