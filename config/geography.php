<?php

return [
    /*
    | The shop's own directory of places. What is here says how the directory is filled; which places it holds is in the database, and nothing of it opens a
    | market, a destination or a currency.
    */

    // Files of the sources while a package is made, the packages, and what was last published for each country. Never a public folder.
    'directory' => storage_path('app/geography'),

    'download' => [
        'seconds' => 1800,
        'tries' => 4,
        'client' => 'reference-data-importer/1.0',
        // No file of a source is larger than this; what is larger is not the file that was asked for.
        'max_bytes' => 2 * 1024 ** 3,
    ],

    // The files of the source, the work on them and the package, before anything is fetched.
    'free_bytes_for_the_world' => 6 * 1024 ** 3,

    'install' => [
        'chunk' => 1000,
        // A country that loses more than this part of its places, and more than this many, waits for a person.
        'missing_part' => 0.02,
        'missing_at_least' => 25,
        // Of each kind of problem this many rows are kept for reading; all of them are counted.
        'problems_kept' => 200,
    ],

    'upload' => [
        'max_bytes' => 64 * 1024 ** 2,
        'max_unpacked_bytes' => 512 * 1024 ** 2,
        'max_entries' => 200,
        'max_rows' => 200000,
        'max_columns' => 60,
        'preview_rows' => 20,
    ],

    // Asked for in the panel; with it off nothing is looked for by itself.
    'refresh_setting' => 'geography_monthly_refresh',

    'sources' => [
        'geonames' => [
            'name' => 'GeoNames',
            'url' => 'https://www.geonames.org/',
            'licence' => 'CC BY 4.0',
            'licence_url' => 'https://creativecommons.org/licenses/by/4.0/',
            'attribution' => 'Contains data of GeoNames (www.geonames.org), licensed under CC BY 4.0; sorted by country, joined and filtered for this directory.',
            'terms_note' => null,
            'may_be_passed_on' => true,
        ],
        'geonames_postal' => [
            'name' => 'GeoNames Postal Codes',
            'url' => 'https://download.geonames.org/export/zip/',
            'licence' => 'CC BY 4.0',
            'licence_url' => 'https://creativecommons.org/licenses/by/4.0/',
            'attribution' => 'Postcodes of GeoNames (www.geonames.org), licensed under CC BY 4.0. Those of the United Kingdom: contains Royal Mail data, Royal Mail copyright and database right 2026.',
            'terms_note' => 'Only the first part of the code is given for CA, NL, GB, IE, MT, CL, CN and AR, and only the main codes for BR.',
            'may_be_passed_on' => true,
        ],
        'shop' => [
            'name' => 'The shop itself',
            'url' => null,
            'licence' => null,
            'licence_url' => null,
            'attribution' => null,
            'terms_note' => 'Written by the staff of this shop. It stays here and goes into no package.',
            'may_be_passed_on' => false,
        ],
    ],

    'geonames' => [
        'files' => [
            'countryInfo.txt' => 'https://download.geonames.org/export/dump/countryInfo.txt',
            'admin1CodesASCII.txt' => 'https://download.geonames.org/export/dump/admin1CodesASCII.txt',
            'admin2Codes.txt' => 'https://download.geonames.org/export/dump/admin2Codes.txt',
            'hierarchy.zip' => 'https://download.geonames.org/export/dump/hierarchy.zip',
            'alternateNamesV2.zip' => 'https://download.geonames.org/export/dump/alternateNamesV2.zip',
            'allCountries.zip' => 'https://download.geonames.org/export/dump/allCountries.zip',
            'postal.zip' => 'https://download.geonames.org/export/zip/allCountries.zip',
        ],
        // One country instead of the world: a few megabytes in place of six hundred.
        'files_of_one_country' => [
            'alternateNamesV2.zip' => 'https://download.geonames.org/export/dump/alternatenames/%s.zip',
            'allCountries.zip' => 'https://download.geonames.org/export/dump/%s.zip',
            'postal.zip' => 'https://download.geonames.org/export/zip/%s.zip',
        ],

        // The notes of the postal files say that these hold the beginning of a code only.
        'postcodes_given_in_part' => ['CA', 'NL', 'GB', 'IE', 'MT', 'CL', 'CN', 'AR'],
        // What stands there is no postcode: the numbers of the buildings of Dubai (Makani). The United Arab Emirates have no postcodes.
        'not_postcodes' => ['AE'],
    ],
];
