<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceStatus;

/** The rows a place is found by. One for each way a name is looked for, whichever languages share it. */
final class PlaceKeys
{
    /** Opens by its number only. */
    public const NOT_OFFERED = 0;

    /** Found where its level is asked for by name. */
    public const WALKED_THROUGH = 1;

    public const CHOSEN = 2;

    /**
     * @param iterable<string> $names
     * @return list<array<string, mixed>>
     */
    public static function rows(int $placeId, string $country, string $status, bool $isSelectable, int $weight, iterable $names): array
    {
        $whole = [];
        $tails = [];
        foreach ($names as $name) {
            $key = PlaceText::key($name);
            if ($key === '') {
                continue;
            }
            $whole[$key] = true;
            foreach (PlaceText::tails($name) as $tail) {
                $tails[$tail] = true;
            }
        }

        $offered = match (true) {
            $status !== PlaceStatus::Active->value => self::NOT_OFFERED,
            $isSelectable => self::CHOSEN,
            default => self::WALKED_THROUGH,
        };

        $rows = [];
        foreach ($whole + array_diff_key($tails, $whole) as $key => $ignored) {
            $rows[] = [
                'country_code' => $country, 'search_key' => (string) $key, 'place_id' => $placeId,
                'is_whole' => isset($whole[$key]) ? 1 : 0, 'offered' => $offered, 'weight' => $weight,
            ];
        }

        return $rows;
    }
}
