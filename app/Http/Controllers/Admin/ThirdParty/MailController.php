<?php

namespace App\Http\Controllers\Admin\ThirdParty;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Http\Requests\Admin\MailUpdateRequest;
use App\Services\MailService;
use App\Services\Notification\NotificationAccountBoard;
use App\Services\Notification\NotificationProfiles;
use App\Services\Settings\MaskedCredentials;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MailController extends BaseController
{

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
        private readonly MailService $mailService,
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
        return view('admin-views.third-party.mail.index', [
            'sendersOfTheMarkets' => app(NotificationAccountBoard::class)->sendersOf(channel: NotificationProfiles::MAIL),
        ]);
    }


    public function update(MailUpdateRequest $request): RedirectResponse
    {
        if ($request['status'] == 1) {
            $mailConfigSendGrid = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'mail_config_sendgrid']);
            $mailData = (array) json_decode($mailConfigSendGrid['value'] ?? '', true);
            $mailDataArray = $this->mailService->getMailData(mailData: $mailData);
            $this->businessSettingRepo->updateWhere(params: ['type' => 'mail_config_sendgrid'], data: ['value' => json_encode($mailDataArray)]);
        }

        $dataArray = $this->withItsPassword(sent: $this->mailService->getData(request: $request), type: 'mail_config');
        $this->businessSettingRepo->updateWhere(params: ['type' => 'mail_config'], data: ['value' => json_encode($dataArray)]);
        ToastMagic::success(translate('Configuration_updated_successfully'));
        return back();
    }

    public function updateSendGrid(MailUpdateRequest $request): RedirectResponse
    {
        if ($request['status'] == 1) {
            $mailConfig = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'mail_config']);
            $dataMailSmtp = (array) json_decode($mailConfig['value'] ?? '', true);
            $mailDataArray = $this->mailService->getMailData(mailData: $dataMailSmtp);
            $this->businessSettingRepo->updateWhere(params: ['type' => 'mail_config'], data: ['value' => json_encode($mailDataArray)]);
        }
        $dataArray = $this->withItsPassword(sent: $this->mailService->getData(request: $request), type: 'mail_config_sendgrid');
        $this->businessSettingRepo->updateWhere(params: ['type' => 'mail_config_sendgrid'], data: ['value' => json_encode($dataArray)]);
        ToastMagic::success(translate('SendGrid_Configuration_updated_successfully'));
        return back();
    }

    /** A password the form showed as a mask is put back from the row it was read from (G-16). While the masks are off, what was sent is what is kept. */
    private function withItsPassword(array $sent, string $type): array
    {
        $stored = json_decode($this->businessSettingRepo->getFirstWhere(params: ['type' => $type])['value'] ?? '', true);

        return app(MaskedCredentials::class)->restore(submitted: $sent, stored: is_array($stored) ? $stored : null);
    }

    public function send(Request $request): JsonResponse
    {
        $response = $this->mailService->sendMail(request: $request);
        return response()->json([
            'status' => $response['status'],
            'message' => $response['message'],
        ]);
    }
}
