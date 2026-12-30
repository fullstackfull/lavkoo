<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Services\Settings\MaskedCredentials;
use App\Http\Requests\Admin\S3CredentialAddOrUpdateRequest;
use App\Http\Requests\Admin\StorageTypeRequest;
use App\Traits\FileManagerTrait;
use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

class StorageConnectionSettingsController extends BaseController
{
    use FileManagerTrait;
    public function __construct(
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
    ) {
        // D2-08: one configuration for the whole installation, so an employee the country scopes restrict is answered like for a page that does
        // not exist (StaffGatewayRoutes). Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $storageConnectionType = getWebConfig(name: 'storage_connection_type');
        if (!$storageConnectionType) {
            $this->businessSettingRepo->updateOrInsert(type: 'storage_connection_type', value: 'local');
            $storageConnectionType = getWebConfig(name: 'storage_connection_type');
        }
        $storageConnectionS3Credential = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'storage_connection_s3_credential']);
        $storageConnectionS3Credential = $storageConnectionS3Credential ? json_decode($storageConnectionS3Credential['value'], true) : [];

        return view('admin-views.third-party.storage-connection-settings.index', [
            'storageConnectionType' => $storageConnectionType,
            'storageConnectionS3Credential' => $storageConnectionS3Credential,
        ]);
    }

    public function updateStorageType(StorageTypeRequest $request): JsonResponse|RedirectResponse
    {
        if (config('app.mode') == 'demo') {
            if ($request->ajax()) {
                return response()->json([
                    'message' => translate('you_can_not_update_this_on_demo_mode')
                ]);
            } else {
                ToastMagic::warning(translate('you_can_not_update_this_on_demo_mode'));
            }
        }

        $type = StorageTypeRequest::placeChosenIn(request: $request);

        $this->updateStorageConnectionType($type);
        if ($type == 's3') {
            try {
                $this->checkS3Credential();
            } catch (\Exception $exception) {
                $this->updateStorageConnectionType('public');
                if ($request->ajax()) {
                    return response()->json([
                        'message' => translate('storage_connection_type_unable_to_changed_due_to_s3_wrong_credential.')
                    ]);
                } else {
                    ToastMagic::error(translate('storage_connection_type_unable_to_changed_due_to_s3_wrong_credential'));
                }
            }
        }

        if ($request->ajax()) {
            return response()->json([
                'status' => 1,
                'message' => translate('storage_connection_type_successfully_changed')
            ]);
        }

        ToastMagic::success(translate('storage_connection_type_successfully_changed'));
        return back();
    }

    private function updateStorageConnectionType($type): void
    {
        $storageConnectionType = $type;
        $this->businessSettingRepo->updateOrInsert(type: 'storage_connection_type', value: $storageConnectionType);
        clearWebConfigCacheKeys();
        Session::forget('storage_connection_type');
    }

    private function checkS3Credential(): void
    {
        $this->setStorageConnectionEnvironment();
        $content = "This is a test file uploaded to S3.";
        $fileName = 'test_file.txt';
        Storage::disk('s3')->put($fileName, $content);
        if (Storage::disk('s3')->exists($fileName)) {
            Storage::disk('s3')->delete($fileName);
        }
    }

    public function updateS3Credential(S3CredentialAddOrUpdateRequest $request): JsonResponse
    {
        if (config('app.mode') == 'demo') {
            return response()->json([
                'status' => 0,
                'error' => translate('you_can_not_update_this_on_demo_mode') . '.'
            ]);
        }
        $kept = json_decode($this->businessSettingRepo->getFirstWhere(params: ['type' => 'storage_connection_s3_credential'])['value'] ?? '', true);
        $data = [
            'driver' => 's3',
            'key' => $request['s3_key'],
            // A secret the form showed as a mask is the secret that is kept (G-16).
            'secret' => app(MaskedCredentials::class)->restore(submitted: ['secret' => $request['s3_secret']], stored: is_array($kept) ? $kept : null)['secret'],
            'region' => $request['s3_region'],
            'bucket' => $request['s3_bucket'],
            'url' => $request['s3_url'],
            'visibility' => 'public',
            'endpoint' => $request['s3_endpoint'],
        ];
        $credentials = [
            'key' => $data['key'],
            'secret' => $data['secret'],
            'region' => $data['region'],
        ];
        $s3ClientData = [
            'version' => 'latest',
            'region' => $data['region'],
            'credentials' => $credentials,
        ];
        if (!empty($data['endpoint']) && !str_contains($data['endpoint'], 'amazonaws.com')) {
            $s3ClientData['endpoint'] = $data['endpoint'];
        }
        $s3Client = app(S3Client::class, ['args' => $s3ClientData]);
        try {
            $s3Client->listBuckets();
        } catch (\Exception $exception) {
            report($exception);
            $hostWasNotReached = $exception instanceof AwsException && $exception->isConnectionError();

            return response()->json([
                'status' => 0,
                'error' => translate($hostWasNotReached ? 'connection_status_failed' : 's3_wrong_credentials_are_not_acceptable') . '.',
            ]);
        }
        $this->businessSettingRepo->updateOrInsert(type: 'storage_connection_s3_credential', value: json_encode($data));
        ToastMagic::success(translate('Credential_update_successfully'));
        return response()->json([
            'status' => 1,
            'message' => translate('Credential_update_successfully') . '.'
        ]);
    }
}
