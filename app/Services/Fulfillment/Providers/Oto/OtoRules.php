<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoAccount;
use App\Models\OtoChoiceRule;
use App\Models\OtoGoodsKind;
use App\Models\OtoGoodsLimit;
use App\Models\OtoPickupPlace;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** What the owner decides about carriers, goods and warehouses. Every change of it is written down with who made it. */
class OtoRules
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param array{title: string, shop_id?: int|null, market?: string|null, pickup_location_code?: string|null, destination_country?: string|null, rank_by: string, carriers: list<string>, direct_carriers: list<string>} $rule */
    public function add(OtoAccount $account, array $rule): OtoChoiceRule
    {
        $made = OtoChoiceRule::create(['oto_account_id' => $account->id, 'is_used' => true] + $rule);
        $this->record('integration.oto_rule_added', $account, after: $made->toArray());

        return $made;
    }

    public function remove(OtoAccount $account, int $ruleId): void
    {
        $rule = OtoChoiceRule::where('oto_account_id', $account->id)->findOrFail($ruleId);
        $rule->delete();
        $this->record('integration.oto_rule_removed', $account, before: $rule->toArray());
    }

    /**
     * @param array<string, list<int>> $categories by kind of goods
     * @param array<string, list<string>> $carriers by kind of goods, those somebody confirmed it for
     */
    public function saveGoods(OtoAccount $account, array $categories, array $carriers): void
    {
        DB::transaction(function () use ($account, $categories, $carriers): void {
            OtoAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $before = ['categories' => OtoGoodsKind::get(['category_id', 'kind'])->toArray(), 'carriers' => OtoGoodsLimit::where('oto_account_id', $account->id)->get(['carrier_code', 'kind'])->toArray()];
            OtoGoodsKind::query()->delete();
            OtoGoodsLimit::where('oto_account_id', $account->id)->delete();
            foreach (OtoGoodsKind::KINDS as $kind) {
                foreach (array_unique($categories[$kind] ?? []) as $categoryId) {
                    OtoGoodsKind::create(['category_id' => $categoryId, 'kind' => $kind]);
                }
                foreach (array_unique($carriers[$kind] ?? []) as $carrier) {
                    OtoGoodsLimit::create(['oto_account_id' => $account->id, 'carrier_code' => $carrier, 'kind' => $kind, 'is_taken' => true]);
                }
            }
            $this->record('integration.oto_goods_changed', $account, before: $before, after: ['categories' => $categories, 'carriers' => $carriers]);
        });
    }

    /** @param array<int, array{is_used?: bool, source_mode: string, inventory_location_id?: int|null}> $places by row */
    public function savePlaces(OtoAccount $account, array $places): void
    {
        DB::transaction(function () use ($account, $places): void {
            $before = [];
            foreach (OtoPickupPlace::where('oto_account_id', $account->id)->whereKey(array_keys($places))->lockForUpdate()->get() as $place) {
                $before[$place->code] = $place->only(['is_used', 'source_mode', 'inventory_location_id']);
                $place->update(['is_used' => (bool) ($places[$place->id]['is_used'] ?? false), 'source_mode' => $places[$place->id]['source_mode'], 'inventory_location_id' => $places[$place->id]['inventory_location_id'] ?? null]);
            }
            $this->record('integration.oto_places_changed', $account, before: $before, after: $places);
        });
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function record(string $action, OtoAccount $account, array $before = [], array $after = []): void
    {
        $this->audit->record(action: $action, subject: ['type' => 'oto_account', 'id' => $account->id], before: $before, after: $after, country: $account->country === '' ? null : $account->country);
    }
}
