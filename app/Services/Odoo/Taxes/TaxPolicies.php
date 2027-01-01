<?php

namespace App\Services\Odoo\Taxes;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use Illuminate\Support\Facades\DB;

/** What a company answered about its own taxes and nobody may answer for it: on which day a sale is taxed, who collects on each marketplace, which side works the tax out. */
class TaxPolicies
{
    public const PLACED = 'placed';
    public const DELIVERED = 'delivered';
    public const DAYS = [self::PLACED, self::DELIVERED];

    public const COLLECTORS = [TaxQuestion::BY_THE_COMPANY, TaxQuestion::BY_THE_PLATFORM];

    /** The side whose amount goes into the documents. The other one is only compared with it. */
    public const SHOP = 'shop';
    public const ODOO = 'odoo';
    public const SIDES = [self::SHOP, self::ODOO];

    private const SETTING = 'odoo_tax_policies';

    public function dayOf(int $legalEntityId): ?string
    {
        return $this->answer($legalEntityId, 'day', self::DAYS);
    }

    public function sideOf(int $legalEntityId): ?string
    {
        return $this->answer($legalEntityId, 'side', self::SIDES);
    }

    public function collectorOf(int $legalEntityId, string $channel): ?string
    {
        return $this->answer($legalEntityId, 'collector:' . $channel, self::COLLECTORS);
    }

    /** @return array<string, string> */
    public function of(int $legalEntityId): array
    {
        return $this->all()[$legalEntityId] ?? [];
    }

    /** @param array<string, string|null> $answers null takes an answer back */
    public function save(int $legalEntityId, array $answers, ?string $country = null): void
    {
        DB::transaction(function () use ($legalEntityId, $answers, $country): void {
            $all = json_decode((string) BusinessSetting::query()->where('type', self::SETTING)->lockForUpdate()->value('value'), true) ?: [];
            $before = $all[$legalEntityId] ?? [];
            $all[$legalEntityId] = array_filter(array_merge($before, $answers), static fn (?string $answer): bool => $answer !== null && $answer !== '');

            BusinessSetting::query()->updateOrInsert(['type' => self::SETTING], ['value' => json_encode((object) array_filter($all)), 'updated_at' => now()]);
            app(AuditLogger::class)->recordOrFail(
                action: 'odoo.taxes.policy',
                subject: ['type' => 'legal_entity', 'id' => (string) $legalEntityId],
                before: $before,
                after: $all[$legalEntityId],
                country: $country,
            );
        });

        clearWebConfigCacheKeys();
    }

    /** @param list<string> $allowed */
    private function answer(int $legalEntityId, string $about, array $allowed): ?string
    {
        $answer = $this->of($legalEntityId)[$about] ?? null;

        return in_array($answer, $allowed, true) ? $answer : null;
    }

    /** @return array<int, array<string, string>> */
    private function all(): array
    {
        $kept = getWebConfig(name: self::SETTING);

        return is_array($kept) ? $kept : [];
    }
}
