<?php

namespace App\Services\Advertising;

use App\Models\AnalyticScript;
use App\Services\Advertising\Houses\AdHouse;
use App\Services\Advertising\Houses\GoogleAnalytics;
use App\Services\Advertising\Houses\Meta;
use App\Services\Advertising\Houses\TikTok;
use App\Services\Storefront\MarketOfASettingsRow;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/** The houses a server can tell a sale to, and the key each of them gave the shop for it. A key is encrypted, and no page is ever given one back. */
final class AdKeys
{
    public const HOUSES = [Meta::class, TikTok::class, GoogleAnalytics::class];

    private const TABLE = 'analytic_scripts';

    public function __construct(private readonly MarketOfASettingsRow $markets)
    {
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_map(static fn (string $house): string => app($house)->type(), self::HOUSES);
    }

    /** @return list<array{house: AdHouse, number: string, key: string}> the houses that are on in a market and gave a key */
    public function inUse(?string $market): array
    {
        $rows = $this->rowsOf(market: $market)->where('is_active', true)->keyBy('type');
        $inUse = [];
        foreach (self::HOUSES as $class) {
            $house = app($class);
            $row = $rows->get($house->type());
            $key = $row === null ? '' : $this->opened(sealed: $row->getAttribute('server_key'));
            if ($key !== '' && filled($row?->script_id)) {
                $inUse[] = ['house' => $house, 'number' => trim((string) $row->script_id), 'key' => $key];
            }
        }

        return $inUse;
    }

    /** @return list<string> the houses that cannot match an event of the server with one of the browser: with a key, the browser leaves the sale to the server */
    public function toldByTheServerAlone(?string $market): array
    {
        $mine = app(GoogleAnalytics::class)->type();

        return in_array($mine, array_map(static fn (array $one): string => $one['house']->type(), $this->inUse(market: $market)), true) ? [$mine] : [];
    }

    /** @return Collection<string, array{type: string, is_on: bool, has_number: bool, has_key: bool}> */
    public function states(?string $market): Collection
    {
        $rows = $this->rowsOf(market: $market)->keyBy('type');

        return collect(self::types())->mapWithKeys(fn (string $type): array => [$type => [
            'type' => $type,
            'is_on' => (bool) $rows->get($type)?->is_active,
            'has_number' => filled($rows->get($type)?->script_id),
            'has_key' => $this->opened(sealed: $rows->get($type)?->getAttribute('server_key')) !== '',
        ]]);
    }

    /** @param array<string, string|null> $market the columns that tell one market's row from another's */
    public function keep(string $type, array $market, ?string $key): void
    {
        AnalyticScript::query()->withoutGlobalScopes()->firstOrNew(['type' => $type] + $market)
            ->forceFill(['name' => ucwords(str_replace('_', ' ', $type)), 'server_key' => $key === null ? null : Crypt::encryptString($key)])
            ->save();
    }

    private function rowsOf(?string $market): Collection
    {
        return $this->markets->servedIn(
            rows: AnalyticScript::query()->withoutGlobalScopes()->whereIn('type', self::types())->get(),
            table: self::TABLE,
            market: $market,
        );
    }

    private function opened(?string $sealed): string
    {
        return blank($sealed) ? '' : trim((string) rescue(static fn (): string => Crypt::decryptString($sealed), rescue: '', report: false));
    }
}
