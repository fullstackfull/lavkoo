<?php

namespace App\Http\Controllers\Admin\ThirdParty;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Services\Settings\MaskedCredentials;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GoogleMapAPIController extends BaseController
{

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
    )
    {
        // D2-08: one configuration for the whole installation, so an employee the country scopes restrict is answered like for a page that does
        // not exist (StaffGatewayRoutes). Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $mapAPIKey = getWebConfig(name: 'map_api_key');
        $mapAPIKeyServer = getWebConfig(name: 'map_api_key_server');
        $mapAPIStatus = $this->businessSettingRepo->getFirstWhere(['type' => 'map_api_status']);
        return view('admin-views.third-party.map-api.index', compact('mapAPIKey', 'mapAPIKeyServer', 'mapAPIStatus'));
    }
    public function update(Request $request): RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'map_api_key', value: $request['map_api_key'] ?? '');
        // The key of the server is shown as a mask while the masks are on (G-16); a mask that comes back means the key that is kept.
        $serverKey = app(MaskedCredentials::class)->restore(
            submitted: ['map_api_key_server' => $request['map_api_key_server'] ?? ''],
            stored: ['map_api_key_server' => getWebConfig(name: 'map_api_key_server')],
        );
        $this->businessSettingRepo->updateOrInsert(type: 'map_api_key_server', value: $serverKey['map_api_key_server']);
        $this->businessSettingRepo->updateOrInsert(type: 'map_api_status', value: $request->get('status', 0));

        updateSetupGuideCacheKey(key: 'google_map_apis', panel: 'admin');
        ToastMagic::success(translate('config_data_updated'));
        return redirect()->route('admin.third-party.map-api');
    }
}
