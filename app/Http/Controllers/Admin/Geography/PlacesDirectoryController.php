<?php

namespace App\Http\Controllers\Admin\Geography;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceNameKind;
use App\Enums\Geography\PlaceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Geography\PlaceAddRequest;
use App\Http\Requests\Admin\Geography\PlaceChangeRequest;
use App\Services\Geography\Contracts\DescribesCountries;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Coverage\Coverage;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Directory\PlaceFile;
use App\Services\Geography\Editing\EditRefusedException;
use App\Services\Geography\Editing\PlaceEditor;
use App\Services\Geography\GeographyPermissionService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The directory of the world: walked through from a country down to a quarter, searched by any name, and changed one place at a time. */
class PlacesDirectoryController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly FindsPlaces $places, private readonly DescribesCountries $countries, private readonly GeographyPermissionService $rights)
    {
    }

    public function index(Request $request, Coverage $coverage): View
    {
        $countries = $this->countries->countries();
        $asked = strtoupper((string) $request->query('country'));
        $codes = array_column($countries, 'code');
        $country = array_values(array_intersect([$asked, ...$coverage->near(), ...$codes], $codes))[0] ?? null;
        $under = $country === null || !$request->filled('under') ? null : $this->places->find($country, $request->integer('under'));
        $words = trim((string) $request->query('q'));
        $after = $request->query('after');
        $after = is_string($after) ? $after : null;

        return view('admin-views.geography.directory', [
            'countries' => $countries,
            'near' => $coverage->near(),
            'country' => $country,
            'form' => $country === null ? null : $this->countries->form($country),
            'under' => $under,
            'words' => $words,
            'page' => match (true) {
                $country === null => null,
                $words !== '' => $this->places->search(country: $country, text: $words, underId: $under?->id, after: $after, limit: self::PER_PAGE),
                default => $this->places->children(country: $country, parentId: $under?->id, after: $after, limit: self::PER_PAGE),
            },
            'mayEdit' => $this->rights->can(GeographyPermissionService::EDIT),
        ]);
    }

    public function show(int $place, PlaceFile $files): View
    {
        $file = $files->of($place);
        abort_if($file === null, 404);

        return view('admin-views.geography.place', $file + [
            'form' => $this->countries->form($file['place']->country),
            'children' => $this->places->children(country: $file['place']->country, parentId: $place, limit: 100),
            'mayEdit' => $this->rights->can(GeographyPermissionService::EDIT),
        ]);
    }

    /** For the field that looks for another place of the same country. */
    public function find(Request $request): JsonResponse
    {
        $request->validate(['country' => ['required', 'string', 'size:2'], 'q' => ['required', 'string', 'max:100']]);
        $found = $this->places->search(country: strtoupper($request->string('country')), text: $request->string('q'), levels: PlaceLevel::codes(), limit: 12);

        return response()->json(array_map(static fn (Place $place): array => ['id' => $place->id, 'name' => $place->name, 'where' => implode(' / ', array_column($place->path, 'name'))], $found->places));
    }

    public function add(PlaceAddRequest $request, PlaceEditor $editor): RedirectResponse
    {
        try {
            $placeId = $editor->add(
                country: $request->validated('country'), parentId: (int) $request->validated('under'), level: PlaceLevel::from($request->validated('level')), name: $request->validated('name'),
                names: array_filter(['ar' => $request->validated('name_ar'), 'en' => $request->validated('name_en')]), by: $this->by(), reason: $request->validated('reason'),
            );
        } catch (EditRefusedException $refusal) {
            return $this->refused($refusal);
        }
        ToastMagic::success(translate('the_place_was_added'));

        return redirect()->route('admin.geography.directory.place', $placeId);
    }

    public function change(PlaceChangeRequest $request, int $place, PlaceEditor $editor): RedirectResponse
    {
        $by = $this->by();
        $said = $request->validated();
        $reason = $said['reason'] ?? null;
        $seen = $said['seen'] ?? null;
        $opens = $place;

        try {
            match ($said['change']) {
                'rename' => $editor->rename(placeId: $place, name: $said['name'], by: $by),
                'add_name' => $editor->addName(placeId: $place, language: (string) ($said['language'] ?? ''), name: $said['name'], kind: PlaceNameKind::from($said['kind']), by: $by),
                'refuse_name' => $editor->refuseName(placeId: $place, nameId: (int) $said['name_id'], by: $by),
                'move' => $editor->move(placeId: $place, parentId: (int) $said['to'], by: $by, reason: $reason, seen: $seen),
                'level' => $editor->setLevel(placeId: $place, level: PlaceLevel::from($said['level']), isSelectable: isset($said['selectable']) ? (bool) $said['selectable'] : null, by: $by),
                'point' => $editor->setPoint(placeId: $place, latitude: (float) $said['latitude'], longitude: (float) $said['longitude'], by: $by),
                'merge' => $editor->merge(placeId: $place, intoId: $opens = (int) $said['to'], by: $by, reason: $reason, from: $said['from'] ?? null, seen: $seen),
                'split' => $opens = $editor->split(placeId: $place, name: $said['name'], names: array_filter(['ar' => $said['name_ar'] ?? null, 'en' => $said['name_en'] ?? null]), childIds: array_map(intval(...), $said['along'] ?? []), by: $by, reason: $reason, seen: $seen),
                'put_away' => $editor->putAway(placeId: $place, as: PlaceStatus::from($said['as']), by: $by, reason: $reason, seen: $seen),
                'bring_back' => $editor->bringBack(placeId: $place, by: $by, reason: $reason),
                'confirm' => $editor->confirm(placeId: $place, by: $by),
            };
        } catch (EditRefusedException $refusal) {
            return $this->refused($refusal);
        }
        ToastMagic::success(translate('the_place_was_changed'));

        return redirect()->route('admin.geography.directory.place', $opens);
    }

    private function refused(EditRefusedException $refusal): RedirectResponse
    {
        ToastMagic::error(translate($refusal->getMessage()));

        return back()->withInput();
    }

    private function by(): int
    {
        return (int) auth('admin')->id();
    }
}
