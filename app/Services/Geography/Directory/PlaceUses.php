<?php

namespace App\Services\Geography\Directory;

use App\Services\Geography\Contracts\TellsWhereAPlaceIsUsed;
use Illuminate\Container\Attributes\Tag;

/** Adds up what every part of the shop says it keeps of a place. */
final class PlaceUses
{
    public const TAG = 'geography.uses';

    /** @param iterable<TellsWhereAPlaceIsUsed> $users */
    public function __construct(#[Tag(self::TAG)] private readonly iterable $users)
    {
    }

    /**
     * @param list<int> $placeIds
     * @return array<string, int> what uses them => how many
     */
    public function of(array $placeIds): array
    {
        $uses = [];
        foreach ($this->users as $user) {
            $uses[$user->what()] = ($uses[$user->what()] ?? 0) + array_sum($user->count($placeIds));
        }

        return array_filter($uses);
    }

    /**
     * @param list<int> $placeIds
     * @return array<int, true>
     */
    public function used(array $placeIds): array
    {
        $used = [];
        foreach ($this->users as $user) {
            foreach ($user->count($placeIds) as $id => $many) {
                if ($many > 0) {
                    $used[$id] = true;
                }
            }
        }

        return $used;
    }
}
