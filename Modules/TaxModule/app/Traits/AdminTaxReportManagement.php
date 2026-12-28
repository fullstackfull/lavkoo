<?php

namespace Modules\TaxModule\app\Traits;


use App\Services\Reports\ReportWindow;
use App\Utils\RequestText;
use Modules\TaxModule\app\Models\Tax;


trait AdminTaxReportManagement
{
    use VatTaxConfiguration;

    public static function getTaxRates($request): array
    {
        $allTaxIds = collect([
            ...($request->tax_rate ?? []),
            ...($request->tax_on_delivery_charge_commission ?? []),
            ...($request->tax_on_order_commission ?? []),
        ])->unique()->filter()->values();

        $isEveryRate = in_array('all', (array) $request['tax_rate'], true);
        $taxRates = Tax::when(!$isEveryRate, static fn ($query) => $query->whereIn('id', $allTaxIds))->get()->keyBy('id');
        $chosen = $isEveryRate ? $taxRates->keys()->all() : ($request['tax_rate'] ?? []);

        if ($request['calculate_tax_on'] == 'all_source') {
            $taxOnDeliveryChargeCommission = $taxRates->only($chosen);
            $taxOnOrderCommission = $taxRates->only($chosen);
        } else {
            $taxOnDeliveryChargeCommission = $taxRates->only($request['tax_on_delivery_charge_commission'] ?? []);
            $taxOnOrderCommission = $taxRates->only($request['tax_on_order_commission'] ?? []);
        }

        return [
            'tax_on_all_source' => $taxRates->only($chosen),
            'tax_on_delivery_charge_commission' => $taxOnDeliveryChargeCommission,
            'tax_on_order_commission' => $taxOnOrderCommission,
        ];
    }


    public static function getTaxReportDateRange($type = '', $dates = null): string
    {
        if ($type == 'this_fiscal_year') {
            $dateRange = now()->startOfYear()->format('m/d/Y') . ' - ' . now()->format('m/d/Y');
        } else {
            $days = array_values(array_filter(array_map(ReportWindow::dayOf(...), explode(' - ', RequestText::of($dates)))));
            if (count($days) === 2) {
                $dateRange = $days[0]->format('m/d/Y') . ' - ' . $days[1]->format('m/d/Y');
            } else {
                $dateRange = now()->subDays(6)->format('m/d/Y') . ' - ' . now()->format('m/d/Y');
            }
        }
        return $dateRange;
    }


}
