<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Geography\ListReading;
use App\Models\AuditLog;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCityMapping;
use App\Services\Address\LegacyCityMatcher;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Data\Place;
use App\Services\Geography\PlacesOfTheAddressBook;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** What the pages of the centre show, to an employee of some countries what is of those. It reads and decides nothing. */
final readonly class PlacesCentre
{
    private const A_PAGE = 25;

    public function __construct(
        private CarrierScopes $scopes,
        private CarrierAccounts $accounts,
        private CarrierListReader $reader,
        private ScopeFigures $figures,
        private PlaceQuestions $questions,
        private FilesOfCarriers $files,
        private WaitingOrders $waiting,
        private PlacesToLink $places,
        private PlaceSuggestions $suggestions,
        private PlaceDecisions $decisions,
        private PlacesForCarriers $resolver,
        private PlacesRehearsal $rehearsal,
        private PlacesOfTheAddressBook $ours,
        private LegacyCityMatcher $matcher,
        private StaffCountryScope $staff,
    ) {
    }

    /** @return Collection<int, CarrierPlaceScope> */
    public function scopes(): Collection
    {
        $accounts = [];

        return CarrierPlaceScope::query()->when($this->staff->restricts(), fn (Builder $query) => $query->whereIn('country', $this->staff->boundCountries()))->orderByDesc('is_on')->orderBy('carrier')->orderBy('country')->orderBy('id')->get()
            ->each(function (CarrierPlaceScope $scope) use (&$accounts): void {
                $accounts[$scope->carrier] ??= $this->accounts->of($scope->carrier);
                $scope->setRelation('account', $accounts[$scope->carrier]->get($scope->account_id));
            });
    }

    public function openQuestions(?CarrierPlaceScope $scope): int
    {
        return $scope === null ? 0 : CarrierPlaceQuestion::query()->open()->where('scope_id', $scope->id)->count();
    }

    /** @return array<string, mixed> */
    public function questions(CarrierPlaceScope $scope): array
    {
        $questions = CarrierPlaceQuestion::query()->open()->where('scope_id', $scope->id)
            ->orderByDesc('orders_waiting')->orderBy('asked_at')->orderBy('id')->paginate(self::A_PAGE)->withQueryString();
        $places = $this->places->of(country: $scope->country, ids: $questions->pluck('place_id')->all());

        return [
            'questions' => $questions,
            'places' => $places,
            'suggestions' => $places->groupBy('level', preserveKeys: true)->reduce(fn (array $all, Collection $ofALevel): array => $all + $this->suggestions->forMany(scope: $scope, places: $ofALevel), []),
            'sourceTrouble' => $this->sourceTrouble($scope),
            'hasAWholeList' => $this->questions->hasAWholeList($scope),
            'figures' => $this->figures->of($scope),
        ];
    }

    /** @return array<string, mixed> */
    public function matching(CarrierPlaceScope $scope, Request $request): array
    {
        $ask = static fn (string $name): string => is_string($request->query($name)) ? trim($request->query($name)) : '';
        $under = $request->integer('under') ?: null;
        $ours = $ask('ours') !== ''
            ? $this->ours->search(country: $scope->country, text: $ask('ours'), underId: $under, after: $ask('ours_after') ?: null, limit: self::A_PAGE)
            : $this->ours->children(country: $scope->country, parentId: $under, after: $ask('ours_after') ?: null, limit: self::A_PAGE);
        $chosen = $request->integer('place') === 0 ? null : $this->places->of(country: $scope->country, ids: [$request->integer('place')])->first();

        $list = CarrierPlacesList::ofScope($scope);
        $theirLevel = $chosen?->level ?? ($ask('theirs') !== '' || $ask('their_under') !== '' ? null : ($scope->levelsListed()[0] ?? null));
        $theirs = $list->look(text: $ask('theirs'), level: $theirLevel, under: $ask('their_under') ?: null, after: $request->integer('theirs_after'), limit: self::A_PAGE + 1);

        return [
            'ours' => $ours,
            'states' => $this->states(scope: $scope, ids: array_map(static fn (Place $place): int => $place->id, $ours->places)),
            'aboveOurs' => $under === null ? null : $this->places->of(country: $scope->country, ids: [$under])->first(),
            'theirs' => $theirs->take(self::A_PAGE),
            'theirsNext' => $theirs->count() > self::A_PAGE ? (int) $theirs[self::A_PAGE - 1]->id : null,
            'aboveTheirs' => $ask('their_under') === '' ? null : $list->places()->where('external_ref', $ask('their_under'))->where('level', '<>', 'city')->first(),
            'chosen' => $chosen === null ? null : $this->aboutOne(scope: $scope, place: $chosen),
        ];
    }

    /** @return array<string, mixed> */
    public function orders(CarrierPlaceScope $scope): array
    {
        $orders = $this->waiting->of($scope);
        $places = $this->places->of(country: $scope->country, ids: $orders->pluck('place_id')->filter()->unique()->values()->all());

        return [
            'byPlace' => $orders->groupBy(static fn (array $order): int => (int) $order['place_id'])->sortByDesc(static fn (Collection $some): int => $some->count()),
            'places' => $places,
            'answers' => $places->map(fn (Place $place) => $this->resolver->within(scope: $scope, placeId: $place->id)),
        ];
    }

    /** @return array<string, mixed> */
    public function carriers(Collection $scopes): array
    {
        $offered = $this->scopes->offered()->filter(fn (CarrierScope $scope): bool => $this->staff->allows(country: $scope->country))->values();

        return [
            'offered' => $offered,
            'byFile' => $scopes->filter($this->files->isReadFromAFile(...))->pluck('id')->flip(),
            'accounts' => $offered->pluck('carrier')->unique()->mapWithKeys(fn (string $carrier): array => [$carrier => $this->accounts->of($carrier)]),
            'stands' => $scopes->mapWithKeys(fn (CarrierPlaceScope $scope): array => [$scope->id => ['run' => $this->reader->runsOf($scope)->latest('id')->first(), 'figures' => $this->figures->of($scope)]]),
        ];
    }

    /** @return array<string, mixed> */
    public function simulation(Request $request): array
    {
        $countries = $this->staff->narrow(countries: StorefrontResolver::fromConfig()->countriesOffered());
        $asked = $request->validate(['country' => ['nullable', 'string', 'size:2'], 'origin' => ['nullable', 'string', 'size:2'], 'place' => ['nullable', 'integer', 'min:1'], 'city' => ['nullable', 'string', 'max:120'], 'state' => ['nullable', 'string', 'max:120']]);
        $country = in_array($asked['country'] ?? null, $countries, true) ? $asked['country'] : ($countries[0] ?? '');
        $placeId = (int) ($asked['place'] ?? 0);
        $wasTyped = $placeId === 0 && filled($asked['city'] ?? null);
        if ($wasTyped) {
            $match = $this->matcher->match(cityText: $asked['city'], regionText: $asked['state'] ?? null);
            $placeId = $match->matched() ? (int) $match->city->id : 0;
        }
        $place = $placeId === 0 ? null : $this->places->of(country: $country, ids: [$placeId])->first();

        return [
            'countries' => $countries,
            'asked' => $asked + ['country' => $country],
            'place' => $place,
            'wasAsked' => $wasTyped || ($asked['place'] ?? null) !== null,
            'rehearsed' => $place === null ? [] : $this->rehearsal->of(country: $country, placeId: $place->id, origin: $asked['origin'] ?? null),
        ];
    }

    /**
     * A line that names no country is shown to nobody who is restricted: whose it is cannot be told.
     *
     * @return array<string, mixed>
     */
    public function log(): array
    {
        return ['lines' => AuditLog::query()
            ->where(static fn (Builder $query) => $query->where('action', 'like', 'provider_city_mapping.%')->orWhere('action', 'like', 'carrier_place_%'))
            ->when($this->staff->restricts(), fn (Builder $query) => $query->whereIn('storefront_country', $this->staff->boundCountries()))
            ->latest('id')->simplePaginate(self::A_PAGE)];
    }

    /** @return array<string, mixed> */
    private function aboutOne(CarrierPlaceScope $scope, Place $place): array
    {
        $list = CarrierPlacesList::ofScope($scope);
        $links = $list->links()->where('address_city_id', $place->id)->orderBy('id')->get();

        return [
            'place' => $place,
            'mark' => $this->decisions->mark($scope, $place->id),
            'standing' => $links->first(static fn (ProviderCityMapping $link): bool => $link->status->takesThePlace()),
            'held' => $links->first(static fn (ProviderCityMapping $link): bool => $link->status === MappingStatus::Held),
            'links' => $links,
            'rows' => $list->byId($links->pluck('external_city_id')->map(strval(...))->filter()->all()),
            'suggestions' => $this->suggestions->for(scope: $scope, place: $place),
            'names' => $this->places->otherNames(country: $scope->country, ids: [$place->id], scopeId: $scope->id)[$place->id] ?? [],
            'canBeUndone' => PlaceDecisions::canBeUndone($links),
            'orders' => $this->questions->ordersWaiting($scope)[$place->id] ?? 0,
        ];
    }

    /**
     * @param list<int> $ids
     * @return array<int, string> the state of the link of each place that has one
     */
    private function states(CarrierPlaceScope $scope, array $ids): array
    {
        $weight = [MappingStatus::Approved->value => 0, MappingStatus::NotServed->value => 1, MappingStatus::Held->value => 2, MappingStatus::Pending->value => 3, MappingStatus::Rejected->value => 4, MappingStatus::Retired->value => 5];

        return CarrierPlacesList::ofScope($scope)->links()->whereIn('address_city_id', $ids)->get(['address_city_id', 'status'])
            ->groupBy('address_city_id')
            ->map(static fn (Collection $links): string => $links->map(static fn (ProviderCityMapping $link): string => $link->status->value)->sortBy(static fn (string $status): int => $weight[$status])->first())
            ->all();
    }

    /** Why the list could not be used, as ONE thing to see to. */
    private function sourceTrouble(CarrierPlaceScope $scope): ?object
    {
        $last = $this->reader->runsOf($scope)->where('verdict', '<>', ListReading::Reading->value)->latest('id')->first();

        return $last !== null && ListReading::tryFrom((string) $last->verdict)?->isAProblemOfTheSource() ? $last : null;
    }
}
