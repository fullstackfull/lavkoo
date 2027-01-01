<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Category;
use App\Models\Product;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;

/**
 * Hears an article of Odoo. One that is tied brings its approved fields; one that is not is proposed to a person, or brought in hidden where the scope says so. The description, the
 * translations, the words for search engines and the publishing stay the shop's.
 */
final class HearsTemplates extends HearsByPlan
{
    public function __construct(
        TradeDoor $door,
        private readonly OdooTemplates $templates,
        private readonly ProductFacts $facts,
        private readonly BringsInProducts $bringsIn,
        private readonly FindsOurProduct $finds,
        private readonly TiesProducts $ties,
        private readonly Pictures $pictures,
    ) {
        parent::__construct(door: $door);
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Catalogue;
    }

    public function model(): string
    {
        return OdooTemplates::TEMPLATE;
    }

    public function fields(OdooScope $scope): array
    {
        return $this->templates->fields($scope);
    }

    /** An archived article is news too, and Odoo leaves those out unless it is asked. */
    public function where(OdooScope $scope): array
    {
        return [['active', 'in', [true, false]]];
    }

    public function alsoChangesWith(): array
    {
        return ['product.product:product_tmpl_id'];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        $local = $this->door->links->localOf(scope: $scope, remote: $record->ref, type: 'product');
        if ($local === null) {
            return $this->unknown(scope: $scope, record: $record);
        }
        $product = Product::withoutGlobalScopes()->lockForUpdate()->find($local->id);

        return $product === null ? Plan::nothing(InboundResult::OutOfScope) : $this->known(scope: $scope, record: $record, product: $product, local: $local);
    }

    private function known(OdooScope $scope, RemoteRecord $record, Product $product, LocalRef $local): Plan
    {
        $label = (string) $product->getRawOriginal('name');
        $there = array_filter($this->facts->ofOdoo(scope: $scope, template: $record), fn (string $field): bool => $this->door->hears(scope: $scope, domain: $this->domain(), field: "product.{$field}"), ARRAY_FILTER_USE_KEY);
        $agreed = $this->door->links->lastAgreed(scope: $scope, local: $local, model: OdooTemplates::TEMPLATE);
        $merged = FieldMerge::into(
            here: $this->facts->ofTheShop(scope: $scope, product: $product),
            there: $this->usable(scope: $scope, facts: $there),
            agreed: $agreed,
            decides: $this->door->decides(scope: $scope, domain: $this->domain(), group: 'product', offers: 'odoo', remote: $record->ref),
        );
        $plan = $this->settle(scope: $scope, record: $record, local: $local, merged: $merged, label: $label, write: fn (array $take) => $this->write(scope: $scope, product: $product, take: $take));

        $isArchived = !RemoteValue::yes(record: $record, field: 'active');
        $was = $agreed['archive'] ?? TellsCatalogue::IN_USE;
        $isNews = $isArchived !== ($was !== TellsCatalogue::IN_USE) && $this->door->hears(scope: $scope, domain: $this->domain(), field: 'product.archive');
        $isShown = (int) $product->status === 1;

        return new Plan(
            result: $isNews && $isArchived && $isShown && $plan->result !== InboundResult::Conflict ? InboundResult::Updated : $plan->result,
            do: function () use ($plan, $scope, $record, $product, $local, $isNews, $isArchived, $isShown): void {
                ($plan->do)();
                $this->door->agree(scope: $scope, local: $local, remote: $record->ref, agreed: ['stocked' => $this->templates->isStocked($record) ? '1' : '0']);
                if ($isNews) {
                    // Taken out of use there, it is hidden here. Back in use there, it stays hidden until somebody shows it.
                    if ($isArchived && $isShown) {
                        $product->status = 0;
                        $product->save();
                    }
                    $this->door->agree(scope: $scope, local: $local, remote: $record->ref, agreed: ['archive' => $isArchived ? TellsCatalogue::ARCHIVED_THERE : TellsCatalogue::IN_USE]);
                }
                $this->pictures->hear(scope: $scope, product: $product, template: $record->ref);
            },
        );
    }

    private function unknown(OdooScope $scope, RemoteRecord $record): Plan
    {
        $label = RemoteValue::text(record: $record, field: 'name') ?? '';
        $variants = $this->templates->variants(scope: $scope, template: $record->ref->id);
        $candidates = $this->finds->candidatesOf(scope: $scope, variants: $variants);
        if (!RemoteValue::yes(record: $record, field: 'active') || (!RemoteValue::yes(record: $record, field: 'sale_ok') && $candidates === [])) {
            // Gifts, samples, materials and what was put away are not goods of a shop.
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $sure = $this->finds->sureOne(scope: $scope, variants: $variants, candidates: $candidates);
        if ($sure !== null && $this->door->isOn(scope: $scope, domain: $this->domain(), setting: 'tie_by_code')) {
            return new Plan(result: InboundResult::Updated, do: function () use ($scope, $record, $sure, $variants): void {
                $this->ties->tie(scope: $scope, productId: $sure['product_id'], template: $record->ref, variants: $variants, lines: $sure['lines']);
                $this->door->questions->close(scope: $scope, remote: $record->ref);
                // The two were never compared: where they differ, a person says which is right.
                $this->plan(scope: $scope, record: $record)->do?->__invoke();
            });
        }
        $reason = $candidates === [] ? 'nothing_here_has_its_code' : ($sure === null ? 'several_may_be_it' : 'one_here_has_its_code');
        $details = ['candidates' => $candidates, 'sure' => $sure === null ? null : ['product_id' => $sure['product_id'], 'lines' => $sure['lines']]];
        $decision = $this->door->questions->whatToDoWith(scope: $scope, remote: $record->ref, local: null, reason: $reason, details: $details);
        if ($decision === 'apart') {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $mayCreate = $decision === 'create' || ($candidates === [] && $this->door->isOn(scope: $scope, domain: $this->domain(), setting: 'bring_in_products'));
        if (!$mayCreate) {
            return $this->askWhich(scope: $scope, record: $record, reason: $reason, label: $label, details: $details);
        }
        $draft = $this->bringsIn->draft(scope: $scope, template: $record, variants: $variants);

        return is_string($draft)
            ? $this->refuse(scope: $scope, record: $record, reason: $draft, label: $label)
            : new Plan(result: InboundResult::Created, do: function () use ($scope, $record, $variants, $draft): void {
                $product = $this->bringsIn->create(scope: $scope, template: $record, draft: $draft);
                $this->ties->tie(scope: $scope, productId: $product->id, template: $record->ref, variants: $variants, lines: $draft['lines'], agreed: array_intersect_assoc($this->facts->ofTheShop(scope: $scope, product: $product), $this->facts->ofOdoo(scope: $scope, template: $record)) + ['archive' => TellsCatalogue::IN_USE, 'stocked' => $this->templates->isStocked($record) ? '1' : '0']);
                $this->door->questions->close(scope: $scope, remote: $record->ref);
                $this->pictures->hear(scope: $scope, product: $product, template: $record->ref);
            });
    }

    /** A category that is not tied and a weight that is no whole gram cannot be written here. @param array<string, string|null> $facts @return array<string, string|null> */
    private function usable(OdooScope $scope, array $facts): array
    {
        if (isset($facts['category']) && $this->categoryHere(scope: $scope, remote: (int) $facts['category']) === null) {
            unset($facts['category']);
        }
        if (isset($facts['weight']) && ProductFacts::grams($facts['weight']) === null) {
            unset($facts['weight']);
        }

        return $facts;
    }

    private function categoryHere(OdooScope $scope, int $remote): ?Category
    {
        $local = $this->door->links->localOf(scope: $scope, remote: new RemoteRef(model: 'product.category', id: $remote), type: 'category');

        return $local === null ? null : Category::withoutGlobalScopes()->find($local->id);
    }

    /** @param array<string, string|null> $take */
    private function write(OdooScope $scope, Product $product, array $take): void
    {
        foreach ($take as $field => $value) {
            match ($field) {
                'name' => $product->name = (string) $value,
                'weight' => $product->weight_grams = ProductFacts::grams((string) $value),
                'customs_code' => $product->hs_code = $value,
                'category' => $product->forceFill(CategoryOfAProduct::columns($this->categoryHere(scope: $scope, remote: (int) $value))),
            };
        }
        $product->save();
    }
}
