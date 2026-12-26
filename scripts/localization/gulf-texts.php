<?php

$namesTheCountry = 'it is the name of the country itself, on a list of countries or of accounts';
$ofASaudiAddress = 'it is shown for an address in Saudi Arabia alone, whoever reads it: the region, the National Address and the mobile number are that country\'s';
$ofTheSaudiSetting = 'it is read by the staff who set up the addresses of Saudi Arabia, and says which country it is about';
$ofASaudiCourier = 'it says what a courier that only delivers in Saudi Arabia refused';

return [
    // Texts that name Saudi Arabia and are as true for a reader in the Emirates or in Kuwait: key => why.
    'true_for_every_reader' => [
        'Saudi_Arabia' => $namesTheCountry,
        'MyFatoorah_Saudi_Arabia' => $namesTheCountry,
        'trendyol_storefront_SA' => $namesTheCountry,
        'marketplace_ids_help' => 'its example is the number of the Saudi marketplace of Amazon, and it says so',
        'address_complete_required' => $ofASaudiAddress,
        'address_copy_complete_required' => $ofASaudiAddress,
        'address_national_address' => $ofASaudiAddress,
        'address_national_address_help' => $ofASaudiAddress,
        'address_national_address_invalid' => $ofASaudiAddress,
        'address_phone_invalid' => $ofASaudiAddress,
        'address_update_app_required' => $ofASaudiAddress,
        'address_legacy_nothing_help' => $ofTheSaudiSetting,
        'address_legacy_subtitle' => $ofTheSaudiSetting,
        'address_mode_blocked_zip_restriction' => $ofTheSaudiSetting,
        'address_mode_soft_help' => $ofTheSaudiSetting,
        'address_mode_strict_help' => $ofTheSaudiSetting,
        'address_needing_completion' => $ofTheSaudiSetting,
        'address_saudi_total' => $ofTheSaudiSetting,
        'address_saved_saudi_addresses' => $ofTheSaudiSetting,
        'address_system_subtitle' => $ofTheSaudiSetting,
        'address_zip_banner_blocks_mode' => $ofTheSaudiSetting,
        'address_zip_banner_conflict' => $ofTheSaudiSetting,
        'address_zip_banner_count' => $ofTheSaudiSetting,
        'address_zip_banner_info' => $ofTheSaudiSetting,
        'dispatch_problem_phone_not_a_saudi_mobile' => $ofASaudiCourier,
        'dispatch_reason_destination_not_supported' => $ofASaudiCourier,
        'hold_phone_invalid' => $ofASaudiCourier,
    ],

    // Texts whose Saudi wording would be wrong for these readers: key => what they read.
    'words_of_their_own' => [
    ],

    // Texts that stay in Latin letters for these readers although the Saudi file writes them in Arabic: key => why.
    'stays_in_latin' => [
    ],
];
