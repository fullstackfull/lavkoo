<?php

namespace App\Services\Backup;

use App\Services\AuditLogger;
use App\Services\Monitoring\EventLog;
use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Support\Carbon;

/**
 * Where the shop puts its own copies, when, and for how long. Off until a folder is named.
 *
 * What the panel keeps wins over the BACKUP_* lines of `.env`. The key and the access to the outside disk stand in `.env` alone, so a copy of the
 * database never carries what opens it.
 */
class BackupPlan
{
    /** Folders web servers commonly hand out: a copy does not belong anywhere below one. */
    private const SERVED_FOLDERS = ['public_html', 'htdocs', 'httpdocs', 'public', 'html'];

    /** Folders that are handed out themselves on some servers and on others only hold the accounts (/var/www/vhosts/<domain>/…). */
    private const PERHAPS_SERVED_FOLDERS = ['www', 'web', 'httpd'];

    /** The one lack that stops no copy: it is taken here and stands here alone. */
    private const NO_ACCESS_OUTSIDE = 'the_access_to_the_outside_storage_is_missing';

    public const MAX_DAYS = 365;

    public function __construct(
        private readonly MonitoringSettings $settings,
        private readonly AuditLogger $audit,
        private readonly EventLog $events,
    ) {
    }

    public function directory(): ?string
    {
        $directory = trim((string) $this->settings->get(key: 'backup.directory'));

        return $directory === '' ? null : (rtrim($directory, '/') ?: '/');
    }

    public function keepDays(): int
    {
        return min(self::MAX_DAYS, max(1, (int) $this->settings->get(key: 'backup.keep_days', default: 14)));
    }

    public function hour(): int
    {
        return min(23, max(0, (int) $this->settings->get(key: 'backup.hour', default: 3)));
    }

    public function goesOutside(): bool
    {
        return filter_var($this->settings->get(key: 'backup.outside', default: false), FILTER_VALIDATE_BOOLEAN);
    }

    public function outsideDisk(): string
    {
        return (string) config('monitoring.backup.outside_disk', 'backup_outside');
    }

    /** The key a copy is locked with, 32 bytes, or null while none is written in `.env` or what is written is no key. */
    public function key(): ?string
    {
        $written = (string) config('monitoring.backup.key');
        $key = base64_decode(str_starts_with($written, 'base64:') ? substr($written, 7) : '', true);

        return $key !== false && strlen($key) === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES ? $key : null;
    }

    public function isOn(): bool
    {
        return $this->directory() !== null;
    }

    public function isReady(): bool
    {
        return $this->isOn() && array_diff($this->lacks(), [self::NO_ACCESS_OUTSIDE]) === [];
    }

    /** @return list<string> what stands between a named folder and a copy in it, as keys of the panel's words */
    public function lacks(): array
    {
        if (!$this->isOn()) {
            return ['no_place_for_the_copies_is_chosen'];
        }

        return array_values(array_filter([
            $this->refusalOf(directory: $this->directory()),
            $this->key() === null ? 'the_key_that_locks_the_copies_is_missing' : null,
            $this->goesOutside() && !$this->outsideIsSetUp() ? self::NO_ACCESS_OUTSIDE : null,
        ]));
    }

    public function inWords(string $lack): string
    {
        return match ($lack) {
            'no_place_for_the_copies_is_chosen' => translate('no_place_for_the_copies_is_chosen'),
            'the_key_that_locks_the_copies_is_missing' => translate('the_key_that_locks_the_copies_is_missing'),
            'the_access_to_the_outside_storage_is_missing' => translate('the_access_to_the_outside_storage_is_missing'),
            'the_place_has_to_be_a_full_path_that_begins_with_a_slash' => translate('the_place_has_to_be_a_full_path_that_begins_with_a_slash'),
            'the_folder_for_the_copies_does_not_exist' => translate('the_folder_for_the_copies_does_not_exist'),
            'the_folder_for_the_copies_lies_where_a_browser_could_reach_it' => translate('the_folder_for_the_copies_lies_where_a_browser_could_reach_it'),
            'the_folder_has_to_be_one_of_its_own_and_not_the_root_of_the_server' => translate('the_folder_has_to_be_one_of_its_own_and_not_the_root_of_the_server'),
            default => translate('the_shop_may_not_write_into_the_folder_for_the_copies'),
        };
    }

    public function outsideIsSetUp(): bool
    {
        $disk = (array) config('filesystems.disks.' . $this->outsideDisk(), []);

        return match ($disk['driver'] ?? null) {
            null => false,
            's3' => !empty($disk['bucket']) && !empty($disk['key']) && !empty($disk['secret']),
            default => true,
        };
    }

    /** Why copies must not go into this folder, or null when they may. */
    public function refusalOf(string $directory): ?string
    {
        $stands = str_starts_with($directory, '/') ? realpath($directory) : null;

        return match (true) {
            $stands === null => 'the_place_has_to_be_a_full_path_that_begins_with_a_slash',
            $stands === '/' => 'the_folder_has_to_be_one_of_its_own_and_not_the_root_of_the_server',
            $stands === false || !is_dir($stands) => 'the_folder_for_the_copies_does_not_exist',
            $this->isServed(directory: $stands) => 'the_folder_for_the_copies_lies_where_a_browser_could_reach_it',
            !is_writable($stands) => 'the_shop_may_not_write_into_the_folder_for_the_copies',
            default => null,
        };
    }

    /**
     * @param array{directory?: ?string, keep_days?: int|string|null, hour?: int|string|null, outside?: bool} $values
     * @return ?string why nothing was kept, or null when all of it was
     */
    public function save(array $values): ?string
    {
        $directory = trim((string) ($values['directory'] ?? ''));
        $directory = $directory === '' ? '' : (rtrim($directory, '/') ?: '/');
        $refusal = $directory === '' ? null : $this->refusalOf(directory: $directory);

        if ($refusal !== null) {
            return $refusal;
        }

        $kept = [
            'backup.directory' => $directory,
            'backup.keep_days' => min(self::MAX_DAYS, max(1, (int) ($values['keep_days'] ?? $this->keepDays()))),
            'backup.hour' => min(23, max(0, (int) ($values['hour'] ?? $this->hour()))),
            'backup.outside' => (bool) ($values['outside'] ?? false),
        ];

        foreach ($kept as $key => $value) {
            $this->settings->put(key: $key, value: $value);
        }

        $this->audit->record(action: 'monitoring.backup_plan_updated', after: $kept);
        $this->events->record(type: EventLog::CONFIG, severity: EventLog::INFO, title: 'Monitoring settings changed', context: $kept);

        return null;
    }

    /** The last moment a copy should have been taken at, in the shop's own time. */
    public function lastMoment(?Carbon $now = null): Carbon
    {
        $moment = ($now ?? Carbon::now())->copy()->setTime($this->hour(), 0);

        return $moment->isAfter($now ?? Carbon::now()) ? $moment->subDay() : $moment;
    }

    private function isServed(string $directory): bool
    {
        $inside = static fn (string $path, string $of): bool => str_starts_with($path . '/', rtrim($of, '/') . '/');

        $parts = explode('/', $directory);

        return $inside($directory, realpath(base_path()) ?: base_path())
            || array_intersect($parts, self::SERVED_FOLDERS) !== []
            || array_intersect(array_slice($parts, -2), self::PERHAPS_SERVED_FOLDERS) !== [];
    }
}
