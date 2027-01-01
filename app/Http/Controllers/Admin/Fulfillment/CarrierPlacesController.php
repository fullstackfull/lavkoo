<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Http\Requests\Admin\CarrierPlaceDecisionRequest;
use App\Jobs\ReadThePlacesOfACarrier;
use App\Models\CarrierPlaceScope;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Matching\CarrierScopes;
use App\Services\Geography\Matching\Decider;
use App\Services\Geography\Matching\PlaceDecisions;
use App\Services\Geography\Matching\PlacesCentre;
use App\Services\Geography\PlacesOfTheAddressBook;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** «Addresses and shipping matching»: what the carriers list, what of ours it means, and the few questions only a person answers. */
class CarrierPlacesController extends Controller
{
    public const TABS = ['questions', 'matching', 'orders', 'carriers', 'simulation', 'log'];

    public function __construct(private readonly PlacesCentre $centre)
    {
        // Its lists and links are of accounts that serve several countries, so an employee of some countries only is refused until a rule names them.
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request, string $tab = self::TABS[0]): View
    {
        $scopes = $this->centre->scopes();
        $scope = $scopes->firstWhere('id', $request->integer('scope')) ?? $scopes->firstWhere('is_on', true);

        return view('admin-views.fulfillment.places.index', [
            'tab' => $tab,
            'scopes' => $scopes,
            'scope' => $scope,
            'openQuestions' => $this->centre->openQuestions($scope),
            ...match (true) {
                $tab === 'carriers' => $this->centre->carriers($scopes),
                $tab === 'simulation' => $this->centre->simulation($request),
                $tab === 'log' => $this->centre->log(),
                $scope === null => [],
                $tab === 'matching' => $this->centre->matching(scope: $scope, request: $request),
                $tab === 'orders' => $this->centre->orders($scope),
                default => $this->centre->questions($scope),
            },
        ]);
    }

    public function search(Request $request, PlacesOfTheAddressBook $places): JsonResponse
    {
        $found = $places->search(country: strtoupper((string) $request->query('country')), text: (string) $request->query('q'));

        return response()->json(array_map(static fn (Place $place): array => [
            'id' => $place->id, 'name_ar' => $place->names['ar'] ?? $place->name, 'name_en' => $place->names['en'] ?? $place->name, 'region' => implode(' / ', array_column($place->path, 'name')),
        ], $found->places));
    }

    public function open(Request $request, CarrierScopes $scopes): RedirectResponse
    {
        $data = $request->validate(['carrier' => ['required', 'string', 'max:32'], 'account_id' => ['required', 'integer'], 'environment' => ['required', 'string', 'max:16'], 'country' => ['required', 'string', 'size:2']]);
        // Only what is offered is opened: an account that is connected, in a country the shop delivers to.
        $offered = $scopes->offered()->first(static fn (CarrierScope $one): bool => [$one->carrier, $one->accountId, $one->environment, $one->country] === [$data['carrier'], (int) $data['account_id'], $data['environment'], strtoupper($data['country'])]);
        abort_if($offered === null, 404);
        $scopes->open($offered);
        ToastMagic::success(translate('places_scope_opened'));

        return back();
    }

    public function close(CarrierPlaceScope $scope, CarrierScopes $scopes): RedirectResponse
    {
        if ($scope->is_on) {
            $scopes->close($scope);
            ToastMagic::success(translate('places_scope_closed'));
        } else {
            $scopes->open($scope->asked());
            ToastMagic::success(translate('places_scope_opened'));
        }

        return back();
    }

    /** Without a worker the list is read by the schedule and not while this page waits. */
    public function read(CarrierPlaceScope $scope): RedirectResponse
    {
        abort_unless($scope->is_on, 404);
        $scope->forceFill(['next_read_at' => now()])->save();
        if (config('queue.connections.' . config('queue.default') . '.driver') !== 'sync') {
            ReadThePlacesOfACarrier::dispatch($scope->id);
        }
        ToastMagic::success(translate('places_list_is_read_in_the_background'));

        return back();
    }

    public function decide(CarrierPlaceDecisionRequest $request, CarrierPlaceScope $scope, PlaceDecisions $decisions): RedirectResponse
    {
        abort_unless($scope->is_on, 404);
        $admin = auth('admin')->user();
        $by = new Decider(id: $admin?->getKey(), name: $admin?->name);
        $placeId = $request->integer('place_id');
        $mark = (string) $request->input('mark');
        $externalId = (string) $request->input('external_id');

        try {
            match ($request->input('decision')) {
                'approve' => $decisions->approve(scope: $scope, placeId: $placeId, externalId: $externalId, mark: $mark, by: $by, replaces: $request->boolean('replaces'), keepsTheName: $request->boolean('keeps_the_name')),
                'refuse' => $decisions->refuse(scope: $scope, placeId: $placeId, externalId: $externalId, mark: $mark, by: $by),
                'not_served' => $decisions->notServed(scope: $scope, placeId: $placeId, mark: $mark, by: $by, replaces: $request->boolean('replaces')),
                'undo' => $decisions->undo(scope: $scope, placeId: $placeId, mark: $mark, by: $by),
                'name' => $decisions->addName(scope: $scope, placeId: $placeId, name: (string) $request->input('name'), by: $by),
            };
        } catch (CityMappingRefusedException $refused) {
            SafeToast::error('', translate($refused->translationKey));

            return back();
        }
        ToastMagic::success(translate('place_decision_kept'));

        return back();
    }
}
