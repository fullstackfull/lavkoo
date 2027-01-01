<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Centre\WaysOfTaking;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderSyncService;
use App\Services\Fulfillment\Providers\M5azn\M5aznProductImporter;
use App\Services\Fulfillment\Providers\M5azn\SuppliedProducts;
use App\Services\Fulfillment\Support\ImportInWords;
use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Fulfillment\Support\SyncInWords;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The goods a further account of M5AZN supplies: its list, what was taken of it into the shop, and how. The account of a country has pages of its own. */
class SuppliedGoodsController extends WhoShipsController
{
    public const LISTS = [ProviderSyncService::PRODUCTS, ProviderSyncService::INVENTORY];

    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly SuppliedProducts $supplied, private readonly WaysOfTaking $ways)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => FulfillmentSchema::countriesCanHaveFurtherAccounts() ? $next($request) : self::waitsFor('2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country'));
    }

    public function show(Request $request, string $carrier, int $account): View
    {
        $standing = $this->supplier($carrier, $account);

        return view('admin-views.fulfillment.who-ships.goods', $this->page->head($standing)
            + $this->supplied->of(account: $standing->config, status: $request->string('status')->toString(), asked: $request->string('q')->trim()->toString()));
    }

    public function read(string $carrier, int $account, string $list, ProviderSyncService $sync): RedirectResponse
    {
        $result = $sync->run(ProviderCode::M5azn, [$list], $this->supplier($carrier, $account)->config->account())[$list];
        ($result['ok'] ?? false) ? SafeToast::success(translate('sync_completed'), SyncInWords::of($result)) : SafeToast::warning(translate('sync_did_not_run'), SyncInWords::of($result));

        return back();
    }

    public function take(Request $request, string $carrier, int $account, int $item, M5aznProductImporter $importer): RedirectResponse
    {
        $this->supplied->itemsOf($this->supplier($carrier, $account)->config)->findOrFail($item);
        ImportInWords::one($importer->import($item, $this->by(), force: $request->boolean('force')));

        return back();
    }

    public function takeAll(string $carrier, int $account, M5aznProductImporter $importer): RedirectResponse
    {
        ImportInWords::many($importer->importPending(actorId: $this->by(), account: $this->supplier($carrier, $account)->config->account()));

        return back();
    }

    public function ways(string $carrier, int $account, CategoryRepositoryInterface $categories): View
    {
        $standing = $this->supplier($carrier, $account);

        return view('admin-views.fulfillment.who-ships.goods-ways', $this->page->head($standing) + [
            'config' => $standing->config,
            'maps' => $this->ways->maps($standing->config->account()),
            'importCategories' => $categories->getListWhere(filters: ['position' => 0], dataLimit: 'all'),
        ]);
    }

    public function saveWays(Request $request, string $carrier, int $account): RedirectResponse
    {
        $this->supplier($carrier, $account);

        return $this->saving(fn () => $this->ways->save($request, $account));
    }

    public function sample(string $carrier, int $account, string $map): JsonResponse
    {
        $standing = $this->supplier($carrier, $account);
        abort_unless($this->ways->hasMap($map), 404);

        try {
            return response()->json($this->ways->sample($standing->config->account(), $map));
        } catch (ProviderUnavailableException $exception) {
            return response()->json(['ok' => false, 'error' => RefusalInWords::of($exception->getMessage())], 409);
        }
    }

    public function saveMap(Request $request, string $carrier, int $account, string $map): RedirectResponse
    {
        $of = $this->supplier($carrier, $account)->config->account();
        abort_unless($this->ways->hasMap($map), 404);
        $asked = $request->validate([
            'paths' => ['nullable', 'array'],
            'paths.*' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_.\-\[\]]*$/'],
            'items_path' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_.\-]*$/'],
        ]);
        $this->ways->saveMap($of, $map, (array) ($asked['paths'] ?? []), $asked['items_path'] ?? null);
        if (!$request->boolean('verify')) {
            SafeToast::success(translate('field_map_saved_not_verified'));

            return back();
        }

        try {
            $missing = $this->ways->verifyMap($of, $map);
            $missing === [] ? SafeToast::success(translate('field_map_verified')) : SafeToast::error(translate('field_map_not_verified'), implode(', ', $missing));
        } catch (ProviderUnavailableException $exception) {
            SafeToast::warning('', $exception->getMessage());
        }

        return back();
    }

    private function supplier(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless($carrier === ProviderCode::M5azn->value, 404);
        $standing = $this->standingOf($carrier, $account);
        abort_if($standing->stoodBefore, 404);

        return $standing;
    }
}
