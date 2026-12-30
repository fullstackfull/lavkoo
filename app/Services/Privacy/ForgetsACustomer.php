<?php

namespace App\Services\Privacy;

use App\Models\User;
use App\Traits\FileManagerTrait;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Takes away what the shop holds about a customer beside the account itself, by the list of {@see RecordsOfACustomer}. */
final class ForgetsACustomer
{
    use FileManagerTrait;

    private const ROWS_AT_A_TIME = 500;

    /** @var list<string> */
    private array $pictures = [];

    /** Reads the address of the account, so it is asked before the account loses it. The pictures go only once the rows are gone for good. */
    public function forget(User $customer): void
    {
        $this->pictures = [];
        foreach (RecordsOfACustomer::byNumber() as $table => $rule) {
            $rule['blank'] = array_intersect_key($rule['blank'] ?? [], array_flip(Schema::getColumnListing($table)));
            if ($rule['becomes'] !== RecordsOfACustomer::STAYS && RecordsOfACustomer::isHeldHere(table: $table, rule: $rule)) {
                $this->apply(table: $table, rule: $rule, ids: DB::table($table)->where($rule['by'], $customer->id)->where($rule['where'] ?? [])->pluck('id'));
            }
        }
        if (Schema::hasColumns('analytics_events', ['entity_type', 'entity_id'])) {
            // What was counted ABOUT an account, such as its registration, names it as the thing and not as the visitor.
            DB::table('analytics_events')->where(['entity_type' => 'customer', 'entity_id' => (string) $customer->id])->update(['entity_id' => null]);
        }
        foreach (RecordsOfACustomer::byAddress() as $table => $rule) {
            if (Schema::hasTable($table)) {
                $this->forgetByAddress(table: $table, rule: $rule, customer: $customer);
            }
        }
        $pictures = $this->pictures;
        DB::afterCommit(fn (): array => $pictures === [] ? [] : $this->deleteAll(filePaths: array_values(array_unique($pictures))));
    }

    /** @param Collection<int, int|string> $ids */
    private function apply(string $table, array $rule, Collection $ids): void
    {
        // The rows are found first and touched by their number: a table without an index on the customer is read, and not locked, from end to end.
        foreach ($ids->chunk(self::ROWS_AT_A_TIME) as $chunk) {
            $rows = $table === 'shipping_addresses' ? $this->addressesNoOrderNeeds(ids: $chunk) : $chunk->values();
            $this->rememberPictures(table: $table, rule: $rule, ids: $rows);
            if ($rule['becomes'] === RecordsOfACustomer::LOSES_THE_NAME) {
                DB::table($table)->whereIn('id', $rows)->update($rule['blank']);
                continue;
            }
            $this->forgetWhatBelongsTo(table: $table, ids: $rows);
            DB::table($table)->whereIn('id', $rows)->delete();
        }
    }

    /** An old order that holds no copy of its address still reads it from the address book: that one line stays with the invoice it belongs to. */
    private function addressesNoOrderNeeds(Collection $ids): Collection
    {
        $needed = collect(['shipping_address' => 'shipping_address_data', 'billing_address' => 'billing_address_data'])
            ->flatMap(fn (string $copy, string $address): Collection => DB::table('orders')->whereIn($address, $ids)
                ->where(fn (Builder $order): Builder => $order->whereNull($copy)->orWhereIn($copy, ['', 'null', '[]']))->pluck($address));

        return $ids->reject(fn (int|string $id): bool => $needed->contains((int) $id))->values();
    }

    private function forgetWhatBelongsTo(string $table, Collection $ids): void
    {
        foreach (RecordsOfACustomer::belonging() as $child => $rule) {
            if ($rule['of'] !== $table || !Schema::hasTable($child)) {
                continue;
            }
            $parents = $rule['from'] === 'id' ? $ids : DB::table($table)->whereIn('id', $ids)->pluck($rule['from'])->filter()->unique();
            $children = DB::table($child)->whereIn($rule['by'], $parents)->pluck('id');
            $this->rememberPictures(table: $child, rule: $rule, ids: $children);
            DB::table($child)->whereIn('id', $children)->delete();
        }
    }

    private function forgetByAddress(string $table, array $rule, User $customer): void
    {
        foreach ($rule['by'] as $held => $column) {
            $address = (string) $customer->getAttribute($held);
            if ($address !== '' && ($rule['unproven'] || self::isProven(customer: $customer, held: $held))) {
                DB::table($table)->where($column, $address)->where($rule['where'] ?? [])->delete();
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
