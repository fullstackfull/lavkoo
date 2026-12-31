<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GoodsKeptOutOfAdvertsRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Translation;
use App\Services\Advertising\AdEvents;
use App\Services\Advertising\AdKeys;
use App\Services\Advertising\AdSales;
use App\Services\Advertising\AdvertisedGoods;
use App\Services\Advertising\ProductFeed;
use App\Services\Notification\OperatorMarkets;
use App\Services\Platform\Policy;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\MarketOfASettingsRow;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the houses that sell adverts are told of the shop: which goods never, whether they hear of sales, and the list of the goods they fetch. */
class AdvertisingController extends Controller
{
    private const KEYS_OF = 'analytic_scripts';

    public function __construct(private readonly AdvertisedGoods $goods, private readonly OperatorMarkets $operator, private readonly StaffCountryScope $countries)
    {
    }

    public function index(Request $request, MarketOfASettingsRow $markets, AdKeys $keys, AdSales $sales, ProductFeed $feed, Policy $policy): View
    {
        $market = $markets->shownBy(request: $request, table: self::KEYS_OF);
        $this->countries->readAsTheEmployee(request: $request, admin: auth('admin')->user(), subjects: []);
        $categories = Category::query()->orderBy('priority')->orderBy('name')->get(['id', 'name', 'parent_id', 'position']);

        return view('admin-views.advertising.index', [
            'mayDecide' => $this->operator->mayActForThePlatform(),
            'isSettled' => $this->goods->isSettled(),
            'keptOut' => $this->goods->categories(),
            'productsKeptOut' => Product::query()->whereIn('id', $this->goods->products())->get(['id', 'name', 'slug']),
            'categoryNames' => Translation::query()->where(['translationable_type' => Category::class, 'locale' => getDefaultLanguage(), 'key' => 'name'])->pluck('value', 'translationable_id')->filter(),
            'languageNames' => collect((array) getWebConfig(name: 'language'))->pluck('name', 'code'),
            'tree' => $categories->where('position', 0)->values(),
            'under' => $categories->where('position', '>', 0)->groupBy('parent_id'),
            'market' => $market,
            'houses' => $keys->states(market: $market),
            'told' => $sales->inThirtyDays(),
            'tellsSales' => (bool) $policy->get(AdEvents::SWITCH),
            'keepsAList' => (bool) $policy->get(ProductFeed::SWITCH),
            'files' => $feed->files(),
            'states' => $feed->states(),
        ]);
    }

    public function keepOut(GoodsKeptOutOfAdvertsRequest $request, BusinessSettingRepositoryInterface $settings): RedirectResponse
    {
        abort_unless($this->operator->mayActForThePlatform(), 403);
        $settings->updateOrInsert(type: AdvertisedGoods::SETTING, value: json_encode($request->kept()));
        clearWebConfigCacheKeys();
        ToastMagic::success(translate('saved'));

        return back();
    }

    public function decide(Request $request, Policy $policy): RedirectResponse
    {
        abort_unless($this->operator->mayActForThePlatform(), 403);
        $asked = $request->validate(['what' => ['required', Rule::in([AdEvents::SWITCH, ProductFeed::SWITCH])], 'is_on' => ['required', 'boolean']]);
        if ($asked['is_on'] && !$this->goods->isSettled()) {
            ToastMagic::error(translate('say_first_which_goods_are_never_advertised'));

            return back();
        }
        $policy->save(values: [$asked['what'] => (bool) $asked['is_on']]);
        ToastMagic::success(translate('saved'));

        return back();
    }

    public function keepKey(Request $request, MarketOfASettingsRow $markets, AdKeys $keys): RedirectResponse
    {
        $asked = $request->validate(['type' => ['required', Rule::in(AdKeys::types())], 'key' => ['nullable', 'string', 'max:1000'], 'forget' => ['nullable', 'boolean']]);
        $isForgotten = (bool) ($asked['forget'] ?? false);
        if ($isForgotten || filled($asked['key'] ?? null)) {
            $keys->keep(type: $asked['type'], market: $markets->attributesFrom(request: $request, table: self::KEYS_OF), key: $isForgotten ? null : trim($asked['key']));
            ToastMagic::success(translate('saved'));
        }

        return back();
    }
}
