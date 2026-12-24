<?php

namespace App\Services\Settings;

use App\Services\MyFatoorah\GatewayConfigRepository;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Brings the rows an installation already holds into the form {@see StoredCredentials} writes, or back out of it.
 *
 * One row at a time, each in a transaction of its own that reads the row under a lock: a form saved while this runs waits for the row it
 * belongs to, and is never overwritten with what the row held before it. Nothing is written before it has been read back equal, and a
 * credential that will not open is left as it stands and reported, because putting an empty one in its place would lose it for good.
 *
 * What it answers names gateways and fields and never a value.
 */
final class StoredCredentialConversion
{
    public const ENCRYPT = 'encrypt';

    public const DECRYPT = 'decrypt';

    public function __construct(private readonly StoredCredentials $credentials)
    {
    }

    /**
     * @return list<array{type: string, gateway: string, column: string, converted: list<string>, unreadable: list<string>, is_a_set: bool}>
     *         one entry for each column that has something to convert or something wrong with it
     */
    public function run(string $direction, bool $apply): array
    {
        $entries = [];

        foreach (DB::table('addon_settings')->orderBy('settings_type')->orderBy('key_name')->pluck('id') as $id) {
            $entries = [...$entries, ...DB::transaction(fn (): array => $this->convert(id: $id, direction: $direction, apply: $apply))];
        }

        return $entries;
    }

    /** @return list<array{type: string, gateway: string, column: string, converted: list<string>, unreadable: list<string>, is_a_set: bool}> */
    private function convert(int|string $id, string $direction, bool $apply): array
    {
        $row = DB::table('addon_settings')->where('id', $id)->lockForUpdate()->first();
        $entries = [];
        $texts = [];

        // The MyFatoorah row is encrypted by its own writer and by its own rule, and is read by nothing that would understand this one.
        if ($row === null || $row->key_name === GatewayConfigRepository::KEY) {
            return [];
        }

        foreach (StoredCredentials::COLUMNS as $column) {
            $text = (string) $row->{$column};
            $set = $text === '' ? [] : $this->credentials->asStored(text: $text);
            $state = $this->credentials->stateOf(set: $set);
            $toConvert = $state[$direction === self::ENCRYPT ? 'plain' : 'encrypted'];
            $isASet = $text === '' || json_decode($text) !== null || trim($text) === 'null';

            if ($toConvert !== []) {
                $texts[$column] = $this->textOf(set: $set, direction: $direction, gateway: $row->key_name, column: $column);
            }

            if ($toConvert !== [] || $state['unreadable'] !== [] || !$isASet) {
                $entries[] = [
                    'type' => (string) $row->settings_type,
                    'gateway' => (string) $row->key_name,
                    'column' => $column,
                    'converted' => $toConvert,
                    'unreadable' => $state['unreadable'],
                    'is_a_set' => $isASet,
                ];
            }
        }

        if ($apply && $texts !== []) {
            DB::table('addon_settings')->where('id', $id)->update($texts);
        }

        return $entries;
    }

    /**
     * @param array<array-key, mixed> $set
     * @throws RuntimeException when what would be written does not read back as what is there
     */
    private function textOf(array $set, string $direction, ?string $gateway, string $column): string
    {
        $converted = $direction === self::ENCRYPT ? $this->credentials->encrypted(set: $set) : $this->credentials->inPlainText(set: $set);
        $text = Json::encode($converted);

        if (!is_string($text) || $this->credentials->inPlainText(set: Json::decode($text)) !== $this->credentials->inPlainText(set: $set)) {
            throw new RuntimeException("{$gateway} ({$column}): what would be written does not read back as what is stored, so this row was left as it is.");
        }

        return $text;
    }
}
