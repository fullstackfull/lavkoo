<?php

namespace App\Services\Odoo\Taxes;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use Illuminate\Support\Facades\DB;

/** What a company chose about its own taxes: on which day a sale is taxed. Until it chooses, the day of the order counts, as the owner decided. */
class TaxPolicies
{
    public const PLACED = 'placed';
    public const DELIVERED = 'delivered';
    public const DAYS = [self::PLACED, self::DELIVERED];

    /** The side is answered in TaxAnswers now. The name stays for the part of the expenses, which still says it here. */
    public const SHOP = TaxAnswers::SHOP;

    private const SETTING = 'odoo_tax_policies';

    public function dayOf(int $legalEntityId): string
    {
        return $this->answer($legalEntityId, 'day', self::DAYS) ?? self::PLACED;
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
