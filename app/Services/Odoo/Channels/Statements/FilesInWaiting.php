<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Services\Odoo\Channels\NotTaken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Keeps a file between its preview and the moment a person takes it, out of reach of the web, for its own employee and one day at most. */
final class FilesInWaiting
{
    private const FOLDER = 'settlements-in-waiting';

    private const HOURS = 24;

    /** @param array<string, mixed> $told */
    public function put(int $source, string $file, string $name, array $told, ?int $by): string
    {
        $this->clearOldOnes();
        $token = Str::random(40);
        Storage::disk('local')->put($this->pathOf($token), (string) file_get_contents($file));
        Cache::put($this->keyOf($token), ['source' => $source, 'name' => $name, 'told' => $told, 'by' => $by], now()->addHours(self::HOURS));

        return $token;
    }

    /**
     * @return array{file: string, name: string, told: array<string, mixed>}
     * @throws NotTaken
     */
    public function get(string $token, int $source, ?int $by): array
    {
        $kept = preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? Cache::get($this->keyOf($token)) : null;
        if ($kept === null || $kept['source'] !== $source || $kept['by'] !== $by || !Storage::disk('local')->exists($this->pathOf($token))) {
            throw new NotTaken(translate('this_file_waits_no_more_choose_it_again'));
        }

        return ['file' => Storage::disk('local')->path($this->pathOf($token)), 'name' => $kept['name'], 'told' => $kept['told']];
    }

    public function forget(string $token): void
    {
        Storage::disk('local')->delete($this->pathOf($token));
        Cache::forget($this->keyOf($token));
    }

    private function clearOldOnes(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::FOLDER) as $path) {
            if ($disk->lastModified($path) < now()->subHours(self::HOURS)->getTimestamp()) {
                $disk->delete($path);
            }
        }
    }

    private function pathOf(string $token): string
    {
        return self::FOLDER . '/' . $token;
    }

    private function keyOf(string $token): string
    {
        return 'settlement-in-waiting:' . $token;
    }
}
