<?php

namespace App\Services\Fulfillment\Decision;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Storefront\ProductCountry;
use Illuminate\Support\Facades\DB;

/** What the owner chose for each market, kept as one setting for each question. A market nobody chose for has no answer. */
final readonly class ChoicesOfTheMarkets
{
    public function __construct(private AuditLogger $audit)
    {
    }

    /** @return array<string, mixed> empty where nobody chose */
    public function of(string $setting, ?string $market): array
    {
        $said = getWebConfig(name: $setting);
        $all = is_string($said) ? (json_decode($said, true) ?: []) : (array) $said;

        return $market === null ? [] : (array) ($all[$market] ?? []);
    }

    /**
     * @param array<string, mixed> $choice
     * @param list<Reason> $wrong what else is wrong with it
     * @throws NotAllowed where anything is, or the market is not there
     */
    public function write(string $setting, string $market, array $choice, string $action, array $wrong = []): void
    {
        if (!in_array($market, ProductCountry::offered(), true)) {
            $wrong = [new Reason(key: 'this_market_is_not_there'), ...$wrong];
        }
        if ($wrong !== []) {
            throw new NotAllowed($wrong);
        }

        DB::transaction(function () use ($setting, $market, $choice, $action): void {
            $kept = BusinessSetting::query()->where('type', $setting)->lockForUpdate()->value('value');
            $all = json_decode((string) $kept, true) ?: [];
            $before = $all[$market] ?? null;
            $all[$market] = $choice;
            BusinessSetting::query()->updateOrCreate(['type' => $setting], ['value' => json_encode($all)]);
            $this->audit->record(action: $action, subject: ['type' => 'market', 'id' => $market], before: $before, after: $choice);
        });
        clearWebConfigCacheKeys();
    }
}
