<?php

namespace App\Http\Controllers\Admin\Deliveryman;

use App\Contracts\Repositories\EmergencyContactRepositoryInterface;
use App\Enums\WebConfigKey;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\EmergencyContactRequest;
use App\Services\EmergencyContactService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmergencyContactController extends BaseController
{
    /**
     * @param EmergencyContactRepositoryInterface $emergencyContactRepo
     * @param EmergencyContactService $emergencyContactService
     */
    public function __construct(
        private readonly EmergencyContactRepositoryInterface $emergencyContactRepo,
        private readonly EmergencyContactService             $emergencyContactService,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null):View
    {
        $contacts = $this->emergencyContactRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            filters: ['user_id' => 0],
            dataLimit: getWebConfig(name: WebConfigKey::PAGINATION_LIMIT)
        );
        return view('admin-views.delivery-man.emergency-contact', compact('contacts'));
    }

    public function add(EmergencyContactRequest $request): RedirectResponse
    {
        $this->emergencyContactRepo->add(data: $this->emergencyContactService->getEmergencyContactData(request: $request, id: 0));
        ToastMagic::success(translate('emergency_contact_added_successfully'));
        return back();
    }

    public function getUpdateView($id): JsonResponse
    {
        $emergencyContact = $this->getPlatformsEmergencyContact(id: $id);
        abort_if(boolean: !$emergencyContact, code: 404);
        return response()->json(['view' => view('admin-views.delivery-man.partials._update-emergency-contact', compact('emergencyContact'))->render()]);

    }

    public function update(EmergencyContactRequest $request, $id): RedirectResponse
    {
        $emergencyContact = $this->getPlatformsEmergencyContact(id: $id);
        if (!$emergencyContact) {
            ToastMagic::error(translate('access_Denied'));
            return back();
        }
        $this->emergencyContactRepo->update(id: $emergencyContact['id'], data: $this->emergencyContactService->getEmergencyContactUpdateData(request: $request));
        ToastMagic::success(translate('emergency_contact_updated_successfully'));
        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        if (!$this->emergencyContactRepo->delete(params: ['user_id' => 0, 'id' => $request['id']])) {
            ToastMagic::error(translate('access_Denied'));
            return back();
        }
        ToastMagic::success(translate('emergency_contact_deleted_successfully'));
        return back();
    }

    /**
     * The screen's switch. `updateWhere()` runs the UPDATE and answers a hard-coded `true`, so whether the row was there has to be
     * asked before it. The answer is 200 and not a 404 because that is the contract the panel's `.no-reload-form` forms share: their
     * shared handler was written with a `success` callback and nothing else, so a non-2xx answer showed nothing at all. `fail` is how
     * it is told a 200 is a refusal, and the handler now reads it.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (!$this->getPlatformsEmergencyContact(id: $request['id'])) {
            return response()->json(['message' => translate('access_Denied'), 'fail' => 1]);
        }
        $this->emergencyContactRepo->updateWhere(params: ['user_id' => 0, 'id' => $request['id']], data: ['status' => $request->get('status', 0)]);
        ToastMagic::success(translate('contact_status_changed_successfully'));
        return response()->json(['message' => translate('contact_status_changed_successfully')]);
    }

    /** `user_id` 0 is the platform's own contact, which is the only kind this screen lists, adds, and now reads and writes. */
    private function getPlatformsEmergencyContact(string|int|null $id): ?Model
    {
        return $this->emergencyContactRepo->getFirstWhere(params: ['user_id' => 0, 'id' => $id]);
    }


}
