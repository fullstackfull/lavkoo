<?php

namespace App\Http\Controllers\Address;

use App\Enums\Address\AddressAbility;
use App\Enums\Address\AddressChannel;
use App\Http\Controllers\Controller;
use App\Services\Address\AddressCountry;
use App\Services\Geography\Address\AddressAbilities;
use App\Services\Geography\Address\AddressPlaces;
use App\Services\Geography\Address\DeliveryCountries;
use App\Services\Geography\Address\ProposedPlaces;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Countries, levels and places for the address forms. The older `regions` and `cities` beside it answer as they always have. Read-only but for a proposal of a
 * missing place, rate limited by the routes, and not there at all while the shop has the form switched off.
 */
class AddressPlacesController extends Controller
{
    private const KEPT_SECONDS = 300;

    private const A_PAGE = 30;

    private const MOST_AT_ONCE = 100;

    public function __construct(
        private readonly AddressPlaces $places,
        private readonly DeliveryCountries $destinations,
        private readonly ProposedPlaces $proposals,
    ) {
    }

    public function countries(Request $request): JsonResponse
    {
        return $this->answered($request, fn (): array => $this->places->countries());
    }

    public function form(Request $request): JsonResponse
    {
        return $this->ofACountry($request, fn (string $country): array => $this->places->form(country: $country, channel: $this->channel($request))
            + ['may_propose' => AddressAbilities::isOn(AddressAbility::MissingPlaces)]);
    }

    public function places(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'string', 'max:40', 'regex:/^[a-z_]+$/'],
            'after' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->ofACountry($request, fn (string $country): array|JsonResponse => $this->destinations->includes($country)
            ? $this->places->page(
                country: $country,
                parentId: isset($asked['parent_id']) ? (int) $asked['parent_id'] : null,
                word: trim((string) ($asked['q'] ?? '')),
                level: $asked['level'] ?? null,
                after: $asked['after'] ?? null,
                limit: min((int) ($asked['limit'] ?? self::A_PAGE), self::MOST_AT_ONCE),
            )
            : $this->refused(status: 422, reason: 'country_not_delivered'));
    }

    /** A saved address opens with its place by number, also when the place was put away or the country is not delivered to any more. */
    public function place(Request $request, int $place): JsonResponse
    {
        return $this->ofACountry($request, function (string $country) use ($place): array|JsonResponse {
            $found = $this->places->place(country: $country, placeId: $place);

            return $found === null ? $this->refused(status: 404, reason: 'place_not_in_this_country') : ['place' => $found];
        });
    }

    public function propose(Request $request): JsonResponse
    {
        if (!AddressAbilities::isOn(AddressAbility::MissingPlaces)) {
            return $this->refused(status: 404, reason: 'switched_off');
        }

        $asked = $request->validate(['name' => ['required', 'string', 'max:60'], 'parent_id' => ['nullable', 'integer', 'min:1']]);
        $country = $this->country($request);

        return match (true) {
            $country === null => $this->refused(status: 422, reason: 'country_unknown'),
            $this->proposals->propose(country: $country, name: $asked['name'], parentId: isset($asked['parent_id']) ? (int) $asked['parent_id'] : null) => response()->json(['message' => translate('address_missing_place_noted')]),
            default => response()->json(['reason' => 'name_not_taken', 'message' => translate('address_missing_place_only_a_name')], 422),
        };
    }

    /** @param callable(string): (array<string, mixed>|JsonResponse) $answer */
    private function ofACountry(Request $request, callable $answer): JsonResponse
    {
        return $this->answered($request, function () use ($request, $answer): array|JsonResponse {
            $country = $this->country($request);

            return $country === null ? $this->refused(status: 422, reason: 'country_unknown') : $answer($country);
        });
    }

    /**
     * A question that could not be asked is an error and never an empty list, so that nobody reads it as "there are no cities".
     *
     * @param callable(): (array<string, mixed>|JsonResponse) $answer
     */
    private function answered(Request $request, callable $answer): JsonResponse
    {
        if (!AddressAbilities::isOn(AddressAbility::PlacesForm)) {
            return $this->refused(status: 404, reason: 'switched_off');
        }

        try {
            $body = $answer();
        } catch (QueryException $failure) {
            report($failure);

            return $this->refused(status: 503, reason: 'not_available_now');
        }

        if ($body instanceof JsonResponse) {
            return $body;
        }

        $response = response()->json($body);
        $response->setPrivate()->setMaxAge(self::KEPT_SECONDS)->setEtag(hash('sha256', (string) $response->getContent()))->setVary(['Accept-Language', 'lang', 'X-Storefront', 'Cookie']);
        $response->isNotModified($request);

        return $response;
    }

    private function refused(int $status, string $reason): JsonResponse
    {
        return response()->json(['reason' => $reason], $status);
    }

    private function country(Request $request): ?string
    {
        $named = $request->input('country');

        return AddressCountry::anyCountryIsoCode(is_string($named) ? $named : null);
    }

    private function channel(Request $request): AddressChannel
    {
        return match (true) {
            $request->is('api/*') => AddressChannel::Api,
            $this->destinations->market() === null => AddressChannel::Panel,
            default => AddressChannel::Web,
        };
    }
}
