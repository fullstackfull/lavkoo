<?php

namespace App\Services\Privacy;

use App\Jobs\WriteACopyOfACustomersData;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The copy of their own data a customer may ask for: written in the background by the list of {@see RecordsOfACustomer}, kept enciphered on a disk that has no address,
 * given only to the account it is about, and gone after a week.
 */
final class CopyOfACustomersData
{
    public const NONE = 'none';

    public const PREPARING = 'preparing';

    public const READY = 'ready';

    public const DAYS_KEPT = 7;

    /** A copy is written once in this time, however often it is asked for. */
    private const HOURS_BETWEEN_TWO = 24;

    private const MOST_ROWS_OF_A_TABLE = 5000;

    private const FOLDER = 'customer-data';

    /** @var array<string, string> the tables that hold more rows than are copied, and how many */
    private array $cutShort = [];

    /** @return array{state: string, ready_at: ?string, expires_at: ?string} */
    public function state(int $customerId): array
    {
        $readyAt = $this->writtenAt($customerId);
        $state = match (true) {
            Cache::has(self::beingWritten($customerId)) => self::PREPARING,
            $readyAt !== null => self::READY,
            default => self::NONE,
        };

        return ['state' => $state, 'ready_at' => $readyAt?->toIso8601String(), 'expires_at' => $readyAt?->copy()->addDays(self::DAYS_KEPT)->toIso8601String()];
    }

    /** @return array{state: string, ready_at: ?string, expires_at: ?string} */
    public function ask(int $customerId): array
    {
        if ($this->mayBeAskedForAgain($customerId) && Cache::add(self::beingWritten($customerId), true, now()->addHours(self::HOURS_BETWEEN_TWO))) {
            WriteACopyOfACustomersData::dispatch($customerId);
        }

        return $this->state($customerId);
    }

    /** Whether another copy may be asked for beside the one that lies ready. */
    public function mayBeAskedForAgain(int $customerId): bool
    {
        return !($this->writtenAt($customerId)?->gt(now()->subHours(self::HOURS_BETWEEN_TWO)) ?? false);
    }

    public function write(int $customerId): void
    {
        $customer = $this->whoMayHaveOne($customerId);
        if ($customer !== null) {
            $this->deleteFilesOf($customerId);
            $this->disk()->put(self::file($customerId), Crypt::encryptString(json_encode($this->of($customer), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)));
            // Gathering takes a while, and an account that was closed meanwhile has already had its copy taken away.
            if ($this->whoMayHaveOne($customerId) === null) {
                $this->forget($customerId);
            }
        }
        $this->isNoLongerWritten($customerId);
    }

    private function whoMayHaveOne(int $customerId): ?User
    {
        return User::query()->where('is_active', 1)->find($customerId);
    }

    public function isNoLongerWritten(int $customerId): void
    {
        Cache::forget(self::beingWritten($customerId));
    }

    /** Nothing when there is none that can be read. */
    public function read(int $customerId): ?string
    {
        try {
            return $this->writtenAt($customerId) === null ? null : Crypt::decryptString((string) $this->disk()->get(self::file($customerId)));
        } catch (DecryptException) {
            return null;
        }
    }

    public function forget(int $customerId): void
    {
        $this->isNoLongerWritten($customerId);
        $this->deleteFilesOf($customerId);
    }

    /** With what was written under a key the shop no longer uses. */
    private function deleteFilesOf(int $customerId): void
    {
        $this->disk()->delete(array_values(array_filter($this->disk()->files(self::FOLDER), static fn (string $file): bool => str_starts_with(basename($file), "{$customerId}-"))));
    }

    /** Takes the copies away whose week is over. */
    public function forgetOld(): int
    {
        $old = array_filter($this->disk()->files(self::FOLDER), fn (string $file): bool => $this->isOver(Carbon::createFromTimestamp($this->disk()->lastModified($file))));
        $this->disk()->delete(array_values($old));

        return count($old);
    }

    /** @return array<string, mixed> */
    public function of(User $customer): array
    {
        $this->cutShort = [];
        $held = [];
        $parents = [];
        foreach (RecordsOfACustomer::byNumber() as $table => $rule) {
            if (isset($rule['copied']) && RecordsOfACustomer::isHeldHere(table: $table, rule: $rule)) {
                $rows = DB::table($table)->where($rule['by'], $customer->id)->where($rule['where'] ?? []);
                $held[$table] = $this->rows(table: $table, query: $rows, columns: $rule['copied']);
                $parents[$table] = array_column($held[$table], 'id');
            }
        }
        foreach (RecordsOfACustomer::belonging() as $table => $rule) {
            if (isset($rule['copied']) && Schema::hasTable($table)) {
                $held[$table] = $this->rows(table: $table, query: DB::table($table)->whereIn($rule['by'], $parents[$rule['of']] ?? []), columns: $rule['copied']);
            }
        }
        foreach (RecordsOfACustomer::byAddress() as $table => $rule) {
            foreach (isset($rule['copied']) && Schema::hasTable($table) ? $rule['by'] : [] as $own => $column) {
                // An address the customer never proved to be theirs may be somebody else's, and so may what was written under it.
                $held[$table] = ForgetsACustomer::isProven(customer: $customer, held: $own)
                    ? $this->rows(table: $table, query: DB::table($table)->where($column, $customer->getAttribute($own)), columns: $rule['copied']) : [];
            }
        }

        return [
            'written_at' => now()->toIso8601String(),
            'account' => $customer->only(['id', 'f_name', 'l_name', 'email', 'phone', 'street_address', 'house_no', 'apartment_no', 'city', 'zip', 'country', 'app_language', 'wallet_balance', 'loyalty_point', 'referral_code', 'login_medium', 'created_at']),
            ...($this->cutShort === [] ? [] : ['only_the_newest_rows_of' => $this->cutShort]),
            ...array_filter($this->withNames($held)),
        ];
    }

    /**
     * @param list<string> $columns
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, Builder $query, array $columns): array
    {
        $rows = $query->latest('id')->limit(self::MOST_ROWS_OF_A_TABLE)->get(array_values(array_intersect($columns, Schema::getColumnListing($table))));
        if ($rows->count() === self::MOST_ROWS_OF_A_TABLE && ($all = $query->reorder()->limit(null)->count()) > self::MOST_ROWS_OF_A_TABLE) {
            $this->cutShort[$table] = 'the newest ' . self::MOST_ROWS_OF_A_TABLE . " of {$all}; ask the shop for the rest";
        }

        return $rows->map(static fn (object $row): array => array_map(static function (mixed $value): mixed {
                // An address that was kept with an order is a text that holds a list, and so are the names of the pictures somebody sent.
                $list = is_string($value) && in_array($value[0] ?? '', ['{', '['], true) ? json_decode($value, true) : null;

                return is_array($list) ? $list : $value;
            }, (array) $row))->all();
    }

    /** A number of a product or a shop says nothing to the person who reads it. */
    private function withNames(array $held): array
    {
        foreach (['product_id' => 'products', 'shop_id' => 'shops'] as $column => $table) {
            $names = $this->namesOf(table: $table, ids: collect($held)->flatten(1)->pluck($column)->filter()->unique()->values());
            foreach ($held as $section => $rows) {
                $held[$section] = array_map(static fn (array $row): array => isset($row[$column], $names[$row[$column]]) ? [...$row, str_replace('_id', '', $column) => $names[$row[$column]]] : $row, $rows);
            }
        }

        return $held;
    }

    private function namesOf(string $table, Collection $ids): Collection
    {
        return $ids->isEmpty() || !Schema::hasTable($table) ? collect() : $ids->chunk(500)->flatMap(fn (Collection $some): array => DB::table($table)->whereIn('id', $some)->get(['id', 'name'])->all())->pluck('name', 'id');
    }

    private function writtenAt(int $customerId): ?Carbon
    {
        $file = self::file($customerId);
        $writtenAt = $this->disk()->exists($file) ? Carbon::createFromTimestamp($this->disk()->lastModified($file)) : null;

        return $writtenAt === null || $this->isOver($writtenAt) ? null : $writtenAt;
    }

    private function isOver(Carbon $writtenAt): bool
    {
        return $writtenAt->lt(now()->subDays(self::DAYS_KEPT));
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    /** The name says under which key it was written, and nothing of the key: a copy nobody can read any more is no copy, and another may be asked for at once. */
    private static function file(int $customerId): string
    {
        return self::FOLDER . "/{$customerId}-" . substr(hash_hmac('sha256', 'the copy of the data of a customer', (string) config('app.key')), 0, 12) . '.txt';
    }

    private static function beingWritten(int $customerId): string
    {
        return "copy_of_the_data_of_customer_{$customerId}";
    }
}
