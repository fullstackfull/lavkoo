<?php

namespace App\Services\Geography\Uploads;

use App\Services\Geography\Directory\PlaceText;

/** What a column of a file may mean, and a first guess by its head. The person decides; the guess is only where the form begins. */
final class ColumnsOfAFile
{
    public const NUMBER = 'number';

    public const PARENT_NUMBER = 'parent_number';

    public const OUR_NUMBER = 'our_number';

    public const OUR_PARENT = 'our_parent_number';

    public const COUNTRY = 'country';

    public const LEVEL = 'level';

    public const NAME = 'name';

    public const ARABIC = 'name_ar';

    public const ENGLISH = 'name_en';

    public const OTHERS = 'other_names';

    public const REGION = 'region';

    public const CITY = 'city';

    public const LATITUDE = 'latitude';

    public const LONGITUDE = 'longitude';

    public const POPULATION = 'population';

    public const POSTCODES = 'postcodes';

    public const STATUS = 'status';

    public const ALL = [
        self::NUMBER, self::PARENT_NUMBER, self::OUR_NUMBER, self::OUR_PARENT, self::COUNTRY, self::LEVEL, self::NAME, self::ARABIC, self::ENGLISH, self::OTHERS, self::REGION, self::CITY,
        self::LATITUDE, self::LONGITUDE, self::POPULATION, self::POSTCODES, self::STATUS,
    ];

    private const ALSO_CALLED = [
        self::NUMBER => ['id', 'ref', 'code', 'الرقم', 'المعرف'],
        self::PARENT_NUMBER => ['parentid', 'parent', 'parentref', 'parentcode', 'رقمالاب'],
        self::OUR_NUMBER => ['placeid', 'lavkooid'],
        self::OUR_PARENT => ['ourparent', 'parentplaceid'],
        self::COUNTRY => ['countrycode', 'iso2', 'الدوله'],
        self::LEVEL => ['type', 'kind', 'المستوي', 'النوع'],
        self::NAME => ['title', 'originalname', 'الاسم', 'district', 'quarter', 'neighbourhood', 'الحي'],
        self::ARABIC => ['arabicname', 'namearabic', 'arname', 'ar', 'الاسمالعربي', 'الاسمبالعربيه'],
        self::ENGLISH => ['englishname', 'nameenglish', 'enname', 'en', 'latinname', 'الاسمالانجليزي', 'الاسمبالانجليزيه'],
        self::OTHERS => ['aliases', 'alternatenames', 'altnames', 'اسماءاخري'],
        self::REGION => ['governorate', 'state', 'province', 'emirate', 'admin1', 'المنطقه', 'المحافظه', 'الاماره'],
        self::CITY => ['town', 'locality', 'المدينه'],
        self::LATITUDE => ['lat', 'y', 'خطالعرض'],
        self::LONGITUDE => ['lon', 'lng', 'long', 'x', 'خطالطول'],
        self::POPULATION => ['pop', 'inhabitants', 'السكان'],
        self::POSTCODES => ['postcode', 'postalcode', 'zip', 'zipcode', 'الرمزالبريدي', 'الرمز', 'رمز'],
        self::STATUS => ['state', 'active', 'الحاله'],
    ];

    /**
     * @param list<string> $heads
     * @return array<string, string> what it means => head
     */
    public static function guess(array $heads): array
    {
        $byKey = [];
        foreach ($heads as $head) {
            $byKey[PlaceText::key($head)] ??= $head;
        }
        $guessed = [];
        foreach (self::ALL as $meaning) {
            foreach ([PlaceText::key($meaning), ...self::ALSO_CALLED[$meaning]] as $key) {
                if (isset($byKey[$key]) && !in_array($byKey[$key], $guessed, true)) {
                    $guessed[$meaning] = $byKey[$key];
                    break;
                }
            }
        }

        return $guessed;
    }

    /**
     * @param array<string, mixed> $chosen as the form sends it
     * @param list<string> $heads
     * @return array<string, string>
     */
    public static function checked(array $chosen, array $heads): array
    {
        $map = array_filter(array_intersect_key($chosen, array_flip(self::ALL)), static fn (mixed $head): bool => is_string($head) && in_array($head, $heads, true));
        if (count($map) !== count(array_unique($map))) {
            throw new UploadRefusedException('one_column_means_one_thing');
        }
        if (array_intersect_key($map, [self::NAME => 1, self::ARABIC => 1, self::ENGLISH => 1]) === []) {
            throw new UploadRefusedException('one_column_holds_the_name');
        }

        return $map;
    }
}
