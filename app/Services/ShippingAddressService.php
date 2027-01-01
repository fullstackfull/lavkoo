<?php

namespace App\Services;

use App\Enums\Address\AddressAbility;
use App\Enums\Address\AddressChannel;
use App\Services\Address\AddressCatalog;
use App\Services\Address\AddressCountry;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use App\Services\Address\NationalAddress;
use App\Models\AddressRegion;
use App\Models\ShippingAddress;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\Fulfillment\Support\SaudiPhone;
use App\Services\Geography\Address\AddressAbilities;
use App\Services\Geography\Address\PlaceOfAnAddress;
use App\Services\Geography\Address\PlacesOfAnAddressForm;
use App\Services\Geography\Address\PlacesOfTheStandingLists;
use App\Services\Geography\Data\Place;
use App\Services\Storefront\StorefrontCatalog;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place an address is turned into what the address book stores.
 *
 * Every entry point (checkout, the account address book, the panels, the REST API) asks `structuredAttributes()` for the region,
 * city, district and National Address columns, so there is a single set of rules whatever screen or client the address came from.
 * The old columns (`city`, `country`, `zip`, `address`) are still written for the readers that depend on them — `zip`
 * only ever from what the customer typed, never derived from anything else. `state` is left alone: the shipping zones read it, and
 * what a customer pays must not depend on which form created the address.
 */
class ShippingAddressService
{
    private const STRUCTURED_COLUMNS = ['region_id', 'city_id', 'district', 'national_address'];

    private const DISTRICT_MAX_LENGTH = 191;

    private const AMEND_ATTEMPTS = 3;

    public function __construct(private readonly AddressCatalog $catalog, private readonly PlaceOfAnAddress $places, private readonly PlacesOfAnAddressForm $listed)
    {
    }

    public function getAddAddressData($request, $customerId, $addressType): array
    {
        $data = [
            'customer_id' => $customerId,

            'contact_person_name' => trim(
                ($request['f_name'] ?? '') . ' ' . ($request['l_name'] ?? '')
            ),

            'address_type' => $addressType,
            'address' => $request['address'],
            'city' => $request['city'] ?? null,
            'zip' => $request['zip_code'] ?? null,
            'country' => $request['country'] ?? null,
            'phone' => $request['phone'],
            'is_billing' => 0,
            'latitude' => 0,
            'longitude' => 0,
        ];

        return array_merge($data, $this->structuredAttributes(input: $data + $this->structuredInput($request), channel: AddressChannel::Panel));
    }

    /**
     * Writes an edit of a saved address. The row is read again under a lock and the structured columns are decided from it as it is now,
     * not as the request found it: an old-form edit that retypes the city clears the ids even when a backfill gave them a moment ago,
     * and two edits made from stale pages cannot leave the region of one beside the city of the other.
     *
     * @param array<string, mixed> $attributes the old columns the client sent; a column it left out keeps its value
     * @param Closure(ShippingAddress): array<string, mixed> $structuredFor the structured columns for the address as it is now (structuredAttributes())
     * @throws ValidationException
     */
    public function amend(ShippingAddress $address, array $attributes, Closure $structuredFor): ShippingAddress
    {
        return DB::transaction(function () use ($address, $attributes, $structuredFor): ShippingAddress {
            $current = ShippingAddress::query()->lockForUpdate()->findOrFail($address->getKey());
            $current->update(array_merge($attributes, $structuredFor($current)));

            return $current;
        }, attempts: self::AMEND_ATTEMPTS);
    }

    /**
     * Must this address carry the structured Saudi fields, given the mode the store is in and who is entering it?
     */
    public function requiresStructured(?string $country, AddressChannel $channel): bool
    {
        return AddressSchema::enabled()
            && AddressCountry::isSaudi($country)
            && !$this->mayStayLegacy($channel);
    }

    /**
     * The structured columns for an address that is being saved, checked against the master lists.
     *
     * Returns [] when the structured address does not apply (mode off, a country other than Saudi Arabia, or a client that may
     * still send the old fields). Otherwise returns region_id, city_id, district, national_address plus the legacy `city`
     * and `country` text that go with them, or throws a ValidationException keyed by the input names. Nothing a client sends about
     * a provider (city ids of a courier) is ever read. An old-form edit that moves an address which already has a region and city
     * (matched by the backfill, or made while the mode was on) to another city or country returns those columns as null: the ids must
     * never name a place the address no longer says. A field the client did not send (the district) keeps its value, unless the city changed.
     *
     * @param array<string, mixed> $input region_id, city_id, district, national_address, country, phone
     * @param object|null $existing the saved address (or the order's copy) being edited, so a missing country or a legacy edit of a structured address is judged correctly
     * @param bool $mayKeepSwitchedOffPlace the copy an order holds may keep the region and city it already has after they were switched off: a phone number is corrected without moving the delivery
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function structuredAttributes(array $input, AddressChannel $channel, ?object $existing = null, bool $mayKeepSwitchedOffPlace = false): array
    {
        if (!AddressSchema::enabled()) {
            return $this->resetsStalePlace(input: $input, existing: $existing) ? $this->clearedPlace() : [];
        }

        $country = $input['country'] ?? $existing?->country ?? null;
        $this->assertPostalCode(zip: $input['zip'] ?? null, country: is_scalar($country) ? (string) $country : null);
        $input = $this->places->read(input: $input, country: $country);

        if (!AddressCountry::isSaudi($country)) {
            if (array_key_exists('phone', $input)) {
                $this->assertPhone(phone: $input['phone'], country: is_scalar($country) ? (string) $country : null, channel: $channel);
            }

            return $this->placeOfAnotherMarket(input: $input, existing: $existing, country: $country, channel: $channel);
        }

        if (!$this->sentStructuredFields($input) && $this->mayStayLegacy($channel)) {
            return $this->legacyClientEdit(input: $input, existing: $existing);
        }

        return $this->validated(input: $input, existing: $existing, mayKeepSwitchedOffPlace: $mayKeepSwitchedOffPlace);
    }

    /**
     * The region and city of an address in one of the five markets that are not Saudi Arabia (H1-02).
     *
     * Those markets had no places at all -- the importer wrote every row as Saudi Arabia -- so an address outside Saudi Arabia was given no
     * region and no city whatever it sent, and ids it named were DROPPED without a word. Dropping silently is the part that cannot stand
     * now that each market's divisions and cities are in the master: a client that names a Kuwaiti city must be told when that city is not
     * one, rather than have the address saved as free text and the courier matched on a name.
     *
     * So, when a place is named for one of those markets, it is CHECKED: the region must exist, be active and belong to **that country**,
     * and the city must be an active city of that region. A region of another market is refused precisely because it exists -- which is
     * what makes two markets' lists safe to hold in one table. An address that names NO place is kept as free text, as every one of them
     * is today, unless its channel is one of `address.other_markets_places_required_on` and could have named one ({@see offersPlacesOf()}).
     *
     * **Dormant.** `address.other_markets_places` ships off, and with it off this does exactly what it did before: the ids are dropped and
     * a structured place an address used to hold is cleared. It is inert as well while the unified address is off or the market has no
     * places of its own, so the switch cannot be turned on into an empty table and start refusing.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function placeOfAnotherMarket(array $input, ?object $existing, mixed $country, AddressChannel $channel): array
    {
        $dropped = $existing !== null && $this->isStructured($existing) && !$this->staysInItsPlaceOfTheDirectory(input: $input, existing: $existing, country: $country) ? $this->clearedPlace() : [];
        $code = $this->countryWithPlaces(is_scalar($country) ? (string) $country : null);

        if (AddressAbilities::isOn(AddressAbility::PlacesForm)) {
            $place = $this->places->ofTheDirectory(input: $input, country: $code, held: $this->integer(data_get($existing, 'geo_place_id')));
            if ($place !== null) {
                return $this->placeOfTheDirectory(place: $place, input: $input, market: $code, channel: $channel);
            }
            if ($code !== null && $dropped === [] && $this->listed->formOfTheDirectory($code) !== null && $this->mustNameAPlace(market: $code, channel: $channel)
                && (int) data_get($existing, 'geo_place_id') < 1) {
                throw ValidationException::withMessages(['city_id' => [translate('address_city_invalid')]]);
            }
        }

        $regionId = $this->integer($input['region_id'] ?? null);
        $cityId = $this->integer($input['city_id'] ?? null);

        if (!$this->checksPlacesOf($code)) {
            // The form that begins with the country sends no place where the country has none: one that is named is of another country.
            if (($regionId !== null || $cityId !== null) && AddressAbilities::isOn(AddressAbility::PlacesForm)) {
                throw ValidationException::withMessages(['city_id' => [translate('address_place_of_another_country')]]);
            }

            return $dropped;
        }

        if ($regionId === null && $cityId === null && !$this->mustNameAPlace(market: $code, channel: $channel)) {
            return $dropped;
        }

        $errors = [];
        $asksByLevels = AddressAbilities::isOn(AddressAbility::PlacesForm);
        $region = $regionId === null ? null : $this->catalog->region($regionId, onlyActive: true);

        if ($region === null || strtoupper((string) $region->country_code) !== $code) {
            $errors['region_id'] = [translate('address_region_invalid')];
            $region = null;
        }

        $city = ($cityId === null || $region === null) ? null : $this->catalog->activeCityInRegion($cityId, $region->id);

        // "My area is missing": the level above it is chosen and the name of the area is written, where the channel does not have to name a place.
        $writesTheCity = $asksByLevels && $cityId === null && trim((string) (is_scalar($input['city'] ?? null) ? $input['city'] : '')) !== '' && !$this->mustNameAPlace(market: $code, channel: $channel);

        if ($city === null && !$writesTheCity) {
            $errors['city_id'] = [translate('address_city_invalid')];
        }

        $district = $asksByLevels ? $this->district($input['district'] ?? null) : null;
        if ($district === false) {
            $errors['district'] = [translate('address_district_invalid')];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['region_id' => $region->id, 'city_id' => $city?->id] + $this->withoutAPlaceOfTheDirectory()
            + ($city === null ? [] : ['city' => $city->name_ar])
            + ($asksByLevels && (array_key_exists('district', $input) || $existing !== null) ? ['district' => $district] : []);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws ValidationException
     */
    private function placeOfTheDirectory(Place $place, array $input, string $market, AddressChannel $channel): array
    {
        $isATown = $place->level === PlacesOfTheStandingLists::LEVEL_CITY;
        $written = is_scalar($input['city'] ?? null) ? trim((string) $input['city']) : '';
        if (!$isATown && ($written === '' || $this->mustNameAPlace(market: $market, channel: $channel))) {
            throw ValidationException::withMessages(['city_id' => [translate('address_city_invalid')]]);
        }

        $district = $this->district($input['district'] ?? null);
        if ($district === false) {
            throw ValidationException::withMessages(['district' => [translate('address_district_invalid')]]);
        }

        return ['geo_place_id' => PlacesOfAnAddressForm::directoryIdOf($place->id), 'region_id' => null, 'city_id' => null, 'national_address' => null]
            + ($isATown ? ['city' => $place->names['ar'] ?? $place->name] : [])
            + (array_key_exists('district', $input) ? ['district' => $district] : []);
    }

    /** Whether an edit that names no place leaves the address where its place of the directory is: the same country, and the city as it was written down. */
    private function staysInItsPlaceOfTheDirectory(array $input, object $existing, mixed $country): bool
    {
        return (int) data_get($existing, 'geo_place_id') > 0
            && !$this->resetsStalePlace(input: $input, existing: $existing)
            && AddressCountry::anyCountryIsoCode(is_scalar($country) ? (string) $country : null) === AddressCountry::anyCountryIsoCode($existing->country ?? null);
    }

    /** The country whose lists an address is held to: one of the markets, and with the form that starts with the country any country that has places. */
    private function countryWithPlaces(?string $country): ?string
    {
        return AddressCountry::isoCode($country) ?? (AddressAbilities::isOn(AddressAbility::PlacesForm) ? AddressCountry::anyCountryIsoCode($country) : null);
    }

    /** Whether an address of this country has to name a place of the lists on this channel, for the form that says so beforehand. */
    public function mustNameAPlaceOf(string $country, AddressChannel $channel): bool
    {
        return AddressCountry::isSaudi($country) ? $this->requiresStructured($country, $channel) : $this->mustNameAPlace(market: $country, channel: $channel);
    }

    /**
     * Whether the region and city of an address in this country can be picked from a list by whoever is typing it now.
     *
     * A storefront lists the places of its own country and of no other ({@see AddressCatalog}), and a panel lists every market's, so an address
     * abroad typed on a storefront has no list to pick from and is never asked for one.
     */
    public function offersPlacesOf(?string $country): bool
    {
        if (!AddressSchema::enabled()) {
            return false;
        }

        $market = $this->countryWithPlaces($country);

        return $market === 'SA' || ($market !== null && AddressAbilities::isOn(AddressAbility::PlacesForm) && $this->listed->formOfTheDirectory($market) !== null)
            || ($this->checksPlacesOf($market) && $this->listsThePlacesOf($market));
    }

    /** Whether an address of another market is held to that market's lists: the switch is on and the market has places. */
    private function checksPlacesOf(?string $market): bool
    {
        return $market !== null
            && (AddressAbilities::isOn(AddressAbility::PlacesForm) || (bool) config('address.other_markets_places', false) || in_array($market, (array) config('address.markets_whose_places_are_checked'), true))
            && AddressRegion::query()->where('country_code', $market)->where('is_active', true)->exists();
    }

    private function listsThePlacesOf(string $market): bool
    {
        return AddressAbilities::isOn(AddressAbility::PlacesForm) || in_array(StorefrontCatalog::country(), [null, $market], true);
    }

    private function mustNameAPlace(string $market, AddressChannel $channel): bool
    {
        return in_array($channel->value, (array) config('address.other_markets_places_required_on', []), true) && $this->listsThePlacesOf($market);
    }

    /**
     * The postal code of an address, judged by the numbering plan of the market the address is in (H1-05).
     *
     * This is the fourth of the four checks that criterion names, and it was the one no market had: `zip` was carried as the customer
     * typed it and judged by nobody, in Saudi Arabia as much as in the five markets whose structured address is not checked at all.
     * The rule is per market and read from the one table of published addressing formats the platform keeps beside the phone facts
     * ({@see MarketPostalCode}, `gcc.storefronts.postal_code`).
     *
     * **It still never derives a postal code**, which is the address system's own rule (`docs/address/README.md`): `zip` is read here
     * and written nowhere, the National Address is not consulted, and the attributes this service returns do not name `zip` either
     * way. An EMPTY code is never refused -- it is optional on every path that writes an address, and the Emirates and Qatar operate
     * no postal code to give. It is asked of an edit that changes the postal code alone as well.
     *
     * **Dormant.** `gcc.storefronts.postal_code.enforced` ships off and with it off nothing is judged, which is today's behaviour in
     * every market including Saudi Arabia, and it judges nothing while the unified address is off. Switched on, a Saudi address whose
     * `zip` holds free text is refused -- which is exactly why it is a switch and not a default, and why it is adopted after an operator
     * has read what their stored codes actually hold.
     *
     * **A country is resolved the way the phone rule resolves one**, through {@see AddressCountry::isoCode()}: the address book holds
     * the English NAME ("Kuwait"), an older client may send a code, and an operator may have typed Arabic, so a rule keyed by ISO code
     * is unreachable without it -- which is the bug this method had before a Kuwaiti address was driven through it. A country the six
     * markets do not name is judged by nothing, including an address that names no country at all: the platform has no plan for it and
     * does not fall back to the default market's, exactly as the phone rule does not.
     *
     * @throws ValidationException
     */
    public function assertPostalCode(mixed $zip, ?string $country): void
    {
        $market = AddressCountry::isoCode($country);

        if ($market === null || !AddressSchema::enabled() || MarketPostalCode::answersItsMarket(country: $market, zip: $zip)) {
            return;
        }

        throw ValidationException::withMessages(['zip' => [translate('address_postal_code_invalid')]]);
    }

    /**
     * The phone of an address outside Saudi Arabia, and of an edit that carries no location, judged by one rule: a mobile number of the
     * address's OWN market, on a channel that has to give the structured address. A client that may still send the old fields is not
     * asked for more than it ever was.
     *
     * Until A2-06 the only rule was the Saudi one, so an address in any of the other five markets was asked for no number at all: a
     * Kuwaiti mobile is eight digits and could never have matched a Saudi pattern, and leaving the check out was the only thing that
     * did not refuse every Kuwaiti address. Each market's rule is now its own, read from the one table of per-market mobile facts the
     * platform already keeps ({@see MarketPhone}, `gcc.storefronts.phone`), which is also what fulfilment holds a shipment on -- so the
     * number a customer may save and the number a courier may be given cannot drift apart.
     *
     * **Saudi Arabia keeps `SaudiPhone`**, which is the same rule (the configured Saudi pattern is that class's own), so a Saudi
     * address is judged by the very code it has always been judged by rather than by a second implementation of it.
     *
     * @throws ValidationException
     */
    public function assertPhone(mixed $phone, ?string $country, AddressChannel $channel): void
    {
        $market = $this->marketWhosePhoneRuleApplies(country: $country, channel: $channel);

        if ($market === null || $this->isAMobileOf($market, is_scalar($phone) ? (string) $phone : null)) {
            return;
        }

        throw ValidationException::withMessages(['phone' => [$market === 'SA' ? translate('address_phone_invalid') : translate('address_phone_invalid_for_country')]]);
    }

    /**
     * The market whose mobile-number rule an address is judged by, or null when none applies (A2-06).
     *
     * For Saudi Arabia these are exactly the conditions {@see requiresStructured()} has always applied, so nothing about a Saudi
     * address moves. For the other five markets the rule applies on the same terms -- the store is in `soft` or `strict` mode and the
     * client is one that must give the structured address -- so the check is dormant on an unmigrated or `off` store, as everything
     * here is. A country outside the six markets is judged by nobody: the platform has no numbering plan for it and does not invent one.
     */
    private function marketWhosePhoneRuleApplies(?string $country, AddressChannel $channel): ?string
    {
        if (!AddressSchema::enabled() || $this->mayStayLegacy($channel)) {
            return null;
        }

        return AddressCountry::isoCode($country);
    }

    private function isAMobileOf(string $market, ?string $phone): bool
    {
        return AddressCountry::isSaudi($market)
            ? SaudiPhone::normalize($phone) !== null
            : MarketPhone::nationalNumberFor($market, $phone) !== null;
    }

    /** @return array<string, null> what an address that names a city of the lists that stand says of the directory */
    private function withoutAPlaceOfTheDirectory(): array
    {
        return AddressSchema::placeColumnReady() ? ['geo_place_id' => null] : [];
    }

    /** The columns of an address that no longer names a place of the list. */
    private function clearedPlace(): array
    {
        return array_fill_keys(self::STRUCTURED_COLUMNS, null) + $this->withoutAPlaceOfTheDirectory();
    }

    /**
     * A client that predates the structured address edits a Saudi address while the store is in `soft` mode. It cannot state a region,
     * city or National Address, so it may only change an address that makes no claim on them: one with a National Address is refused
     * (the old fields would leave it half changed), one that merely has a city (matched by the backfill) keeps it for as long as the
     * old form still names the same city and country.
     */
    private function legacyClientEdit(array $input, ?object $existing): array
    {
        if ($existing === null || !$this->isStructured($existing)) {
            return [];
        }

        if (trim((string) ($existing->national_address ?? '')) !== '') {
            throw ValidationException::withMessages(['address' => [translate('address_update_app_required')]]);
        }

        return $this->resetsStalePlace(input: $input, existing: $existing) ? $this->clearedPlace() : [];
    }

    /** Does an old-form edit of a structured address change where it is? */
    private function resetsStalePlace(array $input, ?object $existing): bool
    {
        if ($existing === null || !$this->isStructured($existing)) {
            return false;
        }

        $city = $input['city'] ?? null;
        $country = $input['country'] ?? null;

        return (is_scalar($city) && AddressText::key((string) $city) !== AddressText::key((string) ($existing->city ?? '')))
            || (is_scalar($country) && AddressCountry::isSaudi((string) $country) !== AddressCountry::isSaudi($existing->country ?? null));
    }

    /** Does the saved address already use the structured fields? */
    public function isStructured(object|array $address): bool
    {
        $cityId = is_array($address) ? ($address['city_id'] ?? null) : ($address->city_id ?? null);

        return ($cityId !== null && $cityId !== '' && (int) $cityId > 0) || (int) data_get($address, 'geo_place_id') > 0;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validated(array $input, ?object $existing, bool $mayKeepSwitchedOffPlace): array
    {
        $errors = [];

        $regionId = $this->integer($input['region_id'] ?? null);
        $cityId = $this->integer($input['city_id'] ?? null);
        $keepsPlace = $mayKeepSwitchedOffPlace && $this->holdsPlace(existing: $existing, regionId: $regionId, cityId: $cityId);

        $region = $regionId === null ? null : $this->catalog->region($regionId, onlyActive: !$keepsPlace);
        if ($region === null || (!$keepsPlace && strtoupper((string) $region->country_code) !== 'SA')) {
            $region = null;
            $errors['region_id'] = [translate('address_region_invalid')];
        }

        $city = ($cityId === null || $region === null)
            ? null
            : ($keepsPlace ? $this->catalog->cityInRegion($cityId, $region->id) : $this->catalog->activeCityInRegion($cityId, $region->id));
        if ($city === null) {
            $errors['city_id'] = [translate('address_city_invalid')];
        }

        $nationalAddress = NationalAddress::canonical(is_scalar($input['national_address'] ?? null) ? (string) $input['national_address'] : null);
        if ($nationalAddress === null) {
            $errors['national_address'] = [translate('address_national_address_invalid')];
        }

        $district = $this->district($input['district'] ?? null);
        if ($district === false) {
            $errors['district'] = [translate('address_district_invalid')];
        }

        if (array_key_exists('phone', $input) && SaudiPhone::normalize(is_scalar($input['phone']) ? (string) $input['phone'] : null) === null) {
            $errors['phone'] = [translate('address_phone_invalid')];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $attributes = [
            'region_id' => $region->id,
            'city_id' => $city->id,
            'district' => $district,
            'national_address' => $nationalAddress,
            ...$this->withoutAPlaceOfTheDirectory(),
            'city' => $city->name_ar,
            'country' => AddressCountry::LEGACY_NAME,
        ];

        // A district the client did not send stays as it was, unless the address moved to another city: it belongs to the old one.
        if (!array_key_exists('district', $input) && (int) ($existing->city_id ?? 0) === $city->id) {
            unset($attributes['district']);
        }

        return $attributes;
    }

    private function holdsPlace(?object $existing, ?int $regionId, ?int $cityId): bool
    {
        return $existing !== null
            && $regionId !== null
            && $cityId !== null
            && (int) ($existing->region_id ?? 0) === $regionId
            && (int) ($existing->city_id ?? 0) === $cityId;
    }

    /** @param array<string, mixed> $input */
    private function sentStructuredFields(array $input): bool
    {
        foreach (['region_id', 'city_id', 'place_id', 'national_address'] as $field) {
            if (isset($input[$field]) && $input[$field] !== '') {
                return true;
            }
        }

        return false;
    }

    private function mayStayLegacy(AddressChannel $channel): bool
    {
        return !AddressSchema::strict() && $channel->mayStayLegacyInSoftMode();
    }

    /** @return array<string, mixed> */
    private function structuredInput($request): array
    {
        $input = [];
        foreach ([...self::STRUCTURED_COLUMNS, 'place_id'] as $field) {
            if (isset($request[$field])) {
                $input[$field] = $request[$field];
            }
        }

        return $input;
    }

    private function integer(mixed $value): ?int
    {
        return (is_int($value) || (is_string($value) && preg_match('/^[1-9]\d{0,17}$/', $value) === 1)) ? (int) $value : null;
    }

    /** @return string|false|null the cleaned district, null when none was given, false when it is unusable */
    private function district(mixed $value): string|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            return false;
        }

        $district = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));

        return match (true) {
            $district === '' => null,
            mb_strlen($district) > self::DISTRICT_MAX_LENGTH, preg_match('/[<>]/', $district) === 1 => false,
            default => $district,
        };
    }
}
