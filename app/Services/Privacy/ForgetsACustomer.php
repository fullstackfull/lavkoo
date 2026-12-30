<?php

namespace App\Services\Privacy;

use App\Models\User;
use App\Services\Telemetry\ClientIdentity;
use App\Traits\FileManagerTrait;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Takes away what the shop holds about a customer beside the account itself, by the list of {@see RecordsOfACustomer}. */
final class ForgetsACustomer
{
    use FileManagerTrait;

    private const ROWS_AT_A_TIME = 500;

    /** @var list<string> */
    private array $pictures = [];

    /**
     * Reads the address of the account, so it is asked before the account loses it. The pictures go only once the rows are gone for good.
     *
     * @param bool $keepsTheConversations while something is open they are the proof of what was agreed; {@see ClosedAccounts} takes them afterwards
     */
    public function forget(User $customer, bool $keepsTheConversations = false): void
    {
        $this->pictures = [];
        $this->forgetByNumber(customerIds: [(int) $customer->id], keepsTheConversations: $keepsTheConversations);
        foreach (RecordsOfACustomer::byAddress() as $table => $rule) {
            if (Schema::hasTable($table)) {
                $this->forgetByAddress(table: $table, rule: $rule, customer: $customer);
            }
        }
        $this->deletePicturesOnceTheRowsAreGone();
    }

    /** What is left of accounts that are closed and say no address any more. @param list<int> $customerIds */
    public function forgetClosed(array $customerIds): void
    {
        $this->pictures = [];
        $this->forgetByNumber(customerIds: $customerIds, keepsTheConversations: false);
        $this->deletePicturesOnceTheRowsAreGone();
    }

    /**
     * What is left of accounts that were closed before the shop kept a list of them: only what is surely a customer's.
     *
     * @param list<int> $customerIds
     * @return int how many rows were deleted
     */
    public function forgetFormerlyClosed(array $customerIds): int
    {
        $this->pictures = [];
        $deleted = $this->forgetByNumber(customerIds: $customerIds, keepsTheConversations: false, isSure: true);
        $this->deletePicturesOnceTheRowsAreGone();

        return $deleted;
    }

    /** @param list<int> $customerIds @return int how many rows were deleted */
    private function forgetByNumber(array $customerIds, bool $keepsTheConversations, bool $isSure = false): int
    {
        $deleted = 0;
        $whose = [];
        foreach (RecordsOfACustomer::byNumber() as $table => $rule) {
            $stays = $rule['becomes'] === RecordsOfACustomer::STAYS || ($keepsTheConversations && ($rule['waits'] ?? false));
            if (!$stays && RecordsOfACustomer::isHeldHere(table: $table, rule: $rule)) {
                $rule['blank'] = array_intersect_key($rule['blank'] ?? [], array_flip(Schema::getColumnListing($table)));
                $rows = DB::table($table)->whereIn("{$table}.{$rule['by']}", $customerIds)->where($rule['where'] ?? []);
                $whose[$table] = ($isSure ? RecordsOfACustomer::onlyWhatIsSurelyACustomers(table: $table, rows: $rows) : $rows)->pluck("{$table}.{$rule['by']}", "{$table}.id");
                $deleted += $this->apply(table: $table, rule: $rule, ids: $whose[$table]->keys());
            }
        }
        if (Schema::hasColumns('analytics_events', ['entity_type', 'entity_id'])) {
            // What was counted ABOUT an account, such as its registration, names it as the thing and not as the visitor.
            DB::table('analytics_events')->where('entity_type', 'customer')->whereIn('entity_id', array_map(strval(...), $customerIds))->update(['entity_id' => null]);
        }
        $requests = ($whose['telemetry_requests'] ?? collect())->mapToGroups(static fn (int|string $customerId, int $request): array => [(int) $customerId => $request]);
        foreach ($customerIds as $customerId) {
            $this->giveTheVisitorANameOfNobody(customerId: $customerId, requests: $requests->get($customerId, collect()));
        }

        return $deleted;
    }

    /**
     * The visits of the app are counted under a name made of the number of the account ({@see ClientIdentity::ofAnAccount()}), and an order that stays leads from
     * that number to a person. One name of chance takes its place, the same in every table, so that what was one visitor is still counted as one.
     *
     * @param Collection<int, int|string> $requests the rows of `telemetry_requests` that were theirs: that table has no index on the visitor
     */
    private function giveTheVisitorANameOfNobody(int $customerId, Collection $requests): void
    {
        $known = ClientIdentity::ofAnAccount(userType: 'customer', userId: $customerId);
        $nobody = 'gone:' . Str::random(32);
        foreach (['analytics_visitors', 'analytics_sessions', 'analytics_events', 'visit_sessions', 'analytics_campaign_clicks'] as $table) {
            if (Schema::hasColumn($table, 'visitor_id')) {
                DB::table($table)->where('visitor_id', $known)->update(['visitor_id' => $nobody]);
            }
        }
        foreach (Schema::hasColumn('telemetry_requests', 'visitor_id') ? $requests->chunk(self::ROWS_AT_A_TIME) : [] as $some) {
            DB::table('telemetry_requests')->whereIn('id', $some)->where('visitor_id', $known)->update(['visitor_id' => $nobody]);
            // A closing that was refused before asked for a page that carries their number.
            $asked = Schema::hasColumn('telemetry_requests', 'path') ? DB::table('telemetry_requests')->whereIn('id', $some)->where('path', 'like', "%account-delete/{$customerId}")->distinct()->pluck('path') : [];
            foreach ($asked as $path) {
                DB::table('telemetry_requests')->whereIn('id', $some)->where('path', $path)->update(['path' => ClosedAccounts::withoutTheNumber(path: $path, customerId: $customerId)]);
            }
        }
    }

    private function deletePicturesOnceTheRowsAreGone(): void
    {
        $pictures = $this->pictures;
        DB::afterCommit(fn (): array => $pictures === [] ? [] : $this->deleteAll(filePaths: array_values(array_unique($pictures))));
    }

    /** @param Collection<int, int|string> $ids @return int how many rows were deleted */
    private function apply(string $table, array $rule, Collection $ids): int
    {
        $deleted = 0;
        // The rows are found first and touched by their number: a table without an index on the customer is read, and not locked, from end to end.
        foreach ($ids->chunk(self::ROWS_AT_A_TIME) as $chunk) {
            $rows = $table === 'shipping_addresses' ? $this->addressesNoOrderNeeds(ids: $chunk) : $chunk->values();
            $this->rememberPictures(table: $table, rule: $rule, ids: $rows);
            if ($rule['becomes'] === RecordsOfACustomer::LOSES_THE_NAME) {
                DB::table($table)->whereIn('id', $rows)->update($rule['blank']);
                continue;
            }
            $deleted += $this->forgetWhatBelongsTo(table: $table, ids: $rows);
            $deleted += DB::table($table)->whereIn('id', $rows)->delete();
        }

        return $deleted;
    }

    /** An old order that holds no copy of its address still reads it from the address book: that one line stays with the invoice it belongs to. */
    private function addressesNoOrderNeeds(Collection $ids): Collection
    {
        $needed = collect(['shipping_address' => 'shipping_address_data', 'billing_address' => 'billing_address_data'])
            ->flatMap(fn (string $copy, string $address): Collection => DB::table('orders')->whereIn($address, $ids)
                ->where(fn (Builder $order): Builder => $order->whereNull($copy)->orWhereIn($copy, ['', 'null', '[]']))->pluck($address));

        return $ids->reject(fn (int|string $id): bool => $needed->contains((int) $id))->values();
    }

    private function forgetWhatBelongsTo(string $table, Collection $ids): int
    {
        $deleted = 0;
        foreach (RecordsOfACustomer::belonging() as $child => $rule) {
            if ($rule['of'] !== $table || !Schema::hasTable($child)) {
                continue;
            }
            $parents = $rule['from'] === 'id' ? $ids : DB::table($table)->whereIn('id', $ids)->pluck($rule['from'])->filter()->unique();
            $children = DB::table($child)->whereIn($rule['by'], $parents)->pluck('id');
            $this->rememberPictures(table: $child, rule: $rule, ids: $children);
            $deleted += DB::table($child)->whereIn('id', $children)->delete();
        }

        return $deleted;
    }

    private function forgetByAddress(string $table, array $rule, User $customer): void
    {
        foreach ($rule['by'] as $held => $column) {
            $address = (string) $customer->getAttribute($held);
            if ($address !== '' && ($rule['unproven'] || self::isProven(customer: $customer, held: $held))) {
                // Found first and touched by their number, like the rest: these tables have no index on the address.
                $this->apply(table: $table, rule: $rule, ids: DB::table($table)->where($column, $address)->where($rule['where'] ?? [])->pluck('id'));
            }
        }
    }

    /** Whether the customer has shown that the address or the number written on the account is theirs. */
    public static function isProven(User $customer, string $held): bool
    {
        // Not `email_verified_at`: it goes on standing when the address is changed.
        return (bool) $customer->getAttribute("is_{$held}_verified");
    }

    private function rememberPictures(string $table, array $rule, Collection $ids): void
    {
        foreach ($rule['pictures'] ?? [] as $column => $folder) {
            foreach (DB::table($table)->whereIn('id', $ids)->whereNotNull($column)->pluck($column) as $written) {
                foreach (self::names($written) as $name) {
                    $this->pictures[] = "/{$folder}/{$name}";
                }
            }
        }
    }

    /** A column of pictures was written as a list once and as a list inside a text at other times. @return list<string> */
    private static function names(string $written): array
    {
        $read = json_decode($written, true);
        $read = is_string($read) ? json_decode($read, true) : $read;

        return array_values(array_filter(array_map(
            static fn (mixed $picture): string => (string) (is_array($picture) ? ($picture['file_name'] ?? '') : $picture),
            is_array($read) ? $read : [],
        )));
    }
}
