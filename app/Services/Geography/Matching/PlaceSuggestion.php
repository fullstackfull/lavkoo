<?php

namespace App\Services\Geography\Matching;

use App\Models\ProviderCity;

/** A place of the carrier that could be meant, with what speaks for it and against it. There is no score: a person reads the reasons. */
final readonly class PlaceSuggestion
{
    /** @param list<int> $takenBy our places that are linked to it already */
    public function __construct(
        public ProviderCity $row,
        public string $parent,
        public bool $isWrittenTheSame,
        public bool $wasRefused = false,
        public array $takenBy = [],
    ) {
    }

    public function isTaken(): bool
    {
        return $this->takenBy !== [];
    }

    /** @return list<string> keys of what is said about it */
    public function reasons(): array
    {
        return array_values(array_filter([
            $this->isWrittenTheSame ? 'place_name_written_the_same' : 'place_name_only_similar',
            'place_parent_' . $this->parent,
            $this->row->is_selectable === false || $this->row->is_selected === false ? 'place_not_selectable_there' : null,
            $this->isTaken() ? 'place_linked_to_another_of_ours' : null,
            $this->wasRefused ? 'place_was_refused' : null,
        ]));
    }

    /** @return array<int, int|string> the better reasons first; never the order the carrier numbers them in */
    public function rank(): array
    {
        $parents = [ParentsOfAList::CONFIRMED => 0, ParentsOfAList::UNKNOWN => 1, ParentsOfAList::UNPLACEABLE => 2, ParentsOfAList::CONTRADICTED => 3];

        return [(int) $this->wasRefused, $parents[$this->parent] ?? 2, (int) !$this->isWrittenTheSame, (int) $this->isTaken(), (string) $this->row->external_id];
    }
}
