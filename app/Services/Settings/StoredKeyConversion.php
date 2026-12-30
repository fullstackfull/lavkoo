<?php

namespace App\Services\Settings;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Brings every key somebody else gave the shop into its encrypted form, or back: the gateways and text messages through
 * {@see StoredCredentialConversion}, and beside them the mail, push, sign-in, map and storage settings and the key of the text tools.
 *
 * Each row in a transaction of its own under a lock, and nothing is written that does not read back as what is there. What it answers names
 * places and never a value.
 */
final class StoredKeyConversion
{
    public function __construct(private readonly StoredCredentials $credentials, private readonly StoredCredentialConversion $gateways)
    {
    }

    /** @return list<array{place: string, converted: list<string>, unreadable: list<string>}> the places with something to convert or something that does not open */
    public function run(string $direction, bool $apply): array
    {
        $isEncrypting = $direction === StoredCredentialConversion::ENCRYPT;
        $entries = [];

        foreach ($this->places() as [$table, $column, $id, $place]) {
            $entries[] = DB::transaction(fn (): array => $this->convert(table: $table, column: $column, id: $id, place: $place, isEncrypting: $isEncrypting, apply: $apply));
        }

        // The add-on of the gateways reads its two columns itself: they stay plain with it, and only they.
        if (Schema::hasTable('addon_settings') && !($isEncrypting && $this->credentials->refusal() !== null)) {
            foreach ($this->gateways->run(direction: $direction, apply: $apply) as $entry) {
                $entries[] = ['place' => $entry['gateway'] . ' (' . $entry['column'] . ')', 'converted' => $entry['converted'], 'unreadable' => $entry['unreadable']];
            }
        }

        if ($apply) {
            $this->remember(isEncrypting: $isEncrypting);
        }

        return array_values(array_filter($entries, static fn (array $entry): bool => $entry['converted'] !== [] || $entry['unreadable'] !== []));
    }

    /**
     * How the keys are stored now, for the page of the owner.
     *
     * @return array{plain: int, encrypted: int, unreadable: int, refusal: ?string}
     */
    public function state(): array
    {
        $texts = array_map(static fn (array $place): string => (string) DB::table($place[0])->where('id', $place[2])->value($place[1]), $this->places());
        $states = array_map(fn (string $text): array => $this->credentials->stateOfText(text: $text), $texts);

        foreach (Schema::hasTable('addon_settings') ? DB::table('addon_settings')->get(StoredCredentials::COLUMNS) : [] as $row) {
            foreach (StoredCredentials::COLUMNS as $column) {
                $states[] = $this->credentials->stateOf(set: $this->credentials->asStored(text: (string) $row->{$column} === '' ? null : $row->{$column}));
            }
        }

        return [
            'plain' => count(array_merge(...array_column($states, 'plain'))),
            'encrypted' => count(array_merge(...array_column($states, 'encrypted'))),
            'unreadable' => count(array_merge(...array_column($states, 'unreadable'))),
            'refusal' => $this->credentials->refusalOfTheKey(),
        ];
    }

    /** @return array{place: string, converted: list<string>, unreadable: list<string>} */
    private function convert(string $table, string $column, int|string $id, string $place, bool $isEncrypting, bool $apply): array
    {
        $text = (string) DB::table($table)->where('id', $id)->lockForUpdate()->value($column);
        $state = $this->credentials->stateOfText(text: $text);
        $toConvert = $state[$isEncrypting ? 'plain' : 'encrypted'];

        if ($apply && $toConvert !== []) {
            $converted = $isEncrypting ? $this->credentials->sealedText(text: $text) : $this->credentials->plainText(text: $text);
            if ($this->meaning(text: $converted) !== $this->meaning(text: $text)) {
                throw new RuntimeException("{$place}: what would be written does not read back as what is stored, so this row was left as it is.");
            }
            DB::table($table)->where('id', $id)->update([$column => $converted]);
        }

        return ['place' => $place, 'converted' => $toConvert, 'unreadable' => $state['unreadable']];
    }

    private function meaning(string $text): mixed
    {
        $plain = $this->credentials->plainText(text: $text);

        return json_decode($plain, true) ?? $plain;
    }

    /** @return list<array{string, string, int|string, string}> table, column, id and the name a person knows the place by */
    private function places(): array
    {
        $settings = DB::table('business_settings')->whereIn('type', StoredCredentials::SETTINGS)->orderBy('id')->pluck('type', 'id');
        $places = $settings->map(static fn (string $type, int|string $id): array => ['business_settings', 'value', $id, $type])->values()->all();

        foreach (Schema::hasTable('ai_settings') ? DB::table('ai_settings')->orderBy('id')->pluck('id') : [] as $id) {
            $places[] = ['ai_settings', 'api_key', $id, 'ai_settings'];
        }

        return $places;
    }

    /** What is saved from now on follows what was converted, and the copies in the cache are put away. */
    private function remember(bool $isEncrypting): void
    {
        $isEncrypting
            ? BusinessSetting::query()->updateOrInsert(['type' => StoredCredentials::TURNED_ON], ['value' => '1', 'updated_at' => now()])
            : BusinessSetting::query()->where('type', StoredCredentials::TURNED_ON)->delete();
        clearWebConfigCacheKeys();
        cache()->forget('active_ai_provider');
    }
}
