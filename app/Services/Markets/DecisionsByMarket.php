<?php

namespace App\Services\Markets;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontDecisionRecord;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** One setting that holds what each market decided, by the code of the market. A market that decided nothing is not in it. */
final class DecisionsByMarket
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function of(string $setting, string $storefront): mixed
    {
        $decided = getWebConfig($setting);

        return is_array($decided) ? $decided[strtoupper(trim($storefront))] ?? null : null;
    }

    /**
     * @param mixed $decision null takes the decision back
     * @throws InvalidArgumentException with the reason, when nothing is written
     */
    public function write(string $setting, string $storefront, mixed $decision, string $by, string $action): void
    {
        $code = strtoupper(trim($storefront));

        if (trim($by) === '' || StorefrontDecisionRecord::namesATool($by)) {
            throw new InvalidArgumentException('What a market goes by is decided by a person with the authority.');
        }

        if (MarketRegister::isRetired($code)) {
            throw new InvalidArgumentException("{$code} is retired: take it back before changing it.");
        }

        DB::transaction(function () use ($setting, $code, $decision, $by, $action): void {
            $row = BusinessSetting::query()->where('type', $setting)->lockForUpdate()->first();
            $decided = json_decode((string) $row?->value, true) ?: [];
            $before = $decided[$code] ?? null;
            unset($decided[$code]);
            $decided += $decision === null ? [] : [$code => $decision];

            BusinessSetting::query()->updateOrInsert(['type' => $setting], ['value' => json_encode($decided, JSON_FORCE_OBJECT), 'updated_at' => now()]);
            $this->audit->recordOrFail(
                action: $action,
                subject: ['type' => 'storefront', 'id' => $code],
                before: ['decision' => $before],
                after: ['decision' => $decision],
                context: ['by' => trim($by)],
                country: $code,
            );
        });

        clearWebConfigCacheKeys();
    }
}
