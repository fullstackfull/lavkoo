<?php

namespace App\Http\Controllers\Admin\Geography;

use App\Enums\Geography\DirectoryWorkKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Geography\CountryLevelsRequest;
use App\Http\Requests\Admin\Geography\FileOfPlacesRequest;
use App\Services\Geography\Contracts\DescribesCountries;
use App\Services\Geography\Coverage\Coverage;
use App\Services\Geography\Directory\CountryForms;
use App\Services\Geography\Directory\CountryTemplates;
use App\Services\Geography\GeographyPermissionService;
use App\Services\Geography\Releases\PackageComparison;
use App\Services\Geography\Releases\PackageShelf;
use App\Services\Geography\Uploads\ColumnsOfAFile;
use App\Services\Geography\Uploads\RowsOfAFile;
use App\Services\Geography\Uploads\ShelfOfUploads;
use App\Services\Geography\Uploads\UploadRefusedException;
use App\Services\Geography\Works\DirectoryWorks;
use App\Services\Geography\Works\WorksInThePanel;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;

/** What the directory holds of each country, and how more of it comes in. Nothing here fetches or writes places while a page waits: a wish is written down and the schedule does it. */
class PlacesImportController extends Controller
{
    /** Two releases of a larger country are compared by the command: reading both takes longer than a page may. */
    private const MOST_ROWS_TO_COMPARE = 250000;

    public function __construct(private readonly DirectoryWorks $works, private readonly Coverage $coverage, private readonly DescribesCountries $countries, private readonly GeographyPermissionService $rights)
    {
    }

    public function index(WorksInThePanel $shown): View
    {
        return view('admin-views.geography.import', [
            'world' => $this->coverage->world(), 'near' => $this->coverage->near(), 'works' => $shown->latest(), 'mayImport' => $this->mayImport(), 'sources' => $shown->sources(),
        ]);
    }

    public function country(string $country, CountryForms $forms, PackageShelf $shelf, WorksInThePanel $shown): View
    {
        $country = $this->known($country);
        $releases = $this->coverage->releasesOf($country);

        return view('admin-views.geography.country', [
            'country' => $country,
            'name' => array_column($this->countries->countries(), 'name', 'code')[$country],
            'levels' => $this->coverage->country($country),
            'template' => $forms->template($country),
            'form' => $this->countries->form($country),
            'releases' => $releases->each(static fn (object $release) => $release->is_here = $shelf->has($release->file)),
            'problems' => $releases->isEmpty() ? collect() : $this->coverage->problemsOf(releaseId: (int) $releases->first()->release_id, country: $country),
            'works' => $shown->latest($country),
            'mayImport' => $this->mayImport(),
        ]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $data = $request->validate(['what' => ['required', 'in:world,missing,country'], 'country' => ['required_if:what,country', 'nullable', 'string', 'size:2']]);
        $kind = DirectoryWorkKind::from($data['what']);
        try {
            $this->works->ask(kind: $kind, countries: $kind === DirectoryWorkKind::Country ? [$this->known($data['country'])] : null, by: $this->by());
        } catch (InvalidArgumentException $refusal) {
            ToastMagic::info(translate($refusal->getMessage()));

            return back();
        }

        return $this->written();
    }

    public function decide(Request $request, int $work): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', 'in:approve,stop,resume']])['decision'];
        $isDone = match ($decision) {
            'approve' => $this->works->approve($work, $this->by()),
            'stop' => $this->works->stop($work),
            'resume' => $this->works->resume($work),
        };
        if (!$isDone) {
            ToastMagic::error(translate('this_work_has_gone_on_meanwhile'));

            return back();
        }

        return $decision === 'stop' ? back() : $this->written();
    }

    public function restore(Request $request, string $country): RedirectResponse
    {
        $source = $request->validate(['source' => ['required', 'string', 'max:40']])['source'];
        $this->works->ask(kind: DirectoryWorkKind::Restore, countries: [$this->known($country)], about: ['source' => $source], by: $this->by());

        return $this->written();
    }

    public function compare(Request $request, string $country, PackageShelf $shelf, PackageComparison $comparison): View|RedirectResponse
    {
        $country = $this->known($country);
        $data = $request->validate(['first' => ['required', 'integer'], 'second' => ['required', 'integer', 'different:first']]);
        try {
            $packages = [$shelf->open((int) $data['first']), $shelf->open((int) $data['second'])];
        } catch (InvalidArgumentException) {
            ToastMagic::error(translate('this_release_is_no_longer_on_this_server'));

            return back();
        }
        $rows = array_sum(array_map(static fn ($package): int => $package->file($country, 'places')['rows'] ?? 0, $packages));
        if ($rows > self::MOST_ROWS_TO_COMPARE) {
            ToastMagic::info(translate('a_country_so_large_is_compared_by_the_command'));

            return back();
        }

        return view('admin-views.geography.compare', [
            'country' => $country, 'name' => array_column($this->countries->countries(), 'name', 'code')[$country], 'first' => $packages[0]->manifest, 'second' => $packages[1]->manifest,
            'found' => $comparison->country($packages[0], $packages[1], $country),
        ]);
    }

    public function levels(CountryLevelsRequest $request, string $country, CountryTemplates $templates): RedirectResponse
    {
        $templates->save(country: $this->known($country), levels: $request->levels(), by: $this->by());
        ToastMagic::success(translate('the_levels_of_the_country_were_kept'));

        return back();
    }

    public function forgetLevels(string $country, CountryTemplates $templates): RedirectResponse
    {
        $templates->forget($this->known($country));
        ToastMagic::success(translate('the_levels_of_the_country_were_kept'));

        return back();
    }

    public function upload(Request $request, ShelfOfUploads $shelf): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:' . intdiv((int) config('geography.upload.max_bytes'), 1024)], 'country' => ['nullable', 'string', 'size:2'], 'level' => ['nullable', 'string', 'max:16']]);
        $file = $request->file('file');
        try {
            $mark = $shelf->keep(path: $file->getRealPath(), called: $file->getClientOriginalName(), by: $this->by());
        } catch (UploadRefusedException $refusal) {
            return $this->refused($refusal);
        }

        return redirect()->route('admin.geography.import.columns', ['mark' => $mark] + array_filter($request->only(['country', 'level'])));
    }

    public function columns(Request $request, string $mark, ShelfOfUploads $shelf, RowsOfAFile $rows): View|RedirectResponse
    {
        try {
            $file = $shelf->open($mark);
            $heads = $rows->heads($file);
            $first = [];
            foreach ($rows->read($file) as $line => $texts) {
                $first[$line] = $texts;
                if (count($first) >= (int) config('geography.upload.preview_rows')) {
                    break;
                }
            }
        } catch (UploadRefusedException $refusal) {
            ToastMagic::error(translate($refusal->getMessage()));

            return redirect()->route('admin.geography.import.index');
        }

        return view('admin-views.geography.columns', [
            'mark' => $mark, 'file' => $file, 'heads' => $heads, 'first' => $first, 'guess' => ColumnsOfAFile::guess($heads), 'countries' => $this->countries->countries(),
            'country' => strtoupper((string) $request->query('country', $this->coverage->near()[0] ?? '')), 'level' => (string) $request->query('level', 'locality'),
        ]);
    }

    public function read(FileOfPlacesRequest $request, string $mark, ShelfOfUploads $shelf, RowsOfAFile $rows): RedirectResponse
    {
        try {
            $file = $shelf->open($mark);
            $map = ColumnsOfAFile::checked($request->map(), $rows->heads($file));
        } catch (UploadRefusedException $refusal) {
            return $this->refused($refusal);
        }
        $said = ['country' => $this->known($request->validated('country'))] + $request->said();
        $this->works->ask(kind: DirectoryWorkKind::File, countries: [$said['country']], about: ['mark' => $mark, 'called' => $file['called'], 'map' => $map, 'said' => $said], by: $this->by());

        return $this->written();
    }

    /** An empty table with the heads this page knows, and one line that shows how it is filled. */
    public function template(): Response
    {
        $line = ['country' => $this->coverage->near()[0] ?? '', 'level' => 'district', 'name' => 'حي المثال', 'name_ar' => 'حي المثال', 'name_en' => 'Example District', 'region' => 'منطقة المثال', 'city' => 'مدينة المثال', 'latitude' => '12.34567', 'longitude' => '45.67891'];
        $row = static fn (array $cells): string => implode(',', array_map(static fn (string $cell): string => '"' . str_replace('"', '""', $cell) . '"', $cells)) . "\r\n";

        return response("\u{FEFF}" . $row(ColumnsOfAFile::ALL) . $row(array_map(static fn (string $column): string => $line[$column] ?? '', ColumnsOfAFile::ALL)), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="places.csv"',
        ]);
    }

    private function known(string $country): string
    {
        $country = strtoupper($country);
        abort_unless(in_array($country, array_column($this->countries->countries(), 'code'), true) || $this->countries->countries() === [], 404);

        return $country;
    }

    private function written(): RedirectResponse
    {
        ToastMagic::success(translate('the_work_begins_within_a_minute'));

        return redirect()->route('admin.geography.import.index');
    }

    private function refused(UploadRefusedException $refusal): RedirectResponse
    {
        ToastMagic::error(translate($refusal->getMessage()));

        return back()->withInput();
    }

    private function mayImport(): bool
    {
        return $this->rights->can(GeographyPermissionService::IMPORT);
    }

    private function by(): int
    {
        return (int) auth('admin')->id();
    }
}
