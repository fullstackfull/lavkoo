<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Enums\DirectSupply\GoodsSource;
use App\Http\Controllers\Admin\OperationalCosts\DecimalRules;
use App\Http\Controllers\Controller;
use App\Repositories\DirectSupply\DirectSupplyRepository;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\MarginOfLines;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\Support\WhoseSale;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleLine;
use App\Services\OperationalCosts\Reports\ProductNames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** One sale line by line: where the goods of each come from, the requests that follow from it, and what each line leaves. */
class SaleController extends Controller
{
    use SaysWhyNot;

    public const TYPES = [SaleDocument::SUBJECT_ORDER, SaleDocument::SUBJECT_CHANNEL_ORDER];

    public function __construct(
        private readonly WhoseSale $whose,
        private readonly SourcesOfLines $sources,
        private readonly DirectOrders $orders,
        private readonly MarginOfLines $margins,
        private readonly DirectSupplyRepository $supply,
        private readonly ProductNames $productNames,
    ) {
    }

    public function find(Request $request): RedirectResponse
    {
        $asked = $request->validate(['sale_type' => ['required', Rule::in(self::TYPES)], 'number' => ['required', 'string', 'max:120']]);
        $saleId = $this->supply->numberOfSale(saleType: $asked['sale_type'], number: trim($asked['number'])) ?? throw ValidationException::withMessages(['number' => translate('no_sale_has_this_number')]);

        return redirect()->route('admin.odoo.purchases.sales.show', [$asked['sale_type'], $saleId]);
    }

    public function show(string $type, int $sale): View
    {
        $document = $this->sale($type, $sale);

        return view('admin-views.odoo.purchases.sale', [
            'sale' => $document,
            'sources' => $this->sources->of(sale: $document),
            'orders' => $this->orders->of(sale: $document),
            'margins' => $this->margins->of(sale: $document),
            'products' => $this->productNames->readBy(admin: auth('admin')->user(), productIds: collect($document->lines)->pluck('productId')->filter()),
            'suppliers' => $this->supply->suppliers(),
            'choices' => array_filter(GoodsSource::cases(), static fn (GoodsSource $source): bool => $source !== GoodsSource::Unknown),
        ]);
    }

    public function say(Request $request, string $type, int $sale): RedirectResponse
    {
        $document = $this->sale($type, $sale);
        $asked = $request->validate([
            'line' => ['required', 'string', 'max:60'],
            'source' => ['required', Rule::enum(GoodsSource::class)],
            'supplier_id' => ['nullable', 'integer', Rule::requiredIf($request->input('source') === GoodsSource::SupplierDirect->value)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $line = collect($document->lines)->first(static fn (SaleLine $line): bool => $line->targetType . ':' . $line->targetId === $asked['line']) ?? abort(404);

        return $this->done(fn () => $this->sources->say(sale: $document, line: $line, source: GoodsSource::from($asked['source']), supplierId: isset($asked['supplier_id']) ? (int) $asked['supplier_id'] : null, adminId: $this->adminId(), note: $asked['note'] ?? null), translate('source_was_said'));
    }

    public function prepare(Request $request, string $type, int $sale): RedirectResponse
    {
        $asked = $request->validate(['unit_costs' => ['nullable', 'array', 'max:200'], 'unit_costs.*' => DecimalRules::amount(), 'currency' => ['nullable', 'regex:/^[A-Za-z]{3}\z/']]);

        return $this->done(fn () => $this->orders->prepare(sale: $this->sale($type, $sale), adminId: $this->adminId(), unitCosts: array_filter($asked['unit_costs'] ?? [], filled(...)), currency: isset($asked['currency']) ? strtoupper($asked['currency']) : null), translate('requests_were_prepared'));
    }

    private function sale(string $type, int $sale): SaleDocument
    {
        return $this->whose->read(saleType: $type, saleId: $sale) ?? abort(404);
    }
}
