<?php

namespace App\Http\Controllers\Admin\Employee;

use App\Contracts\Repositories\AdminRepositoryInterface;
use App\Contracts\Repositories\AdminRoleRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Employee;
use App\Enums\GlobalConstant;
use App\Exports\EmployeeRoleListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\CustomRoleRequest;
use App\Services\AdminService;
use App\Services\Staff\DoorsOfTheRoles;
use App\Services\Staff\SensitiveAdminAction;
use App\Traits\PaginatorTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Maatwebsite\Excel\Facades\Excel;

class CustomRoleController extends BaseController
{
    use PaginatorTrait;

    public function __construct(
        private readonly AdminRepositoryInterface     $adminRepo,
        private readonly AdminRoleRepositoryInterface $adminRoleRepo,
        private readonly SensitiveAdminAction         $sensitive,
        private readonly DoorsOfTheRoles              $doors,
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
        $employeeRolePermission = GlobalConstant::EMPLOYEE_ROLE_MODULE_PERMISSION;
        $roles = $this->adminRoleRepo->getEmployeeRoleList(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['admin_role_id' => $request['role']],
            dataLimit: 'all'
        );
        return view('admin-views.custom-role.create', ['roles' => $roles, 'employeeRolePermission' => $employeeRolePermission, 'people' => $this->doors->people()]);
    }

    public function add(CustomRoleRequest $request): RedirectResponse
    {
        $data = [
            'name' => $request['name'],
            'module_access' => json_encode($request['modules']),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $this->sensitive->perform(fn () => $this->adminRoleRepo->add(data: $data));
        ToastMagic::success(translate('role_added_successfully'));
        return back();
    }

    public function getUpdateView($id): View|RedirectResponse
    {
        if ($this->isMasterRole(id: $id)) {
            ToastMagic::warning(translate('access_Denied'));
            return back();
        }
        $employeeRolePermission = GlobalConstant::EMPLOYEE_ROLE_MODULE_PERMISSION;
        $role = $this->adminRoleRepo->getFirstWhere(params: ['id' => $id]);
        if (!$role) {
            ToastMagic::warning(translate('role_not_found'));
            return redirect()->route('admin.custom-role.create');
        }
        return view('admin-views.custom-role.edit', ['role' => $role, 'employeeRolePermission' => $employeeRolePermission, 'people' => $this->doors->people()[$role['id']] ?? 0]);
    }

    public function update(CustomRoleRequest $request): RedirectResponse
    {
        if ($this->isMasterRole(id: $request['id'])) {
            ToastMagic::warning(translate('access_Denied'));
            return back();
        }
        $data = [
            'name' => $request['name'],
            'module_access' => json_encode($request['modules']),
        ];
        $this->sensitive->perform(fn () => $this->adminRoleRepo->update(id: $request['id'], data: $data));
        ToastMagic::success(translate('role_updated_successfully'));
        return back();
    }

    public function updateStatus(Request $request): JsonResponse
    {
        if ($this->isMasterRole(id: $request['id'])) {
            return $this->refuseTheMasterRole();
        }
        $this->sensitive->perform(fn () => $this->adminRoleRepo->update(id: $request['id'], data: ['status' => $request->get('status', 0)]));
        return response()->json([
            'success' => 1,
            'message' => translate('status_updated_successfully'),
        ], 200);

    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $roles = $this->adminRoleRepo->getEmployeeRoleList(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['admin_role_id' => $request['role']],
            dataLimit: 'all');

        return Excel::download(new EmployeeRoleListExport([
            'roles' => $roles,
            'searchValue' => $request['searchValue'],
            'active' => count($roles->where('status', 1)),
            'inActive' => count($roles->where('status', 0)),
        ]), Employee::EMPLOYEE_ROLE_LIST);
    }

    public function delete(Request $request): JsonResponse
    {
        if ($this->isMasterRole(id: $request['id'])) {
            return $this->refuseTheMasterRole();
        }
        $this->sensitive->perform(fn () => $this->adminRoleRepo->delete(params: ['id' => $request['id']]));
        return response()->json([
            'success' => 1,
            'message' => translate('role_deleted_successfully')
        ], 200);
    }

    /** The role list these screens show leaves the master role out (AdminRoleRepository), so no screen offers it; a request that names it anyway is refused. */
    private function isMasterRole(mixed $id): bool
    {
        return (int) $id === AdminService::MASTER_ROLE_ID;
    }

    private function refuseTheMasterRole(): JsonResponse
    {
        return response()->json(['success' => 0, 'message' => translate('access_Denied')], 403);
    }
}
