<?php

namespace App\Services\Seo;

/** What {@see SeoAuditService} finds is written for a technician; here is what the shop reads instead: what is wrong, and what mends it. */
class AFaultInPlainWords
{
    /** @return array{name: string, repair: string} */
    public static function of(string $code): array
    {
        [$name, $repair] = match ($code) {
            'missing_title' => [translate('it_has_no_title_for_the_search'), translate('its_name_in_the_shop_stands_there_until_you_write_one')],
            'title_too_long' => [translate('the_title_is_cut_off'), translate('bring_the_important_words_to_the_front_and_stay_below_60_letters')],
            'title_too_short' => [translate('the_title_says_too_little'), translate('say_what_it_is_and_whose_30_to_60_letters_read_well')],
            'missing_description' => [translate('it_has_no_description'), translate('without_one_the_search_engine_picks_any_words_of_the_page')],
            'description_too_long' => [translate('the_description_is_cut_off'), translate('stay_below_160_letters')],
            'description_too_short' => [translate('the_description_says_too_little'), translate('70_to_160_letters_give_a_reason_to_come_in')],
            'missing_h1' => [translate('the_page_has_no_heading'), translate('give_it_one_heading_that_says_what_it_is')],
            'missing_canonical' => [translate('the_page_does_not_name_its_own_address'), translate('name_the_one_address_it_is_to_be_found_under')],
            'missing_image_alt' => [translate('there_are_pictures_without_words'), translate('say_in_words_what_a_picture_shows')],
            'not_indexable' => [translate('it_is_hidden_from_the_search'), translate('allow_it_again_unless_that_is_what_you_want')],
            'missing_schema' => [translate('price_and_stock_are_not_told_to_the_search_engine'), translate('the_page_of_the_product_tells_them_by_itself')],
            'duplicate_title' => [translate('another_page_has_the_same_title'), translate('give_each_page_a_title_of_its_own')],
            'duplicate_description' => [translate('another_page_has_the_same_description'), translate('give_each_page_a_description_of_its_own')],
            default => [translate('something_is_missing'), ''],
        };

        return ['name' => $name, 'repair' => $repair];
    }
}
