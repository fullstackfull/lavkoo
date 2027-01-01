<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceLevel;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Writes what a shop says of the levels of a country: their names, which are asked for, and at which a customer may stop. */
final class CountryTemplates
{
    public function __construct(private readonly CountryForms $forms, private readonly ChosenLevels $chosen, private readonly SelectablePlaces $selectable, private readonly AuditLogger $audit)
    {
    }

    /** @param array<string, array{ar: string, en: string, use: string, chosen: bool}> $levels by code */
    public function save(string $country, array $levels, int $by): void
    {
        $before = $this->forms->template($country);
        $standing = array_column($before['levels'], null, 'code');
        $written = [];
        foreach (PlaceLevel::codes() as $code) {
            if (!isset($levels[$code]) && !isset($standing[$code])) {
                continue;
            }
            $level = $standing[$code] ?? ['code' => $code];
            if (isset($levels[$code])) {
                $level['names'] = array_filter(['ar' => $levels[$code]['ar'], 'en' => $levels[$code]['en']]) + ($level['names'] ?? []);
                $level['use'] = $levels[$code]['use'];
                $level['chosen'] = $levels[$code]['chosen'];
            }
            $written[] = $level;
        }

        DB::transaction(function () use ($country, $written, $before, $by): void {
            DB::table('geo_countries')->where('code', $country)->lockForUpdate()->first();
            DB::table('geo_country_templates')->updateOrInsert(['country_code' => $country], ['levels' => json_encode($written, JSON_UNESCAPED_UNICODE), 'fields' => json_encode($before['fields'], JSON_UNESCAPED_UNICODE), 'updated_by' => $by, 'updated_at' => now()]);
            $this->settle($country);
        });
        $this->audit->record(action: 'geography.template_written', before: ['levels' => $before['levels']], after: ['levels' => $written], context: ['country' => $country]);
    }

    /** Back to the template that comes with the software. */
    public function forget(string $country): void
    {
        DB::transaction(function () use ($country): void {
            DB::table('geo_countries')->where('code', $country)->lockForUpdate()->first();
            DB::table('geo_country_templates')->where('country_code', $country)->delete();
            $this->settle($country);
        });
        $this->audit->record(action: 'geography.template_forgotten', context: ['country' => $country]);
    }

    private function settle(string $country): void
    {
        $this->chosen->forget();
        $this->selectable->settle($country);
    }
}
