<?php

/*
| Which country this shop is a shop of, said once.
|
| Everything that needs to know it reads it from here: the market every row that names no market belongs to, the number a customer types without a code, the
| currency a courier or a gateway is asked in where nothing else says one. `config/gcc.php` builds its default market from this file, so it is loaded by a plain
| `require` and must not ask the application for anything.
|
| A shop of another country changes one word, the one below. The rows a table keeps by default are written by the migrations, so the word is chosen before they run
| and is not moved afterwards: moving it would hand the history of one country to another. Which country a visitor sees first is another matter, and is chosen in the
| panel.
*/

$country = strtoupper(trim((string) env('STORE_HOME_COUNTRY', 'SA')));

/*
| What is true of a country and does not depend on the shop. The dialling code and the length of a number are the country's own; `pattern` says which numbers are
| mobiles where that has been checked, and null accepts every number of the right length. `mobiles_begin_with` only writes the sample beside an empty field,
| and a map opens at `capital` while neither the shop nor the address it is about names a place.
*/
$known = [
    'SA' => ['name' => 'Saudi Arabia', 'path' => 'sa', 'currency' => 'SAR', 'timezone' => 'Asia/Riyadh', 'capital' => ['lat' => '24.7136', 'lng' => '46.6753'], 'mobiles_begin_with' => '5', 'phone' => ['country_code' => '966', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^5\d{8}$/']],
    'AE' => ['name' => 'United Arab Emirates', 'path' => 'ae', 'currency' => 'AED', 'timezone' => 'Asia/Dubai', 'capital' => ['lat' => '24.4539', 'lng' => '54.3773'], 'mobiles_begin_with' => '5', 'phone' => ['country_code' => '971', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => null]],
    'KW' => ['name' => 'Kuwait', 'path' => 'kw', 'currency' => 'KWD', 'timezone' => 'Asia/Kuwait', 'capital' => ['lat' => '29.3759', 'lng' => '47.9774'], 'mobiles_begin_with' => '5', 'phone' => ['country_code' => '965', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null]],
    'IQ' => ['name' => 'Iraq', 'path' => 'iq', 'currency' => 'IQD', 'timezone' => 'Asia/Baghdad', 'capital' => ['lat' => '33.3152', 'lng' => '44.3661'], 'mobiles_begin_with' => '7', 'phone' => ['country_code' => '964', 'national_length' => 10, 'trunk_zero' => true, 'pattern' => '/^7\d{9}$/']],
    'SY' => ['name' => 'Syria', 'path' => 'sy', 'currency' => 'SYP', 'timezone' => 'Asia/Damascus', 'capital' => ['lat' => '33.5138', 'lng' => '36.2765'], 'mobiles_begin_with' => '9', 'phone' => ['country_code' => '963', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^9\d{8}$/']],
    'IT' => ['name' => 'Italy', 'path' => 'it', 'currency' => 'EUR', 'timezone' => 'Europe/Rome', 'capital' => ['lat' => '41.9028', 'lng' => '12.4964'], 'mobiles_begin_with' => '3', 'phone' => ['country_code' => '39', 'national_length' => 10, 'trunk_zero' => false, 'pattern' => '/^3\d{9}$/']],
    'FR' => ['name' => 'France', 'path' => 'fr', 'currency' => 'EUR', 'timezone' => 'Europe/Paris', 'capital' => ['lat' => '48.8566', 'lng' => '2.3522'], 'mobiles_begin_with' => '6', 'phone' => ['country_code' => '33', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^[67]\d{8}$/']],
];

$known[$country] ?? throw new InvalidArgumentException("STORE_HOME_COUNTRY names [{$country}], which config/home.php does not describe.");

/*
| How the money of this shop is written. Every currency has decimals of its own (ISO 4217), and false writes each with them. True writes them as the shop has always
| done, with the number typed in the panel under "digits after the decimal point": an Iraqi dinar has a thousand fils in the standard and none in a purse, and a shop
| that shows 5,000 today is not to show 5,000.000 tomorrow. It is about writing alone. The smallest coin a sum is counted and charged in stays that of the currency,
| and a country that trades in a currency of its own is always written with the decimals of that currency.
*/
$isWrittenAsTyped = filter_var(env('STORE_WRITES_DECIMALS_AS_TYPED', false), FILTER_VALIDATE_BOOLEAN);

/*
| The money rules this shop ships with, by their names in `App\Services\Money\MoneyRules`. Each corrects an amount, and each is the owner's to switch on or off on the
| page of operating rules, under "how money is counted". This says only what stands until they do.
*/
$moneyRules = array_values(array_filter(array_map('trim', explode(',', (string) env('STORE_MONEY_RULES', '')))));

/*
| The features this shop ships with switched on, by their keys on the page of the features. This says only what stands until the owner decides there, so a shop that
| worked with one of them before the page had it goes on with it. Only a feature that asks this list is moved by it (`App\Services\Features\ShippedFeatures`).
*/
$features = array_values(array_filter(array_map('trim', explode(',', (string) env('STORE_FEATURES', '')))));

return ['country' => $country, 'writes_decimals_as_typed' => $isWrittenAsTyped, 'money_rules' => $moneyRules, 'features' => $features, ...$known[$country]];
