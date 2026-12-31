<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeProductsToStaffCountries;
use App\Models\Product;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Catalog\LeastMargin;
use App\Services\Catalog\ProductsAsked;
use App\Services\Catalog\Works\ProductWorks;
use App\Services\Catalog\Works\WorkOnPrices;
use App\Services\Catalog\Works\WorkOnStock;
use App\Services\Staff\StaffCountryScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The prices or the stock of many of the shop's own products, changed at once: seen first, done in pieces, and taken back when it was a mistake. */
class ProductsInBulkController extends Controller
{
    private const MOST = 5000;

    private const SHOWN = 30;

    public function __construct(private readonly ProductWorks $works, private readonly ProductsAsked $asked)
    {
        $this->middleware(ScopeProductsToStaffCountries::class);
    }

    public function create(Request $request): View
    {
        abort_unless(ProductWorks::areKept(), 404);
        $what = $request->input('what') === ProductWork::STOCK ? ProductWork::STOCK : ProductWork::PRICE;

        return view('admin-views.product.in-bulk.create', [
            'count' => count($this->asked->ofTheShop(request: $request)),
            'most' => self::MOST,
            'what' => $what,
            'carried' => array_filter($request->only([...ProductsAsked::NAMES, ProductsAsked::TICKED])),
            'latest' => ProductWork::whereIn('kind', [ProductWork::PRICE, ProductWork::STOCK])->whereNull('seller_id')->when(app(StaffCountryScope::class)->restricts(), static fn ($works) => $works->where('admin_id', auth('admin')->id()))->orderByDesc('id')->limit(6)->get(),
        ]);
    }

    public function preview(Request $request): View
    {
        $settings = $this->settings(request: $request);
        $ids = $this->asked->ofTheShop(request: $request);
        $kind = $this->kind(what: $settings['what']);

        $rows = [];
        $refused = 0;
        foreach (array_chunk(array_slice($ids, 0, self::MOST), 500) as $chunk) {
            foreach (Product::withoutGlobalScope('translate')->with('translations')->whereIn('id', $chunk)->orderBy('id')->get() as $product) {
                $plan = $kind->plan(product: $product, settings: $settings);
                $refused += $plan['reason'] === null ? 0 : 1;
                if (count($rows) < self::SHOWN) {
                    $rows[] = ['product' => $product] + $plan;
                }
            }
        }

        return view('admin-views.product.in-bulk._preview', ['rows' => $rows, 'count' => count($ids), 'most' => self::MOST, 'refused' => $refused, 'what' => $settings['what']]);
    }

    public function store(Request $request): RedirectResponse
    {
        $settings = $this->settings(request: $request);
        $ids = $this->asked->ofTheShop(request: $request);
        if ($ids === [] || count($ids) > self::MOST) {
            ToastMagic::error($ids === [] ? translate('no_product_found') : translate('that_is_too_many_products_at_once'));

            return back();
        }

        $work = $this->works->start(
            kind: $settings['what'],
            settings: $settings,
            lines: Product::withoutGlobalScope('translate')->whereIn('id', $ids)->orderBy('id')->get(['id', 'name'])->map(static fn (Product $product): array => ['product_id' => $product->id, 'name' => $product->getRawOriginal('name')]),
            by: ['admin_id' => auth('admin')->id(), 'by_name' => auth('admin')->user()->name],
        );

        return redirect()->route('admin.products.in-bulk.show', $work);
    }

    public function show(ProductWork $work): View
    {
        $this->isTheirs(work: $work);
        $changed = $work->lines()->where('state', ProductWorkLine::DONE)->pluck('product_id')->take(500)->all();

        return view('admin-views.product.in-bulk.show', [
            'work' => $work,
            'lines' => $work->lines()->orderByRaw("case state when 'refused' then 0 when 'kept' then 1 else 2 end")->orderBy('id')->paginate(50),
            'warning' => $work->kind === ProductWork::PRICE && !$work->isOpen() && $changed !== [] ? app(LeastMargin::class)->warningAbout(productIds: $changed) : null,
        ]);
    }

    public function goOn(ProductWork $work): JsonResponse
    {
        $this->isTheirs(work: $work);
        $work = $this->works->goOn(work: $work);

        return response()->json(['isOpen' => $work->isOpen(), 'percent' => $work->progress(), 'done' => $work->done, 'refused' => $work->refused]);
    }

    public function takeBack(ProductWork $work): RedirectResponse
    {
        $this->isTheirs(work: $work);
        $this->works->takeBack(work: $work) || ToastMagic::error(translate('there_is_nothing_to_take_back'));

        return redirect()->route('admin.products.in-bulk.show', $work);
    }

    /** @return array{what: string, mode: string, value: float|int, rounding: string} */
    private function settings(Request $request): array
    {
        abort_unless(ProductWorks::areKept(), 404);
        $isStock = $request->input('what') === ProductWork::STOCK;
        $settings = $request->validate([
            'what' => ['required', Rule::in([ProductWork::PRICE, ProductWork::STOCK])],
            'mode' => ['required', Rule::in($isStock ? WorkOnStock::MODES : WorkOnPrices::MODES)],
            'value' => ['required', $isStock ? 'integer' : 'numeric', 'min:0', 'max:' . ($request->input('mode') === 'down_percent' ? 100 : 9999999)],
            'rounding' => ['nullable', Rule::in(WorkOnPrices::ROUNDING)],
        ]);

        return ['value' => $isStock ? (int) $settings['value'] : (float) $settings['value'], 'rounding' => $settings['rounding'] ?? 'exact'] + $settings;
    }

    private function kind(string $what): WorkOnPrices|WorkOnStock
    {
        return app($what === ProductWork::STOCK ? WorkOnStock::class : WorkOnPrices::class);
    }

    /** An employee who sees some countries only sees their own works: those of the others may reach beyond. */
    private function isTheirs(ProductWork $work): void
    {
        abort_if($work->seller_id !== null || $work->kind === ProductWork::SHEET, 404);
        abort_if($work->admin_id !== auth('admin')->id() && app(StaffCountryScope::class)->restricts(), 404);
    }
}
