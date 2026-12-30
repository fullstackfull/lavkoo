<?php

namespace App\Services\Audit;

use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The newest tie of the audit trail, written each night where whoever changes the database does not reach: the log of the day, and the folder and the outside
 * storage of the backups where the shop has named them. A trail begun anew no longer fits what was written there.
 */
final class TiesKeptOutside
{
    public const LOG = 'audit_ties';

    public function __construct(private readonly MonitoringSettings $settings)
    {
    }

    /** @return list<string> where it was written */
    public function keep(object $tie): array
    {
        $accepted = $this->accepted();
        // Said again with each tie, because the logs of old days are thrown away.
        $line = "tie {$tie->id} of {$this->shop()} up to line {$tie->up_to_line} {$tie->seal}" . ($accepted->isEmpty() ? '' : " (lines without a seal accepted: {$accepted})");
        $places = $this->write(line: $line);

        $disk = (string) config('monitoring.backup.outside_disk', 'backup_outside');
        if (filter_var($this->settings->get(key: 'backup.outside', default: false), FILTER_VALIDATE_BOOLEAN) && config("filesystems.disks.{$disk}") !== null) {
            $places = [...$places, ...$this->tried(place: $disk, write: fn () => Storage::disk($disk)->put(
                "audit-ties-{$this->shop()}-" . now()->toDateString() . '.txt',
                "{$line}\n",
            ))];
        }

        return $places;
    }

    /** From here on the ties written before are not asked for, and these lines, and no others, may be without a seal. */
    public function beginAnew(LineNumbers $accepted): void
    {
        $this->write(line: "the ties of {$this->shop()} begin anew (lines without a seal accepted: {$accepted})");
    }

    public function accepted(): LineNumbers
    {
        return $this->said()['accepted'];
    }

    /** What the files of this server say; the outside storage is for a person to look at. @return array<int, string> the seal of each tie by its number */
    public function all(): array
    {
        return array_column($this->said()['ties'], 'seal', 'number');
    }

    /** The last line that a tie kept outside speaks for. */
    public function reach(): int
    {
        return max([0, ...array_column($this->said()['ties'], 'up_to_line')]);
    }

    /** @return array{ties: array<int, array{number: int, up_to_line: int, seal: string}>, accepted: LineNumbers} */
    private function said(): array
    {
        $shop = preg_quote($this->shop(), '~');
        $ties = [];
        $accepted = null;
        foreach ([glob($this->logs()) ?: [], array_filter([$this->fileInTheFolder()], is_file(...))] as $files) {
            $here = [];
            $acceptedHere = null;
            foreach ($files as $file) {
                foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                    if (preg_match("~the ties of {$shop} begin anew~", $line) === 1) {
                        $here = [];
                    } elseif (preg_match("~tie (\d+) of {$shop} up to line (\d+) (\S+)~", $line, $tie) === 1) {
                        $here[(int) $tie[1]] = ['number' => (int) $tie[1], 'up_to_line' => (int) $tie[2], 'seal' => $tie[3]];
                    }
                    // The last word counts and nothing is added up: an older copy of the database has other lines under these numbers.
                    if (preg_match("~of {$shop} .*\(lines without a seal accepted: ([^)]+)\)~", $line, $numbers) === 1) {
                        $acceptedHere = LineNumbers::read(text: $numbers[1]);
                    }
                }
            }
            $ties += $here;
            $accepted ??= $acceptedHere;
        }

        return ['ties' => $ties, 'accepted' => $accepted ?? LineNumbers::of(numbers: [])];
    }

    /** @return list<string> */
    private function write(string $line): array
    {
        $folder = $this->fileInTheFolder();

        return [
            ...$this->tried(place: 'storage/logs', write: static fn () => Log::channel(self::LOG)->info($line)),
            ...($folder === null ? [] : $this->tried(place: $folder, write: static fn () => file_put_contents($folder, '[' . now()->toDateTimeString() . "] {$line}\n", FILE_APPEND | LOCK_EX))),
        ];
    }

    /** A place that cannot be written to is told in the log and does not keep the check from ending. @return list<string> */
    private function tried(string $place, callable $write): array
    {
        try {
            $written = $write() !== false;
        } catch (\Throwable) {
            $written = false;
        }
        $written || Log::warning('audit_trail.tie_was_not_kept', ['place' => $place]);

        return $written ? [$place] : [];
    }

    private function fileInTheFolder(): ?string
    {
        $folder = rtrim(trim((string) $this->settings->get(key: 'backup.directory')), '/');

        return $folder === '' || !is_dir($folder) ? null : "{$folder}/audit-ties-{$this->shop()}.txt";
    }

    private function logs(): string
    {
        $path = (string) config('logging.channels.' . self::LOG . '.path');

        return substr($path, 0, -4) . '-*.log';
    }

    /** The name of its database: several shops of one hosting account may name one folder. */
    private function shop(): string
    {
        return Str::slug((string) DB::connection()->getDatabaseName()) ?: 'shop';
    }
}
