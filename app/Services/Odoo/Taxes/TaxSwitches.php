<?php

namespace App\Services\Odoo\Taxes;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** What of the tax work is on, for each company by itself. Nothing is on until somebody opens it, and a company nobody named is off. */
class TaxSwitches
{
    /** Decides the tax of new documents and keeps the decision. Changes no price and no document. */
    public const DECIDE = 'decide';

    /** Lets a document whose tax is not decided wait before it goes to Odoo. */
    public const HOLD = 'hold';

    /** Gives the taxes of both sides to the matching centre. */
    public const COMPARE = 'compare';

    /** Tries out, without sending anything, what a document for the authority would lack. */
    public const REHEARSE = 'rehearse';

    public const ALL = [self::DECIDE, self::HOLD, self::COMPARE, self::REHEARSE];

    private const SETTING = 'odoo_tax_switches';

    public function isOn(string $ability, ?int $legalEntityId): bool
    {
        return $legalEntityId !== null && in_array($ability, $this->all()[$legalEntityId] ?? [], true);
    }

    public function set(string $ability, int $legalEntityId, bool $isOn, ?string $country = null): void
    {
        if (!in_array($ability, self::ALL, true)) {
            return;
        }

        DB::transaction(function () use ($ability, $legalEntityId, $isOn, $country): void {
            $row = BusinessSetting::query()->where('type', self::SETTING)->lockForUpdate()->value('value');
            $before = json_decode((string) $row, true) ?: [];
            $of = array_diff($before[$legalEntityId] ?? [], [$ability]);
            $after = array_filter([$legalEntityId => array_values($isOn ? [...$of, $ability] : $of)] + $before);

            BusinessSetting::query()->updateOrInsert(['type' => self::SETTING], ['value' => json_encode((object) $after), 'updated_at' => now()]);
            app(AuditLogger::class)->recordOrFail(
                action: 'odoo.taxes.switch',
                subject: ['type' => 'legal_entity', 'id' => (string) $legalEntityId],
                before: ['on' => $before[$legalEntityId] ?? []],
                after: ['on' => $after[$legalEntityId] ?? []],
                country: $country,
            );
        });

        clearWebConfigCacheKeys();
    }

    /** @return array<int, list<string>> */
    private function all(): array
    {
        $kept = getWebConfig(name: self::SETTING);

        return is_array($kept) ? $kept : [];
    }
}
