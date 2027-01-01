<?php

/*
| What an address is made of in a country, until the directory of places brings its own templates.
|
| `levels` names the levels under the country that the lists of this shop hold, `region` and `city`, as the country calls them. `district` is the one line under the
| last level. A field is `required`, `optional` or `hidden`. A country that is not named here is asked by `default`: nothing is invented for it.
| The form of a postcode is the one in `gcc.storefronts.postal_code`; a country whose entry there is null has none and is not asked for one.
*/
return [
    'default' => [
        'levels' => ['region' => 'address_level_region', 'city' => 'address_level_city'],
        'district' => ['state' => 'optional', 'label' => 'address_level_district'],
        'postal_code' => 'optional',
        'national_address' => 'hidden',
    ],
    'countries' => [
        'SA' => [
            'levels' => ['region' => 'address_level_region', 'city' => 'address_level_city'],
            'national_address' => 'required',
            // As on the form that stands: a Saudi address gives its short national address, and its postcode is never asked for twice.
            'postal_code' => 'hidden',
        ],
        'AE' => ['levels' => ['region' => 'address_level_emirate', 'city' => 'address_level_city']],
        'KW' => [
            'levels' => ['region' => 'address_level_governorate', 'city' => 'address_level_area'],
            'district' => ['state' => 'optional', 'label' => 'address_level_block'],
        ],
        'QA' => ['levels' => ['region' => 'address_level_municipality', 'city' => 'address_level_city']],
        'BH' => ['levels' => ['region' => 'address_level_governorate', 'city' => 'address_level_area']],
        'OM' => ['levels' => ['region' => 'address_level_governorate', 'city' => 'address_level_wilayat']],
        'EG' => ['levels' => ['region' => 'address_level_governorate', 'city' => 'address_level_markaz_or_city']],
        'SY' => ['levels' => ['region' => 'address_level_governorate', 'city' => 'address_level_district_of_a_governorate']],
    ],
];
