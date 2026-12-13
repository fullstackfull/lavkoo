<?php

namespace Modules\TaxModule\app\Traits;


use App\Services\Storefront\StorefrontTax;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Tax;
use Modules\TaxModule\app\Models\Taxable;
use Illuminate\Support\Facades\Cache;

trait VatTaxManagement
{
    use VatTaxConfiguration;

    public static function getTaxSystemType($getTaxVatList = true, $tax_payer = 'vendor'): array
    {
        $storefrontTax = app(StorefrontTax::class);
        $cacheKey = $storefrontTax->cacheKey(payer: $tax_payer, withVat: $getTaxVatList);

        $cacheKeys = Cache::get('cache_tax_system_types_and_config', []);
        if (!in_array($cacheKey, $cacheKeys)) {
            $cacheKeys[] = $cacheKey;
            Cache::put('cache_tax_system_types_and_config', $cacheKeys, 60 * 60 * 24 * 7);
        }

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($getTaxVatList, $tax_payer, $storefrontTax) {
            if (getCheckAddonPublishedStatus('TaxModule')) {
                $systemTaxVat = $storefrontTax->setupInForce(payer: $tax_payer);

                if (!$systemTaxVat) {
                    $systemTaxVat = self::getAddInitSystemVatTax();
                    return [
                        'SystemTaxVat' => $systemTaxVat ?? null,
                        'SystemTaxVatType' => $systemTaxVat?->tax_type ?? 'order_wise',
                        'is_included' => $systemTaxVat?->is_included ?? 0,
                        'productWiseTax' => false,
                        'categoryWiseTax' => false,
                        'taxVats' => []
                    ];
                }

                if ($getTaxVatList) {
                    $taxVats = Tax::where('is_active', 1)->where('is_default', 1)->get();
                }

                if ($systemTaxVat?->tax_type == 'product_wise') {
                    $productWiseTax = true;
                } elseif ($systemTaxVat?->tax_type == 'category_wise') {
                    $categoryWiseTax = true;
                }
            }

            return [
                'SystemTaxVat' => $systemTaxVat ?? null,
                'SystemTaxVatType' => $systemTaxVat?->tax_type ?? 'order_wise',
                'is_included' => $systemTaxVat?->is_included ?? 0,
                'productWiseTax' => $productWiseTax ?? false,
                'categoryWiseTax' => $categoryWiseTax ?? false,
                'taxVats' => $taxVats ?? collect([])
            ];
        });
    }


    /** The tax configuration of the market an order belongs to: an edit made in a panel, which serves no storefront, taxes an order under the setup it was placed under. */
    public static function getTaxSystemTypeOfOrder(object|array $order, $getTaxVatList = true, $tax_payer = 'vendor'): array
    {
        return app(StorefrontTax::class)->withinOrder(order: $order, callback: fn (): array => self::getTaxSystemType($getTaxVatList, $tax_payer));
    }


    public static function getAddTaxData($taxableType, $taxableId, $taxIds = [], $taxFor = 'tax_for_orders'): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'TaxModule')) {
            return;
        }

        self::attachEachTax(taxableType: $taxableType, taxableId: $taxableId, taxIds: $taxIds ?? [], taxFor: $taxFor);
    }


    public static function getUpdateTaxData($taxableType, $taxableId, $taxIds = [], $oldTaxIds = [], $taxFor = 'tax_for_orders'): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'TaxModule')) {
            return;
        }

        $newTaxVatIds = array_map('intval', $taxIds ?? []);
        sort($newTaxVatIds);
        sort($oldTaxIds);

        if ($newTaxVatIds == $oldTaxIds) {
            return;
        }

        // Half an edit is worse than none: with taxes to attach and no setup to name, the delete below would clear the list and the
        // insert could write nothing in its place, so the old attachments are kept and the edit is not started.
        if ($newTaxVatIds !== [] && self::theDefaultTaxSetup() === null) {
            return;
        }

        Taxable::where('taxable_type', $taxableType)
            ->where('taxable_id', $taxableId)
            ->where('tax_for', $taxFor)
            ->whereIn('tax_id', $oldTaxIds)
            ->delete();

        self::attachEachTax(taxableType: $taxableType, taxableId: $taxableId, taxIds: $taxIds ?? [], taxFor: $taxFor);
    }

    /**
     * One row per tax, each naming the taxable it belongs to and the shop's own setup.
     *
     * `taxables.system_tax_setup_id` is a `foreignId` and therefore NOT NULL (`2025_05_26_120912_create_taxables_table`), so where the
     * shop has no active default setup there is no row an attachment could point at: nothing is written, rather than an id read off an
     * absent row.
     *
     * @param array<int|string, mixed> $taxIds
     */
    private static function attachEachTax(string $taxableType, $taxableId, array $taxIds, string $taxFor): void
    {
        if ($taxIds === []) {
            return;
        }

        $setup = self::theDefaultTaxSetup();
        if ($setup === null) {
            return;
        }

        foreach ($taxIds as $taxId) {
            Taxable::create([
                'taxable_type' => $taxableType,
                'taxable_id' => $taxableId,
                'system_tax_setup_id' => $setup->id,
                'tax_id' => $taxId,
                'tax_for' => $taxFor,
            ]);
        }
    }

    /** The setup every attachment names: the one the shop has marked both active and default, or none. */
    private static function theDefaultTaxSetup(): ?SystemTaxSetup
    {
        return SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
    }

}
