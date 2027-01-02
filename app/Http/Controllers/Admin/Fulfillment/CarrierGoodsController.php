<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierBox;
use App\Models\CarrierGood;
use App\Models\CarrierListedGood;
use App\Models\PackingUnit;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\Fulfillment\Depots\GoodsOfACarrier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The products of the shop beside the list of a carrier, the cartons they come in and the boxes they leave in. */
class CarrierGoodsController extends CarrierDeskController
{
    private const A_PAGE = 30;

    public function __construct(private readonly GoodsOfACarrier $goods)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $here = DeskOfThePage::in($request);
        $show = in_array($request->query('show'), [CarrierGood::SUGGESTED, CarrierGood::MATCHED, CarrierGood::ASKED], true) ? (string) $request->query('show') : 'free';
        $of = static fn () => CarrierGood::query()->ofAccount($here->provider(), $here->accountKey());
        $free = CarrierListedGood::query()->ofAccount($here->provider(), $here->accountKey())
            ->whereNotIn('sku', $of()->select('sku')->whereIn('state', [CarrierGood::MATCHED, CarrierGood::SUGGESTED]));
        $rows = $show === 'free' ? (clone $free)->orderBy('sku')->paginate(self::A_PAGE) : $of()->where('state', $show)->orderByDesc('id')->paginate(self::A_PAGE);

        return view('admin-views.fulfillment.desk.goods', [
            'here' => $here,
            'desk' => $here->desk,
            'show' => $show,
            'rows' => $rows->withQueryString(),
            'counts' => ['free' => $free->count()] + $of()->selectRaw('state, COUNT(*) as units')->groupBy('state')->pluck('units', 'state')->all(),
            'names' => DB::table('products')->whereIn('id', $rows->getCollection()->pluck('product_id')->filter()->unique())->pluck('name', 'id'),
            'boxes' => CarrierBox::query()->ofAccount($here->provider(), $here->accountKey())->orderBy('name')->get(),
            'units' => PackingUnit::query()->latest('id')->limit(self::A_PAGE)->get(),
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);

        return $this->done(function () use ($here): string {
            $read = $this->goods->readTheList($here->provider(), $here->accountKey());
            $matched = $this->goods->match($here->provider(), $here->accountKey(), by: auth('admin')->id());

            return sideBySide([translate('the_list_was_read') . ': ' . number_format($read), translate('matched') . ': ' . number_format($matched['matched'])]);
        });
    }

    public function approve(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $said = $request->validate(['thing' => ['required', 'string', 'max:190'], 'sku' => ['required', 'string', 'max:150']]);
        [$product, $variant] = $this->thingOf($here, $said['thing']);

        return $this->done(function () use ($here, $product, $variant, $said): string {
            $this->goods->approve($here->provider(), $here->accountKey(), $product, $variant, $said['sku'], by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function refuse(Request $request, string $carrier, int $good): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $held = CarrierGood::query()->ofAccount($here->provider(), $here->accountKey())->findOrFail($good);

        return $this->done(function () use ($held): string {
            $this->goods->refuse($held, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function make(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $said = $request->validate(['thing' => ['required', 'string', 'max:190'], 'price' => ['required', 'numeric', 'decimal:0,3', 'min:0'], 'tax' => ['required', 'numeric', 'decimal:0,3', 'min:0']]);
        [$product, $variant] = $this->thingOf($here, $said['thing']);

        return $this->done(function () use ($here, $product, $variant, $said): string {
            $good = $this->goods->make($here->provider(), $here->accountKey(), $product, $variant, price: (string) $said['price'], tax: (string) $said['tax'], by: auth('admin')->id());

            return translate('carrier_good_' . $good->state);
        });
    }

    public function box(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $side = ['required', 'numeric', 'gt:0', 'max:999'];
        $said = $request->validate(['name' => ['required', 'string', 'max:100'], 'length' => $side, 'width' => $side, 'height' => $side]);

        return $this->done(function () use ($here, $said): string {
            $box = $this->goods->makeBox($here->provider(), $here->accountKey(), ['name' => $said['name'], 'length' => (float) $said['length'], 'width' => (float) $said['width'], 'height' => (float) $said['height']]);

            return translate($box->state->labelKey());
        });
    }

    public function unit(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $side = ['nullable', 'numeric', 'gt:0', 'max:9999'];
        $said = $request->validate([
            'thing' => ['required', 'string', 'max:190'], 'name' => ['required', 'string', 'max:100'], 'units' => ['required', 'integer', 'min:2', 'max:100000'],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('packing_units', 'barcode')], 'weight_kg' => $side, 'length_cm' => $side, 'width_cm' => $side, 'height_cm' => $side,
        ]);
        [$product, $variant] = $this->thingOf($here, $said['thing']);

        return $this->done(function () use ($product, $variant, $said): string {
            $this->goods->keepUnit($product, $variant, array_diff_key($said, ['thing' => 0]));

            return translate('it_is_written_down');
        });
    }
}
