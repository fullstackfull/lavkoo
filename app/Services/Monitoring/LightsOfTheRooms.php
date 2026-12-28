<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\DB;

/** The light on the door of each room of the machine house: what the measured signals say of it. A room nothing measures has no light. */
final class LightsOfTheRooms
{
    private const ROOM_OF_A_SIGNAL = [
        'availability' => 'requests',
        'latency' => 'requests',
        'database' => 'database',
        'cpu' => 'server',
        'memory' => 'server',
        'disk' => 'storage',
        'queue' => 'queues',
        'scheduler' => 'scheduler',
        'redis' => 'redis',
        'dependencies' => 'integrations',
        'errors' => 'errors',
    ];

    public static function roomOf(string $signal): string
    {
        return self::ROOM_OF_A_SIGNAL[$signal] ?? 'overview';
    }

    /**
     * @param  array<int, array<string, mixed>>  $signals  the signals of HealthScoreService
     * @return array<string, string> room => healthy | degraded | critical, the worst of its signals
     */
    public function of(array $signals): array
    {
        $scores = [];
        foreach ($signals as $signal) {
            $room = self::ROOM_OF_A_SIGNAL[$signal['key']] ?? null;
            if ($room !== null && $signal['measured'] && $signal['score'] !== null) {
                $scores[$room] = min($scores[$room] ?? 100, $signal['score']);
            }
        }

        $lights = array_map(static fn (int $score): string => match (true) {
            $score <= 25 => 'critical',
            $score <= 50 => 'degraded',
            default => 'healthy',
        }, $scores);

        $incidents = $this->openIncidents();

        return $incidents === null ? $lights : ['incidents' => $incidents > 0 ? 'critical' : 'healthy'] + $lights;
    }

    private function openIncidents(): ?int
    {
        try {
            return DB::connection(config('monitoring.connection', 'monitoring'))->table('monitoring_incidents')
                ->whereIn('status', ['open', 'investigating', 'monitoring'])->count();
        } catch (\Throwable) {
            return null; // a shop without the store of the monitoring has no incidents to speak of, and the page says that elsewhere
        }
    }
}
