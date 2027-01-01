<?php

namespace App\Services\Geography\Releases;

use Illuminate\Support\Facades\DB;

/** Counts everything that was set apart in one country of a release, and keeps the first of each kind to be read. */
final class ReleaseProblems
{
    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    public function __construct(private readonly int $releaseId, private readonly string $country)
    {
    }

    public function add(string $problem, ?string $ref, ?string $detail): void
    {
        $this->counts[$problem] = ($this->counts[$problem] ?? 0) + 1;
        if ($this->counts[$problem] <= (int) config('geography.install.problems_kept')) {
            $this->rows[] = [
                'release_id' => $this->releaseId, 'country_code' => $this->country, 'problem' => $problem,
                'ref' => $ref === null ? null : mb_substr($ref, 0, 64), 'detail' => $detail === null ? null : mb_substr($detail, 0, 255),
            ];
        }
    }

    /**
     * What was set apart already when the package was made.
     *
     * @param array{counts?: array<string, int>, rows?: list<array{0: string, 1: string, 2: string|null}>} $before
     */
    public function carry(array $before): void
    {
        foreach ($before['rows'] ?? [] as [$problem, $line, $detail]) {
            $this->add((string) $problem, $line === null ? null : (string) $line, $detail === null ? null : (string) $detail);
        }
        foreach ($before['counts'] ?? [] as $problem => $many) {
            $this->counts[$problem] = max($this->counts[$problem] ?? 0, (int) $many);
        }
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return $this->counts;
    }

    public function save(): void
    {
        DB::table('geo_release_problems')->where('release_id', $this->releaseId)->where('country_code', $this->country)->delete();
        foreach (array_chunk($this->rows, 500) as $some) {
            DB::table('geo_release_problems')->insert($some);
        }
    }
}
