<?php

namespace App\Services\Geography\Releases;

use App\Services\Geography\Directory\PlaceReader;
use App\Services\Geography\Package\CutPackageException;
use App\Services\Geography\Package\Package;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Brings a package into the directory, country by country. Each country is published whole or stays as it was; what was published is not done again, so a run
 * that was cut goes on with the next country. The panel, the commands and the schedule all come through here.
 */
final class DirectoryReleases
{
    public function __construct(
        private readonly PackageShelf $shelf,
        private readonly Sources $sources,
        private readonly CountryStage $stage,
        private readonly CountryCheck $check,
        private readonly CountryPublisher $publisher,
        private readonly OneAtATime $lock,
        private readonly PlaceReader $reader,
        private readonly CountryFigures $figures,
    ) {
    }

    /**
     * @param list<string>|null $countries null for all of the package
     * @param int|null $approvedBy who looked at the differences and let the country be published all the same
     * @param (callable(string, string, array<string, int>, float): void)|null $tell
     * @param int|null $seconds no further country is begun after them; the same call again goes on
     * @return array<string, string> country => state, without those it did not come to
     */
    public function install(int $releaseId, ?array $countries = null, ?int $approvedBy = null, bool $isApproved = false, ?callable $tell = null, ?int $seconds = null): array
    {
        return $this->lock->run(function () use ($releaseId, $countries, $approvedBy, $isApproved, $tell, $seconds): array {
            $until = $seconds === null ? INF : microtime(true) + $seconds;
            $package = $this->shelf->open($releaseId);
            $states = [];
            foreach ($this->countriesOf($package, $countries) as $country) {
                $began = microtime(true);
                if ($began > $until) {
                    break;
                }
                $row = $this->row($releaseId, $country);
                if ($row->state !== CountryState::Published->value) {
                    $this->bring($package, $releaseId, $country, publish: true, isApproved: $isApproved, approvedBy: $approvedBy);
                    $row = $this->row($releaseId, $country);
                }
                $states[$country] = $row->state;
                if ($tell !== null) {
                    $tell($country, $row->state, json_decode($row->counts ?? '[]', true), microtime(true) - $began);
                }
            }
            $this->finish($releaseId);

            return $states;
        });
    }

    /** What a country would become, without changing it. @return array<string, int> */
    public function preview(int $releaseId, string $country): array
    {
        return $this->lock->run(function () use ($releaseId, $country): array {
            $package = $this->shelf->open($releaseId);
            $this->countriesOf($package, [$country]);
            $this->bring($package, $releaseId, $country, publish: false);

            return json_decode($this->row($releaseId, $country)->counts ?? '[]', true);
        });
    }

    /** Takes a country back to the release it stood on before. Places that came since are put away and keep their numbers. */
    public function restore(string $country, string $sourceCode, ?int $by = null): string
    {
        return $this->lock->run(function () use ($country, $sourceCode, $by): string {
            $standing = $this->standing($country, $sourceCode);
            if ($standing === null) {
                throw new InvalidArgumentException('This country was never published from this source.');
            }
            if ($standing->previous_id === null) {
                if (!$this->isPart($standing->manifest)) {
                    throw new InvalidArgumentException('This is the first release of this country; there is none before it.');
                }
                $this->withdraw($standing, $country, $by);

                return CountryState::Replaced->value;
            }

            $this->bring($this->shelf->open((int) $standing->previous_id), (int) $standing->previous_id, $country, publish: true, isApproved: true, approvedBy: $by, isReturn: true);

            return $this->row((int) $standing->previous_id, $country)->state;
        });
    }

    private function bring(Package $package, int $releaseId, string $country, bool $publish, bool $isApproved = false, ?int $approvedBy = null, bool $isReturn = false): void
    {
        $began = microtime(true);
        $sourceCode = $package->manifest['source'];
        $sourceId = $this->sources->number($sourceCode, $package->manifest['sources'][$sourceCode] ?? null);
        $isWhole = ($package->manifest['covers'] ?? 'whole') === 'whole';
        $problems = new ReleaseProblems($releaseId, $country);
        $problems->carry($package->manifest['countries'][$country]['problems'] ?? []);
        $standing = $this->standing($country, $sourceCode);

        if ($publish && $isWhole && $standing !== null && (int) $standing->release_id !== $releaseId && $standing->fingerprint === $package->fingerprintOf($country)) {
            $counts = ['same' => $package->file($country, 'places')['rows'], 'new' => 0, 'changed' => 0, 'missing' => 0];
            $this->takeOver($releaseId, $country, $standing, $counts, $approvedBy, $began, $isWhole, $standing->previous_id);
            DB::table('geo_countries')->where('code', $country)->update(['release_id' => $releaseId, 'released_at' => now(), 'updated_at' => now()]);

            return;
        }

        $this->mark($releaseId, $country, ['claimed_at' => now(), 'problem' => null]);
        try {
            $rows = $this->stage->stage($package, $country, $problems);
            $counts = $this->check->compare($country, $sourceId, $isWhole, $problems);
            $reason = $this->check->reasonToHold($counts, $rows);
            $this->mark($releaseId, $country, [
                'state' => $reason === null ? CountryState::Staged->value : CountryState::Held->value, 'rows_staged' => $rows, 'problem' => $reason,
                'counts' => json_encode($counts + ['set_apart' => $problems->counts()]),
            ]);
            if ($publish && ($reason === null || ($isApproved && $reason !== 'empty'))) {
                $this->publisher->publish($package, $country, $releaseId, $sourceId, $isWhole, $package->manifest['countries'][$country], $counts, $problems);
                $this->takeOver($releaseId, $country, $standing, $counts + ['set_apart' => $problems->counts()], $approvedBy, $began, $isWhole, $isReturn ? null : $standing?->release_id);
                $this->figures->count($country);
            }
            $problems->save();
            $this->stage->clear($country);
        } catch (CutPackageException $cut) {
            $this->mark($releaseId, $country, ['state' => CountryState::Failed->value, 'problem' => mb_substr($cut->getMessage(), 0, 500), 'claimed_at' => null]);
        } catch (Throwable $fault) {
            $this->mark($releaseId, $country, ['state' => CountryState::Failed->value, 'problem' => class_basename($fault), 'claimed_at' => null]);

            throw $fault;
        } finally {
            $this->reader->forget();
        }
    }

    /** @param array<string, mixed> $counts */
    private function takeOver(int $releaseId, string $country, ?object $standing, array $counts, ?int $approvedBy, float $began, bool $isWhole, ?int $previousId): void
    {
        DB::transaction(function () use ($releaseId, $country, $standing, $counts, $approvedBy, $began, $isWhole, $previousId): void {
            if ($isWhole && $standing !== null && (int) $standing->release_id !== $releaseId) {
                $this->mark((int) $standing->release_id, $country, ['state' => CountryState::Replaced->value]);
            }
            $this->mark($releaseId, $country, [
                'state' => CountryState::Published->value, 'counts' => json_encode($counts), 'approved_by' => $approvedBy, 'seconds' => (int) round(microtime(true) - $began),
                'previous_id' => $isWhole && $previousId !== $releaseId ? $previousId : null, 'published_at' => now(), 'claimed_at' => null, 'problem' => null,
            ]);
        });
    }

    private function withdraw(object $standing, string $country, ?int $by): void
    {
        $this->stage->clear($country);
        $this->publisher->withdraw($country, (int) $standing->release_id, $this->sources->number($standing->source_code));
        $this->mark((int) $standing->release_id, $country, ['state' => CountryState::Replaced->value, 'approved_by' => $by]);
        $this->figures->count($country);
        $this->reader->forget();
    }

    private function standing(string $country, string $sourceCode): ?object
    {
        return DB::table('geo_release_countries as c')->join('geo_releases as r', 'r.id', '=', 'c.release_id')->where('c.country_code', $country)->where('c.state', CountryState::Published->value)
            ->where('r.source_code', $sourceCode)->orderByDesc('c.published_at')->orderByDesc('c.id')->first(['c.release_id', 'c.previous_id', 'c.fingerprint', 'r.source_code', 'r.manifest']);
    }

    private function isPart(?string $manifest): bool
    {
        return (json_decode((string) $manifest, true)['covers'] ?? 'whole') !== 'whole';
    }

    /**
     * @param list<string>|null $wanted
     * @return list<string>
     */
    private function countriesOf(Package $package, ?array $wanted): array
    {
        $there = $package->countries();
        $lacking = array_diff($wanted ?? [], $there);
        if ($lacking !== []) {
            throw new InvalidArgumentException('The package holds nothing of ' . implode(', ', $lacking) . '.');
        }

        return $wanted ?? $there;
    }

    private function row(int $releaseId, string $country): object
    {
        return DB::table('geo_release_countries')->where('release_id', $releaseId)->where('country_code', $country)->first();
    }

    /** @param array<string, mixed> $columns */
    private function mark(int $releaseId, string $country, array $columns): void
    {
        DB::table('geo_release_countries')->where('release_id', $releaseId)->where('country_code', $country)->update($columns + ['updated_at' => now()]);
    }

    private function finish(int $releaseId): void
    {
        $isOpen = DB::table('geo_release_countries')->where('release_id', $releaseId)->whereIn('state', [CountryState::Waiting->value, CountryState::Staged->value, CountryState::Held->value, CountryState::Failed->value])->exists();
        DB::table('geo_releases')->where('id', $releaseId)->update(['state' => $isOpen ? 'open' : 'finished', 'finished_at' => $isOpen ? null : now(), 'updated_at' => now()]);
        if (!$isOpen) {
            $this->shelf->clear();
        }
    }
}
