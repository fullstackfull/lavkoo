<?php

namespace App\Services\Monitoring;

use App\Services\Backup\BackupPlan;
use App\Services\Monitoring\Collectors\CollectorRegistry;
use App\Services\Monitoring\Support\Clock;
use App\Services\Security\PublishedKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * What this server has to have right before the shop is safe on it, each point as good, a warning, bad or unknown, with one sentence for the owner.
 * It only reads, and it never carries a key, a password or a path of the server.
 *
 * @phpstan-type Point array{key: string, name: string, state: string, says: string, remedy: ?string, step: ?string}
 */
class InstallationReading
{
    public const GOOD = 'good';
    public const WARNING = 'warning';
    public const BAD = 'bad';
    public const UNKNOWN = 'unknown';

    /** Files at the root of the shop no visitor may be handed. `artisan` and the lock file are in every checkout. */
    private const CLOSED_FILES = ['.env', 'artisan', 'composer.lock', 'storage/logs/laravel.log'];

    private const WRITABLE = ['storage/app', 'storage/app/public', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];

    public function __construct(
        private readonly CollectorRegistry $collectors,
        private readonly BackupPlan $backupPlan,
    ) {
    }

    /** @return list<Point> what a page may ask without waiting for anything */
    public function atOnce(): array
    {
        return [$this->database(), $this->cache(), $this->appKey(), $this->signingKey(), $this->mode(), $this->debug(), $this->https(), $this->worker(), $this->clock()];
    }

    /** @return list<Point> all of it, with two visits to the shop's own address */
    public function whole(): array
    {
        return [...$this->atOnce(), $this->backup(), $this->folders(), $this->compression(), $this->closedFiles()];
    }

    /** @return list<Point> the points that open the shop to others while they are wrong */
    public function dangers(): array
    {
        return array_values(array_filter([$this->appKey(), $this->signingKey(), $this->mode(), $this->debug()], static fn (array $point): bool => $point['state'] === self::BAD));
    }

    private function database(): array
    {
        try {
            DB::connection()->selectOne('select 1 as answers');
        } catch (Throwable) {
            return $this->point(key: 'the_database', state: self::BAD, says: translate('the_database_does_not_answer_so_the_shop_is_down'), remedy: 'DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME');
        }

        return $this->point(key: 'the_database', state: self::GOOD, says: translate('the_database_answers'));
    }

    private function cache(): array
    {
        try {
            Cache::get('installation_reading_asks');
        } catch (Throwable) {
            return $this->point(key: 'the_store_of_the_cache', state: self::BAD, says: translate('the_store_of_the_cache_does_not_answer_and_pages_fail_without_it'), remedy: 'CACHE_DRIVER, REDIS_HOST, REDIS_PORT');
        }

        return $this->point(key: 'the_store_of_the_cache', state: self::GOOD, says: translate('the_store_of_the_cache_answers'));
    }

    private function appKey(): array
    {
        return match (PublishedKeys::appKey()) {
            PublishedKeys::OWN => $this->point(key: 'key_of_the_shop', state: self::GOOD, says: translate('the_shop_has_a_key_of_its_own')),
            PublishedKeys::MISSING => $this->point(key: 'key_of_the_shop', state: self::BAD, says: translate('the_shop_has_no_key'), step: translate('put_the_app_key_of_this_shop_back_into_env_without_it_nothing_stored_opens')),
            default => $this->point(key: 'key_of_the_shop', state: self::BAD, says: translate('the_key_of_the_shop_is_publicly_known_and_locks_nothing'), step: translate('the_owner_changes_app_key_in_env_at_a_quiet_hour_and_leaves_the_old_value_in_app_previous_keys_for_good')),
        };
    }

    private function signingKey(): array
    {
        $putBack = translate('put_the_two_halves_of_the_shop_back_into_env_as_passport_private_key_and_passport_public_key');

        return match (PublishedKeys::signingKey()) {
            PublishedKeys::OWN => $this->point(
                key: 'signing_key_of_the_apps',
                state: self::GOOD,
                says: translate(PublishedKeys::signingKeyStandsInTheConfiguration() ? 'the_apps_are_signed_in_with_a_key_of_the_shop' : 'the_apps_are_signed_in_with_a_key_of_the_shop_from_a_file'),
            ),
            PublishedKeys::MISSING => $this->point(key: 'signing_key_of_the_apps', state: self::BAD, says: translate('there_is_no_signing_key_so_nobody_can_sign_in_to_the_apps'), step: $putBack),
            PublishedKeys::BROKEN => $this->point(key: 'signing_key_of_the_apps', state: self::BAD, says: translate('the_two_halves_of_the_signing_key_do_not_fit'), step: $putBack),
            default => $this->point(key: 'signing_key_of_the_apps', state: self::BAD, says: translate('the_signing_key_of_the_apps_is_publicly_known'), step: translate('the_owner_writes_a_pair_of_the_shops_own_into_env_as_passport_private_key_and_passport_public_key')),
        };
    }

    private function mode(): array
    {
        $mode = (string) config('app.mode');

        return $mode === 'live'
            ? $this->point(key: 'mode_of_the_shop', state: self::GOOD, says: translate('the_shop_runs_live'))
            : $this->point(key: 'mode_of_the_shop', state: self::BAD, says: strtr(translate('the_shop_runs_in_the_mode_:mode_and_not_live'), [':mode' => $mode]), remedy: 'APP_MODE=live');
    }

    private function debug(): array
    {
        return config('app.debug')
            ? $this->point(key: 'error_pages', state: self::BAD, says: translate('an_error_page_shows_visitors_the_inside_of_the_shop'), remedy: 'APP_DEBUG=false')
            : $this->point(key: 'error_pages', state: self::GOOD, says: translate('an_error_page_shows_visitors_nothing_of_the_inside'));
    }

    private function https(): array
    {
        return str_starts_with(strtolower((string) config('app.url')), 'https://')
            ? $this->point(key: 'secure_address', state: self::GOOD, says: translate('the_address_of_the_shop_is_a_secure_one'))
            : $this->point(key: 'secure_address', state: self::BAD, says: translate('the_address_of_the_shop_is_not_a_secure_one'), remedy: 'APP_URL=https://…');
    }

    private function worker(): array
    {
        if (config('queue.connections.' . config('queue.default') . '.driver') === 'sync') {
            return $this->point(key: 'waiting_tasks', state: self::WARNING, says: translate('letters_and_messages_are_sent_while_the_customer_waits'), remedy: 'QUEUE_CONNECTION=database, php artisan queue:work');
        }

        $reading = $this->collected(collector: 'queue', name: 'workers_consuming');
        $remedy = $reading?->remedy ?: 'php artisan queue:work';

        return match (true) {
            $reading?->state === Metric::OK && $reading->value === true => $this->point(key: 'waiting_tasks', state: self::GOOD, says: translate('the_worker_of_the_waiting_tasks_is_at_work')),
            in_array($reading?->state, [Metric::COLLECTOR_OFFLINE, Metric::NOT_CONFIGURED], true) => $this->point(key: 'waiting_tasks', state: self::BAD, says: translate('no_worker_does_the_waiting_tasks'), remedy: $remedy),
            default => $this->point(key: 'waiting_tasks', state: self::UNKNOWN, says: translate('whether_a_worker_does_the_waiting_tasks_cannot_be_seen'), remedy: $remedy),
        };
    }

    private function clock(): array
    {
        $installed = $this->collected(collector: 'scheduler', name: 'cron_installed');
        $age = $this->collected(collector: 'scheduler', name: 'last_run_age_minutes');
        $remedy = '* * * * * php artisan schedule:run';

        return match (true) {
            $installed?->state === Metric::OK && $installed->value === false => $this->point(key: 'planned_tasks', state: self::BAD, says: translate('the_planned_tasks_never_ran'), remedy: $remedy),
            $age?->state !== Metric::OK => $this->point(key: 'planned_tasks', state: self::UNKNOWN, says: translate('when_the_planned_tasks_last_ran_cannot_be_seen'), remedy: $remedy),
            $age->value > (int) config('monitoring.thresholds.scheduler_late_minutes', 10) => $this->point(key: 'planned_tasks', state: self::BAD, says: strtr(translate('the_planned_tasks_stopped_the_last_one_ran_:ago'), [':ago' => InWords::ago(seconds: $age->value * 60)]), remedy: $remedy),
            default => $this->point(key: 'planned_tasks', state: self::GOOD, says: translate('the_planned_tasks_run')),
        };
    }

    private function backup(): array
    {
        $lacks = $this->backupPlan->isOn() ? $this->backupPlan->lacks() : [];

        try {
            $last = DB::connection(config('monitoring.connection'))->table('monitoring_backups')->where('kind', 'database')->where('status', 'success')->orderByDesc('started_at')->first(['started_at', 'error']);
        } catch (Throwable) {
            return $this->point(key: 'copies_of_the_database', state: self::UNKNOWN, says: translate('the_copies_could_not_be_read_that_does_not_mean_there_are_none'));
        }

        if ($last === null) {
            return $this->point(key: 'copies_of_the_database', state: self::BAD, says: $lacks === [] ? translate('no_copy_was_ever_reported_here') : $this->backupPlan->inWords(lack: $lacks[0]), remedy: $this->backupPlan->isOn() ? 'php artisan shop:backup' : null, step: $this->backupPlan->isOn() ? null : translate('write_backup_key_into_env_and_choose_the_folder_in_the_panel_under_monitoring_and_backups'));
        }

        $seconds = (int) Clock::parse($last->started_at)->diffInSeconds(Clock::now(), true);
        $isOld = $seconds > (int) config('monitoring.thresholds.backup_age_warning_hours', 36) * 3600;

        $isHereAlone = !empty($last->error);
        $says = strtr(translate('the_last_good_copy_is_from_:ago'), [':ago' => InWords::ago(seconds: $seconds)]) . ($isHereAlone ? '. ' . translate('the_outside_storage_did_not_take_it_and_is_asked_again_every_hour') : '');

        return $this->point(key: 'copies_of_the_database', state: $isOld ? self::BAD : ($lacks === [] && !$isHereAlone ? self::GOOD : self::WARNING), says: $says, remedy: $isOld ? 'php artisan shop:backup' : null);
    }

    private function folders(): array
    {
        $closed = array_values(array_filter(self::WRITABLE, static fn (string $folder): bool => !is_writable(base_path($folder))));

        return $closed === []
            ? $this->point(key: 'folders_of_the_shop', state: self::GOOD, says: translate('the_shop_can_write_into_its_folders'))
            : $this->point(key: 'folders_of_the_shop', state: self::BAD, says: strtr(translate('the_shop_cannot_write_into_:folders'), [':folders' => implode(', ', $closed)]), remedy: 'chmod -R u+rwX ' . implode(' ', $closed));
    }

    private function compression(): array
    {
        try {
            $answer = Http::timeout(8)->withOptions(['decode_content' => false])->withHeaders(['Accept-Encoding' => 'gzip'])->get((string) config('app.url'));
        } catch (Throwable) {
            return $this->point(key: 'compressed_pages', state: self::UNKNOWN, says: translate('the_shop_could_not_be_visited_at_its_own_address'));
        }

        return in_array(strtolower($answer->header('Content-Encoding')), ['gzip', 'br', 'zstd'], true)
            ? $this->point(key: 'compressed_pages', state: self::GOOD, says: translate('the_pages_are_sent_compressed'))
            : $this->point(key: 'compressed_pages', state: self::WARNING, says: translate('the_pages_are_sent_uncompressed_and_load_slower'), step: translate('have_the_host_switch_on_mod_deflate_and_mod_filter_or_gzip_in_nginx'));
    }

    private function closedFiles(): array
    {
        $open = [];

        try {
            foreach (self::CLOSED_FILES as $file) {
                // Only the answer's number is looked at: what an open file holds is not fetched.
                if (Http::timeout(8)->withoutRedirecting()->head(rtrim((string) config('app.url'), '/') . '/' . $file)->successful()) {
                    $open[] = $file;
                }
            }
        } catch (Throwable) {
            return $this->point(key: 'closed_files', state: self::UNKNOWN, says: translate('the_shop_could_not_be_visited_at_its_own_address'));
        }

        return $open === []
            ? $this->point(key: 'closed_files', state: self::GOOD, says: translate('the_web_server_hands_out_no_file_of_the_inside'))
            : $this->point(key: 'closed_files', state: self::BAD, says: strtr(translate('the_web_server_hands_out_:files'), [':files' => implode(', ', $open)]), step: translate('bring_the_htaccess_files_of_the_release_back_and_ask_the_host_to_allow_them_or_write_the_same_rules_for_nginx'));
    }

    private function collected(string $collector, string $name): ?Metric
    {
        try {
            $reading = $this->collectors->collect($collector)[$name] ?? null;
        } catch (Throwable) {
            return null;
        }

        return $reading instanceof Metric ? $reading : null;
    }

    private function point(string $key, string $state, string $says, ?string $remedy = null, ?string $step = null): array
    {
        $name = match ($key) {
            'the_database' => translate('the_database'),
            'the_store_of_the_cache' => translate('the_store_of_the_cache'),
            'key_of_the_shop' => translate('key_of_the_shop'),
            'signing_key_of_the_apps' => translate('signing_key_of_the_apps'),
            'mode_of_the_shop' => translate('mode_of_the_shop'),
            'error_pages' => translate('error_pages'),
            'secure_address' => translate('secure_address'),
            'waiting_tasks' => translate('waiting_tasks'),
            'planned_tasks' => translate('planned_tasks'),
            'copies_of_the_database' => translate('copies_of_the_database'),
            'folders_of_the_shop' => translate('folders_of_the_shop'),
            'compressed_pages' => translate('compressed_pages'),
            default => translate('closed_files'),
        };

        return ['key' => $key, 'name' => $name, 'state' => $state, 'says' => $says, 'remedy' => $remedy, 'step' => $step];
    }
}
