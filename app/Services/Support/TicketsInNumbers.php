<?php

namespace App\Services\Support;

use App\Models\SupportTicket;

/** How many tickets there are by where they stand and by how urgent they are, of the markets the employee reads. */
final class TicketsInNumbers
{
    public const URGENCIES = ['urgent', 'high', 'medium', 'low'];

    public const STATES = ['open', 'close'];

    /**
     * Each figure says how many lines its own choice would list beside the other choice that is made.
     *
     * @return array{states: array<string, int>, urgencies: array<string, int>}
     */
    public static function beside(?string $state, ?string $urgency): array
    {
        $rows = SupportTicket::query()->toBase()->selectRaw('LOWER(status) as state, LOWER(priority) as urgency, COUNT(*) as many')->groupByRaw('LOWER(status), LOWER(priority)')->get();
        $ofUrgency = in_array($urgency, self::URGENCIES, true) ? $rows->where('urgency', $urgency) : $rows;
        $ofState = in_array($state, self::STATES, true) ? $rows->where('state', $state) : $rows;

        return [
            'states' => ['all' => (int) $ofUrgency->sum('many')] + array_combine(self::STATES, array_map(static fn (string $one): int => (int) $ofUrgency->where('state', $one)->sum('many'), self::STATES)),
            'urgencies' => ['all' => (int) $ofState->sum('many')] + array_combine(self::URGENCIES, array_map(static fn (string $one): int => (int) $ofState->where('urgency', $one)->sum('many'), self::URGENCIES)),
        ];
    }
}
