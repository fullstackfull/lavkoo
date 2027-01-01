<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\TradePriceRule;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use Illuminate\Support\Facades\Date;

/** A record that did not change in Odoo is not looked at twice. Where something changed here instead, a tie or a decision, it is put among those the engine reads again. */
final readonly class HeardAgain
{
    /** What names an article by its variant, and is nothing to the shop until the article is tied. */
    private const PACKS = ['product.packaging', 'product.uom'];

    private const RULES = 'product.pricelist.item';

    public function __construct(private ReadsOdoo $odoo)
    {
    }

    /** @param list<int> $remoteIds */
    public function records(OdooScope $scope, OdooDomain $domain, string $model, array $remoteIds): void
    {
        foreach (array_chunk($remoteIds, 500) as $some) {
            OdooHeard::where(['scope_id' => $scope->id, 'domain' => $domain->value, 'model' => $model])->whereIn('remote_id', $some)
                ->update(['state' => OdooHeard::WAITING, 'due_at' => Date::now(), 'attempts' => 0]);
        }
    }

    /** The article, its variants, their packs and the lines of the price list, which were out of scope while nobody knew whose they are. @param list<int> $variants */
    public function article(OdooScope $scope, RemoteRef $template, array $variants): void
    {
        $this->records(scope: $scope, domain: OdooDomain::Catalogue, model: OdooTemplates::TEMPLATE, remoteIds: [$template->id]);
        $this->records(scope: $scope, domain: OdooDomain::Catalogue, model: OdooTemplates::VARIANT, remoteIds: $variants);
        $this->records(scope: $scope, domain: OdooDomain::Prices, model: OdooTemplates::VARIANT, remoteIds: $variants);
        foreach (self::PACKS as $model) {
            $this->found(scope: $scope, domain: OdooDomain::Catalogue, model: $model, where: [['product_id', 'in', $variants]]);
        }
        $this->found(scope: $scope, domain: OdooDomain::Prices, model: self::RULES, where: ['|', ['product_tmpl_id', '=', $template->id], ['product_id', 'in', $variants]]);
    }

    /** @param list<int> $variants */
    public function pricesOf(OdooScope $scope, int $productId, array $variants): void
    {
        $rules = TradePriceRule::where(['scope_id' => $scope->id, 'product_id' => $productId])->pluck('remote_id')->all();
        $this->records(scope: $scope, domain: OdooDomain::Prices, model: self::RULES, remoteIds: $rules);
        $this->records(scope: $scope, domain: OdooDomain::Prices, model: OdooTemplates::VARIANT, remoteIds: $variants);
    }

    /** Asks Odoo only where something of the kind was heard at all. @param list<array{0: string, 1: string, 2: mixed}|string> $where */
    private function found(OdooScope $scope, OdooDomain $domain, string $model, array $where): void
    {
        if (!OdooHeard::where(['scope_id' => $scope->id, 'domain' => $domain->value, 'model' => $model])->exists()) {
            return;
        }
        $ids = [];
        foreach ($this->odoo->all(scope: $scope, model: $model, where: $where, fields: []) as $record) {
            $ids[] = $record->ref->id;
        }
        $this->records(scope: $scope, domain: $domain, model: $model, remoteIds: $ids);
    }
}
