<?php

namespace App\Http\Controllers\Admin\BusinessSettings;

use App\Http\Requests\Admin\WebsiteSetupRequest;
use Illuminate\Http\Request;
use App\Traits\SettingsTrait;
use App\Traits\FileManagerTrait;
use Illuminate\Contracts\View\View;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use App\Http\Controllers\BaseController;
use App\Services\BusinessSettingService;
use App\Services\Theme\UploadedLogos;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;

class WebsiteSetupController extends BaseController
{

    use SettingsTrait;
    use FileManagerTrait {
        delete as deleteFile;
        update as updateFile;
    }

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
        private readonly BusinessSettingService             $businessSettingService,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        return $this->getView();
    }

    public function getView(): View
    {
        $colors = getWebConfig(name: 'colors');
        $businessSetting = [
            'primary_color' => $colors['primary'] ?? '',
            'secondary_color' => $colors['secondary'] ?? '',
            'panel_sidebar' => $colors['panel-sidebar'] ?? '',
            'primary_color_light' => $colors['primary_light'] ?? '',
            'web_logo' => getWebConfig(name: 'company_web_logo') ?? '',
            'mob_logo' => getWebConfig(name: 'company_mobile_logo') ?? '',
            'fav_icon' => getWebConfig(name: 'company_fav_icon') ?? '',
            'footer_logo' => getWebConfig(name: 'company_footer_logo') ?? '',
            'loader_gif' => getWebConfig(name: 'loader_gif') ?? '',
            UploadedLogos::SETTING => (int) getWebConfig(name: UploadedLogos::SETTING),
        ];
        return view('admin-views.business-settings.website-setup', ['businessSetting' => $businessSetting]);
    }

    public function updateWebsiteSetup(WebsiteSetupRequest $request): RedirectResponse
    {
        $colors = json_encode(['primary' => $request['primary'], 'secondary' => $request['secondary'], 'panel-sidebar' => $request['panel-sidebar'], 'primary_light' => $request['primary_light'], 'app-primary' => $request['app-primary'], 'app-secondary' => $request['app-secondary']]);
        $this->businessSettingRepo->updateOrInsert(type: 'colors', value: $colors);

        $appAppleStore = json_encode(['status' => $request['app_store_download_status'] ?? 0, 'link' => $request['app_store_download_url']]);
        $this->businessSettingRepo->updateOrInsert(type: 'download_app_apple_store', value: $appAppleStore);

        $appGoogleStore = json_encode(['status' => $request['play_store_download_status'] ?? 0, 'link' => $request['play_store_download_url']]);
        $this->businessSettingRepo->updateOrInsert(type: 'download_app_google_store', value: $appGoogleStore);

        if ($request->hasFile('company_web_logo')) {
            $this->replaceImage(request: $request, type: 'company_web_logo', format: 'webp');
            $this->replaceImage(request: $request, type: 'company_web_logo_png', format: 'png', field: 'company_web_logo');
        }
        foreach (['company_footer_logo' => 'webp', 'company_fav_icon' => 'png', 'loader_gif' => 'webp', 'company_mobile_logo' => 'webp'] as $type => $format) {
            if ($request->hasFile($type)) {
                $this->replaceImage(request: $request, type: $type, format: $format);
            }
        }
        $this->businessSettingRepo->updateOrInsert(type: UploadedLogos::SETTING, value: (int) $request->boolean(UploadedLogos::SETTING));

        ToastMagic::success(translate('Website_setup_updated_successfully'));
        return back();
    }

    /** The picture that was there keeps its file: a published theme or an old invoice may still show it. */
    private function replaceImage(Request $request, string $type, string $format, ?string $field = null): void
    {
        $this->businessSettingRepo->updateOrInsert(type: $type, value: json_encode([
            'image_name' => $this->upload(dir: 'company/', format: $format, image: $request->file($field ?? $type)),
            'storage' => config('filesystems.disks.default') ?? 'public',
        ]));
    }
}
