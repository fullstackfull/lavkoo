<?php

namespace App\Services\Odoo\StockAndOrders\Panel;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooPolicy;
use App\Services\AuditLogger;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\StockAndOrders\Orders\SaleOfTheShop;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Orders\SalesFromOdoo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Keeps what was decided about the sales of a scope. Whether sales are read or written at all is decided with the connection, and saving here opens neither. */
class SaleSettings
{
    private const WHAT_IS_TAKEN_IN = [SalesFromOdoo::MARK_FIELD, SalesFromOdoo::MARK_VALUE, SalesFromOdoo::MAKES_ORDERS];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @return array<string, mixed> with dotted names */
    public function of(OdooScope $scope): array
    {
        return Arr::dot($this->policy($scope)?->settings ?? []);
    }

    public function version(OdooScope $scope): int
    {
        return $this->policy($scope)?->version ?? 0;
    }

    /**
     * @param array<string, mixed> $decided with dotted names; null takes a decision back
     * @return bool false when somebody else changed it since the page was opened
     */
    public function save(OdooScope $scope, array $decided, int $version): bool
    {
        return DB::transaction(function () use ($scope, $decided, $version): bool {
            $policy = OdooPolicy::query()->where(['scope_id' => $scope->id, 'domain' => OdooDomain::Sales->value])->lockForUpdate()->first();
            if (($policy?->version ?? 0) !== $version) {
                return false;
            }
            $before = $policy?->settings ?? [];
            $after = $before;
            foreach ($decided as $name => $choice) {
                $choice === null ? Arr::forget($after, $name) : Arr::set($after, $name, $choice);
            }
            if ($after == $before) {
                return true;
            }
            $policy ??= new OdooPolicy(['scope_id' => $scope->id, 'domain' => OdooDomain::Sales->value]);
            $policy->fill(['settings' => $after, 'version' => $version + 1]);
            // Other sales would be taken in than those a person looked at.
            if (Arr::only(Arr::dot($after), self::WHAT_IS_TAKEN_IN) != Arr::only(Arr::dot($before), self::WHAT_IS_TAKEN_IN)) {
                $policy->previewed_at = null;
            }
            $policy->save();
            $this->audit->record(action: 'odoo.sale_settings_saved', subject: $policy, before: $before, after: $after);

            return true;
        });
    }

    /** @return list<string> what a sale cannot be told without */
    public function missing(OdooScope $scope): array
    {
        $settings = $this->of($scope) + SalePolicy::UNLESS_SAID;
        $ofMarketplaces = $settings[SalePolicy::TELLS . '.' . SaleOfTheShop::OF_A_MARKETPLACE] === true ? [SalePolicy::MARKETPLACE_CUSTOMER] : [];

        return array_values(array_filter([SalePolicy::DISCOUNT_PRODUCT, SalePolicy::SHIPPING_PRODUCT, SalePolicy::GUEST, ...$ofMarketplaces], static fn (string $name): bool => ($settings[$name] ?? null) === null));
    }

    private function policy(OdooScope $scope): ?OdooPolicy
    {
        return OdooPolicy::query()->where(['scope_id' => $scope->id, 'domain' => OdooDomain::Sales->value])->first();
    }
}
