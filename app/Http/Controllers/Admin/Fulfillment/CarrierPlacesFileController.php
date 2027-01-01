<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Http\Requests\Admin\CarrierPlacesFileRequest;
use App\Jobs\ReadThePlacesOfACarrier;
use App\Models\CarrierPlaceScope;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Geography\Carriers\PlacesOfAFile;
use App\Services\Geography\Matching\Decider;
use App\Services\Geography\Matching\FilesOfCarriers;
use App\Services\Geography\Uploads\ShelfOfUploads;
use App\Services\Geography\Uploads\UploadRefusedException;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The official list of a shipping company that sends it as a file: uploaded, its columns named by a person, and read in the background like any other list. */
class CarrierPlacesFileController extends Controller
{
    public function __construct(private readonly FilesOfCarriers $files)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function upload(Request $request, CarrierPlaceScope $scope, ShelfOfUploads $shelf): RedirectResponse
    {
        $this->abortUnlessItComesAsAFile($scope);
        $file = $request->validate(['file' => ['required', 'file', 'max:' . intdiv((int) config('geography.upload.max_bytes'), 1024)]])['file'];
        try {
            $mark = $shelf->keep(path: $file->getRealPath(), called: $file->getClientOriginalName(), by: (int) auth('admin')->id());
        } catch (UploadRefusedException $refused) {
            return $this->refused($refused->getMessage(), $refused->with);
        }

        return redirect()->route('admin.fulfillment-providers.places.file.columns', [$scope->id, $mark]);
    }

    public function columns(CarrierPlaceScope $scope, string $mark): View|RedirectResponse
    {
        $this->abortUnlessItComesAsAFile($scope);
        try {
            $seen = $this->files->look($mark);
        } catch (UploadRefusedException $refused) {
            $this->refused($refused->getMessage(), $refused->with);

            return $this->toTheCarriers($scope);
        }

        return view('admin-views.fulfillment.places.file', $seen + ['scope' => $scope, 'mark' => $mark, 'columns' => PlacesOfAFile::COLUMNS, 'levels' => PlacesOfAFile::levelsOffered()]);
    }

    public function take(CarrierPlacesFileRequest $request, CarrierPlaceScope $scope, string $mark): RedirectResponse
    {
        $this->abortUnlessItComesAsAFile($scope);
        $admin = auth('admin')->user();
        try {
            $this->files->take(
                scope: $scope,
                mark: $mark,
                map: $request->map(),
                level: $request->validated('level'),
                isWhole: $request->boolean('is_whole'),
                cities: $request->filled('cities') ? $request->integer('cities') : null,
                by: new Decider(id: $admin?->getKey(), name: $admin?->name),
            );
        } catch (UploadRefusedException $refused) {
            return $this->refused($refused->getMessage(), $refused->with);
        } catch (CityMappingRefusedException $refused) {
            return $this->refused($refused->translationKey);
        }

        // Without a worker the file is read by the schedule and not while this page waits.
        if (config('queue.connections.' . config('queue.default') . '.driver') !== 'sync') {
            ReadThePlacesOfACarrier::dispatch($scope->id);
        }
        ToastMagic::success(translate('places_list_is_read_in_the_background'));

        return $this->toTheCarriers($scope);
    }

    private function abortUnlessItComesAsAFile(CarrierPlaceScope $scope): void
    {
        abort_unless($scope->is_on && $this->files->isReadFromAFile($scope), 404);
    }

    private function toTheCarriers(CarrierPlaceScope $scope): RedirectResponse
    {
        return redirect()->route('admin.fulfillment-providers.places.index', ['tab' => 'carriers', 'scope' => $scope->id]);
    }

    /** @param array<string, int|string> $with */
    private function refused(string $key, array $with = []): RedirectResponse
    {
        SafeToast::error('', str_replace(array_map(static fn (string $name): string => ':' . $name, array_keys($with)), array_map(strval(...), array_values($with)), translate($key)));

        return back()->withInput();
    }
}
