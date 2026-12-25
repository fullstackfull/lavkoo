<?php

/*
|--------------------------------------------------------------------------
| Unified Saudi address
|--------------------------------------------------------------------------
|
| One address book for the whole store. Regions and cities are rows the administrator manages (address_regions,
| address_cities); every courier, warehouse or marketplace is mapped to those rows and never keeps a city list of its own.
|
| Whether customers are asked for the structured address is NOT decided here: it is the `unified_address_mode` setting,
| changed in the admin panel (Business setup > Address system), and it stays `off` until an administrator turns it on.
*/

return [

    /*
    | National Address (العنوان الوطني), the short address issued by Saudi Post (SPL): four letters followed by four digits,
    | for example RAGI2929. The digits are the building number; the letters are assigned from the postal code and are not
    | chosen by the customer. SPL publishes this shape but not the list of letters in use, so only the shape is enforced:
    | nothing here pretends to know which letter combinations exist. See docs/address/national-address.md.
    */
    'national_address' => [
        'letters' => 4,
        'digits' => 4,
    ],

    /*
    | How many results the city search returns, and how short a search may be before it is answered with the first cities of
    | the region instead.
    */
    'search' => [
        'limit' => 25,
        'max_limit' => 100,
    ],

    /*
    | Data files the `address:import` command reads. Each file records where its rows come from; nothing is imported silently.
    */
    /*
    |--------------------------------------------------------------------------
    | The places of the markets that are not Saudi Arabia
    |--------------------------------------------------------------------------
    |
    | Whether a region and city named for one of the other five markets is CHECKED against that market's own lists (H1-02).
    |
    | OFF by default, which is exactly today's behaviour: an address outside Saudi Arabia is given no region and no city, and ids it names
    | are dropped. With it on, an address that NAMES a place in one of those markets must name a real one -- an active region of that very
    | country and an active city of that region -- and a region of another market is refused because it exists. It never REQUIRES a place:
    | an address of those markets may stay free text, as every one of them is today. It is inert while the unified address is off and while
    | the market has no places of its own, so it cannot be switched on into an empty table and start refusing.
    |
    */
    'other_markets_places' => filter_var(env('ADDRESS_OTHER_MARKETS_PLACES', false), FILTER_VALIDATE_BOOLEAN),

    /* The same for single markets, by ISO code: filled when the application boots with the markets whose entry in the register says their places are picked from the list. */
    'markets_whose_places_are_checked' => [],

    /*
    | Where an address of one of those five markets MUST name its region and city, as a comma-separated list of `web` (the website), `panel`
    | (the staff panels) and `api` (the mobile app and other clients). Empty, as it ships: an address that names none is kept as free text.
    | It needs `other_markets_places`, and it asks nothing where no list is offered: a storefront lists the places of its own country only.
    | `api` refuses every installed app that sends free text, so it is the last one to be named.
    */
    'other_markets_places_required_on' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADDRESS_OTHER_MARKETS_PLACES_REQUIRED_ON', ''))))),

    'seed' => [
        'regions' => database_path('data/address/regions.json'),
        'cities' => database_path('data/address/cities.json'),
        'aliases' => database_path('data/address/aliases.json'),
    ],

    /*
    | The official source of the lists: Saudi Post's (SPL) National Address Lookups API, read with the store owner's own key by
    | `address:fetch-spl`. The key is given at run time (--key or the SPL_API_KEY environment variable), not kept in a file of the project.
    */
    'spl' => [
        'base_url' => env('SPL_LOOKUPS_BASE_URL', 'https://apina.address.gov.sa/NationalAddress/v3.1/lookup'),
        'api_key' => env('SPL_API_KEY'),
        'directory' => storage_path('app/address/spl'),
    ],
];
