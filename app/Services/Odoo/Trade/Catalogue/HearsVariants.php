<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\DigitalProductVariation;
use App\Models\Product;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\ProductVariantSku;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\HeardAgain;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;
use App\Services\Storefront\StorefrontCatalog;

/** Hears one variant of Odoo: its code and its barcode. A variant of an article that is tied finds its line by its code within that product alone; any other waits. */
final class HearsVariants extends HearsByPlan
{
    public function __construct(
        TradeDoor $door,
        private readonly LinesOfAProduct $lines,
        private readonly Packs $packs,
        private readonly ProductCodeScope $codes,
        private readonly ProductVariantSku $skus,
        private readonly HeardAgain $again,
    ) {
        parent::__construct(door: $door);
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Catalogue;
    }

    public function model(): string
    {
        return OdooTemplates::VARIANT;
    }

    public function fields(OdooScope $scope): array
    {
        return ['default_code', 'barcode', 'weight', 'active', 'product_tmpl_id', 'display_name', 'company_id'];
    }

    public function where(OdooScope $scope): array
    {
        return [['active', 'in', [true, false]]];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        $local = $this->door->links->localOf(scope: $scope, remote: $record->ref, type: 'product');
        $template = new RemoteRef(model: OdooTemplates::TEMPLATE, id: RemoteValue::id(record: $record, field: 'product_tmpl_id') ?? 0);
        $owner = $local ?? $this->door->links->localOf(scope: $scope, remote: $template, type: 'product');
        // While the article itself is not tied, the question is asked once, of the article.
        $product = $owner === null ? null : Product::withoutGlobalScopes()->lockForUpdate()->find($owner->id);
        if ($product === null) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $lines = $this->lines->of($product) ?? [];
        $line = $local === null
            ? $this->lineFor(scope: $scope, record: $record, product: $product, lines: $lines)
            : (array_values(array_filter($lines, static fn (Line $line): bool => $line->key === $local->line))[0] ?? null);
        if ($line === null) {
            return $this->withoutALine(scope: $scope, record: $record, product: $product, wasTied: $local !== null);
        }

        return $this->known(scope: $scope, record: $record, product: $product, line: $line, isAlone: count($lines) === 1);
    }

    private function known(OdooScope $scope, RemoteRecord $record, Product $product, Line $line, bool $isAlone): Plan
    {
        $of = TellsCatalogue::ref(productId: $product->id, line: $line->key);
        $codeField = $line->key === '' ? 'code' : 'variant_sku';
        $offered = [$codeField => RemoteValue::text(record: $record, field: 'default_code')] + ($isAlone ? ['barcode' => RemoteValue::text(record: $record, field: 'barcode')] : []);
        $merged = FieldMerge::into(
            here: [$codeField => $line->sku, 'barcode' => trim((string) $product->barcode) ?: null],
            there: array_filter($offered, fn (string $field): bool => $this->door->hears(scope: $scope, domain: $this->domain(), field: "product.{$field}"), ARRAY_FILTER_USE_KEY),
            agreed: $this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::VARIANT),
            decides: $this->door->decides(scope: $scope, domain: $this->domain(), group: 'product', offers: 'odoo', remote: $record->ref),
        );
        $label = trim($product->getRawOriginal('name') . ' ' . $line->key);
        $taken = $this->takenElsewhere(product: $product, take: $merged->take);
        if ($taken !== []) {
            return $this->refuse(scope: $scope, record: $record, reason: 'another_product_here_has_this_code', label: $label, details: ['codes' => $taken]);
        }
        $plan = $this->settle(scope: $scope, record: $record, local: $of, merged: $merged, label: $label, write: fn (array $take) => $this->write(product: $product, line: $line, take: $take));

        $isWeighedAnew = $line->values !== [] && ProductFacts::weight(RemoteValue::amount(record: $record, field: 'weight')) !== ($this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::VARIANT)['weight'] ?? null);

        return new Plan(result: $plan->result, do: function () use ($plan, $scope, $record, $product, $line, $isAlone, $isWeighedAnew): void {
            ($plan->do)();
            if ($isWeighedAnew) {
                // The weight is the article's here, and nothing of the article itself changed there.
                $this->again->records(scope: $scope, domain: $this->domain(), model: OdooTemplates::TEMPLATE, remoteIds: [RemoteValue::id(record: $record, field: 'product_tmpl_id')]);
            }
            if (!$isAlone) {
                $this->packs->keep(
                    scope: $scope, remote: $record->ref, productId: $product->id, line: $line->key, name: '', barcode: RemoteValue::text(record: $record, field: 'barcode'), quantity: '1',
                    isActive: RemoteValue::yes(record: $record, field: 'active'),
                );
            }
        });
    }

    /** @param list<Line> $lines */
    private function lineFor(OdooScope $scope, RemoteRecord $record, Product $product, array $lines): ?Line
    {
        $code = RemoteValue::text(record: $record, field: 'default_code');
        $free = array_filter($lines, fn (Line $line): bool => $this->door->links->remoteOf(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: $line->key), model: OdooTemplates::VARIANT) === null);
        $fits = array_values(array_filter($free, static fn (Line $line): bool => $code !== null && $line->sku === $code));

        return count($fits) === 1 ? $fits[0] : null;
    }

    private function withoutALine(OdooScope $scope, RemoteRecord $record, Product $product, bool $wasTied): Plan
    {
        $code = RemoteValue::text(record: $record, field: 'default_code') ?? RemoteValue::text(record: $record, field: 'barcode');
        if ($wasTied || $code === null || !RemoteValue::yes(record: $record, field: 'active')) {
            // Odoo makes every combination of the values by itself; one that nobody gave a code is no article.
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $details = ['product_id' => $product->id, 'code' => $code];
        $reason = 'the_product_here_has_no_such_variant';
        if ($this->door->questions->whatToDoWith(scope: $scope, remote: $record->ref, local: null, reason: $reason, details: $details) === 'apart') {
            return Plan::nothing(InboundResult::OutOfScope);
        }

        return $this->askWhich(scope: $scope, record: $record, reason: $reason, label: RemoteValue::text(record: $record, field: 'display_name') ?? $code, details: $details);
    }

    /** @param array<string, string|null> $take @return list<string> */
    private function takenElsewhere(Product $product, array $take): array
    {
        $country = $product->{StorefrontCatalog::COLUMN} ?: null;
        $taken = [];
        foreach ($take as $field => $value) {
            $isTaken = match ($field) {
                'barcode' => $this->codes->isBarcodeTaken(barcode: (string) $value, country: $country, ignoreProductId: $product->id),
                'code' => $this->codes->isCodeTaken(code: (string) $value, country: $country, ignoreProductId: $product->id),
                default => $this->skus->heldByAnotherProduct(sku: (string) $value, country: $country, ignoreProductId: $product->id) !== null
                    || in_array($value, array_map(static fn (Line $line): ?string => $line->sku, $this->lines->of($product) ?? []), true),
            };
            if ($isTaken) {
                $taken[] = (string) $value;
            }
        }

        return $taken;
    }

    /** @param array<string, string|null> $take */
    private function write(Product $product, Line $line, array $take): void
    {
        if (array_key_exists('barcode', $take)) {
            $product->barcode = $take['barcode'];
        }
        if (array_key_exists('code', $take)) {
            $product->code = $take['code'];
        }
        if (array_key_exists('variant_sku', $take)) {
            if ($product->product_type === 'digital') {
                DigitalProductVariation::where(['product_id' => $product->id, 'variant_key' => $line->key])->first()?->update(['sku' => $take['variant_sku']]);
            } else {
                $product->variation = json_encode(array_map(
                    static fn (array $variant): array => ($variant['type'] ?? null) === $line->key ? ['sku' => $take['variant_sku']] + $variant : $variant,
                    LinesOfAProduct::list($product->variation),
                ));
            }
        }
        $product->save();
    }
}
