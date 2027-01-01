<?php

namespace App\Services\Geography\Works;

use App\Enums\Geography\DirectoryWorkKind;
use App\Enums\Geography\DirectoryWorkState;
use App\Services\Geography\Coverage\Coverage;
use App\Services\Geography\Package\CutPackageException;
use App\Services\Geography\Releases\AnotherRunException;
use App\Services\Geography\Releases\CountryFigures;
use App\Services\Geography\Releases\CountryState;
use App\Services\Geography\Releases\DirectoryReleases;
use App\Services\Geography\Releases\OneAtATime;
use App\Services\Geography\Releases\PackageShelf;
use App\Services\Geography\Sources\PackageOfGeoNames;
use App\Services\Geography\Uploads\PackageOfAFile;
use App\Services\Geography\Uploads\ShelfOfUploads;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * What was asked for in the panel or by the month, done one after the other by a command of the schedule and never while a page waits. A run that is cut is gone
 * on with by the next minute: files that were fetched, a package that was built and countries that were published are not done again.
 *
 * The world goes in country by country, and only a country that loses many places waits. One country and a file are counted first and wait for a person.
 */
final class DirectoryWorks
{
    private const MOST_TRIES = 5;

    public function __construct(
        private readonly PackageOfGeoNames $geoNames,
        private readonly PackageOfAFile $ofAFile,
        private readonly ShelfOfUploads $uploads,
        private readonly PackageShelf $shelf,
        private readonly DirectoryReleases $releases,
        private readonly OneAtATime $lock,
        private readonly Coverage $coverage,
        private readonly CountryFigures $figures,
    ) {
    }

    /**
     * @param list<string>|null $countries
     * @param array<string, mixed> $about
     * @return int the same number for the same wish while it is open
     */
    public function ask(DirectoryWorkKind $kind, ?array $countries = null, array $about = [], ?int $by = null): int
    {
        if ($kind === DirectoryWorkKind::Missing) {
            $countries = $this->coverage->lacking();
            if ($countries === []) {
                DB::table('geo_countries')->exists() ? throw new InvalidArgumentException('no_country_lacks_a_level') : [$kind, $countries] = [DirectoryWorkKind::World, null];
            }
        }
        $countries = $countries === null ? null : json_encode(array_values($countries));
        $about = $about === [] ? null : json_encode($about, JSON_UNESCAPED_UNICODE);

        return DB::transaction(static function () use ($kind, $countries, $about, $by): int {
            $standing = DB::table('geo_works')->where('kind', $kind->value)->whereIn('state', DirectoryWorkState::open())->lockForUpdate()->get(['id', 'countries', 'about'])
                ->first(static fn (object $work): bool => json_decode($work->countries ?? 'null') === json_decode($countries ?? 'null') && json_decode($work->about ?? 'null', true) === json_decode($about ?? 'null', true));

            return (int) ($standing?->id ?? DB::table('geo_works')->insertGetId(['kind' => $kind->value, 'countries' => $countries, 'about' => $about, 'asked_by' => $by, 'created_at' => now(), 'updated_at' => now()]));
        });
    }

    /** A person has seen what would change and lets it be published. */
    public function approve(int $workId, int $by): bool
    {
        return DB::table('geo_works')->where('id', $workId)->where('state', DirectoryWorkState::Looked->value)
            ->update(['state' => DirectoryWorkState::Waiting->value, 'approved_by' => $by, 'tries' => 0, 'updated_at' => now()]) === 1;
    }

    /** What is published stays published; the rest is left. */
    public function stop(int $workId): bool
    {
        return DB::table('geo_works')->where('id', $workId)->whereIn('state', [...DirectoryWorkState::open(), DirectoryWorkState::Looked->value])
            ->update(['state' => DirectoryWorkState::Stopped->value, 'finished_at' => now(), 'updated_at' => now()]) === 1;
    }

    public function resume(int $workId): bool
    {
        return DB::table('geo_works')->where('id', $workId)->whereIn('state', [DirectoryWorkState::Stopped->value, DirectoryWorkState::Failed->value])
            ->update(['state' => DirectoryWorkState::Waiting->value, 'tries' => 0, 'problem' => null, 'finished_at' => null, 'updated_at' => now()]) === 1;
    }

    public function hasSomethingToDo(): bool
    {
        return DB::table('geo_works')->whereIn('state', DirectoryWorkState::open())->exists() || $this->figures->someAreOld();
    }

    /** Does what is open, the oldest first. @param int|null $seconds no further work is begun after them */
    public function goOn(?int $seconds = null): int
    {
        $until = $seconds === null ? INF : microtime(true) + $seconds;
        try {
            return $this->lock->run(function () use ($until): int {
                $done = 0;
                while (microtime(true) < $until && ($work = DB::table('geo_works')->whereIn('state', DirectoryWorkState::open())->orderBy('id')->first()) !== null) {
                    if (!$this->work($work)) {
                        break;
                    }
                    $done++;
                }
                $this->figures->renew();

                return $done;
            }, 'works');
        } catch (AnotherRunException) {
            return 0;
        }
    }

    private function work(object $work): bool
    {
        if ($work->tries >= self::MOST_TRIES) {
            $this->end($work->id, DirectoryWorkState::Failed, 'cut_too_often');

            return true;
        }
        $this->write($work->id, ['tries' => $work->tries + 1, 'heard_at' => now()]);
        try {
            match (DirectoryWorkKind::from($work->kind)) {
                DirectoryWorkKind::World, DirectoryWorkKind::Missing => $this->install($work->id, $this->release($work), isApproved: false, by: null),
                DirectoryWorkKind::Country, DirectoryWorkKind::File => $work->approved_by === null ? $this->look($work->id, $this->release($work)) : $this->install($work->id, $this->release($work), isApproved: true, by: (int) $work->approved_by),
                DirectoryWorkKind::Restore => $this->restore($work),
            };
        } catch (AnotherRunException) {
            $this->write($work->id, ['tries' => $work->tries]);

            return false;
        } catch (WorkStoppedException) {
            return true;
        } catch (InvalidArgumentException|RuntimeException $refusal) {
            report($refusal);
            $this->end($work->id, DirectoryWorkState::Failed, $refusal->getMessage());
        } catch (Throwable $fault) {
            report($fault);
            $this->end($work->id, DirectoryWorkState::Failed, class_basename($fault));
        }

        return true;
    }

    /** The release of this work, built where there is none yet. */
    private function release(object $work): int
    {
        if ($work->release_id !== null) {
            return (int) $work->release_id;
        }
        $this->write($work->id, ['state' => DirectoryWorkState::Building->value, 'done' => 0]);
        $countries = json_decode($work->countries ?? '[]', true) ?? [];
        $about = json_decode($work->about ?? '[]', true) ?? [];
        $built = 0;
        $tell = function () use ($work, &$built): void {
            $this->write($work->id, ['done' => ++$built, 'heard_at' => now()]);
            $this->askWhetherItWasStopped($work->id);
        };
        $path = match (DirectoryWorkKind::from($work->kind)) {
            DirectoryWorkKind::Country => $this->geoNames->build(country: $countries[0] ?? '', tell: $tell),
            DirectoryWorkKind::File => $this->ofAFile->make(file: $this->uploads->open((string) ($about['mark'] ?? '')), map: $about['map'] ?? [], said: $about['said'] ?? []),
            default => $this->geoNames->build(only: $countries, tell: $tell),
        };
        $releaseId = $this->shelf->enter($path, $work->kind, $work->asked_by === null ? null : (int) $work->asked_by);
        $this->write($work->id, ['release_id' => $releaseId, 'tries' => 0]);
        unlink($path);
        @unlink("{$path}.sha256");
        if ($work->kind === DirectoryWorkKind::File->value) {
            $this->uploads->forget((string) $about['mark']);
        }

        return $releaseId;
    }

    private function look(int $workId, int $releaseId): void
    {
        $countries = $this->countries($releaseId);
        $this->write($workId, ['state' => DirectoryWorkState::Installing->value, 'done' => 0, 'out_of' => count($countries)]);
        foreach ($countries as $place => $country) {
            $this->askWhetherItWasStopped($workId);
            $this->releases->preview($releaseId, $country);
            $this->write($workId, ['done' => $place + 1, 'heard_at' => now()]);
        }
        $this->end($workId, DirectoryWorkState::Looked);
    }

    private function install(int $workId, int $releaseId, bool $isApproved, ?int $by): void
    {
        $countries = $this->countries($releaseId);
        $done = 0;
        $this->write($workId, ['state' => DirectoryWorkState::Installing->value, 'done' => 0, 'out_of' => count($countries)]);
        $states = $this->releases->install(releaseId: $releaseId, countries: $countries, approvedBy: $by, isApproved: $isApproved, tell: function () use ($workId, &$done): void {
            // A country that went in is a step forward, so a run cut in a later one counts its tries anew.
            $this->write($workId, ['done' => ++$done, 'heard_at' => now(), 'tries' => 1]);
            $this->askWhetherItWasStopped($workId);
        });
        $notIn = array_keys(array_filter($states, static fn (string $state): bool => $state !== CountryState::Published->value));
        $this->end($workId, $notIn === [] ? DirectoryWorkState::Finished : ($isApproved ? DirectoryWorkState::Failed : DirectoryWorkState::Looked), $notIn === [] ? null : 'some_countries_wait: ' . implode(', ', array_slice($notIn, 0, 40)));
    }

    private function restore(object $work): void
    {
        $this->write($work->id, ['state' => DirectoryWorkState::Installing->value]);
        $this->releases->restore((string) (json_decode($work->countries, true)[0] ?? ''), (string) (json_decode($work->about, true)['source'] ?? ''), $work->asked_by === null ? null : (int) $work->asked_by);
        $this->end($work->id, DirectoryWorkState::Finished);
    }

    /** @return list<string> those of the release that are not in the directory yet */
    private function countries(int $releaseId): array
    {
        return DB::table('geo_release_countries')->where('release_id', $releaseId)->whereNotIn('state', [CountryState::Published->value, CountryState::Replaced->value])->orderBy('country_code')->pluck('country_code')->all();
    }

    private function askWhetherItWasStopped(int $workId): void
    {
        if (DB::table('geo_works')->where('id', $workId)->value('state') === DirectoryWorkState::Stopped->value) {
            throw new WorkStoppedException();
        }
    }

    private function end(int $workId, DirectoryWorkState $state, ?string $problem = null): void
    {
        $this->write($workId, ['state' => $state->value, 'problem' => $problem === null ? null : mb_substr($problem, 0, 500), 'finished_at' => $state === DirectoryWorkState::Looked ? null : now()]);
    }

    /** @param array<string, mixed> $columns */
    private function write(int $workId, array $columns): void
    {
        DB::table('geo_works')->where('id', $workId)->where('state', '<>', DirectoryWorkState::Stopped->value)->update($columns + ['updated_at' => now()]);
    }
}
