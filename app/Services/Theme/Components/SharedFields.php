<?php

namespace App\Services\Theme\Components;

use App\Services\Theme\PageSubject;
use Illuminate\Support\Carbon;

/** Fields that mean the same thing in every component which has them. */
final class SharedFields
{
    /** A picture that may be another one on a phone, in the app, in the dark palette and in one market. */
    public const PICTURE = ['type' => 'image', 'label' => 'image', 'default' => '', 'versions' => true];

    public const DESCRIPTION = ['type' => 'text', 'label' => 'image_description', 'default' => '', 'hint' => 'what_the_picture_shows_for_those_who_cannot_see_it'];

    /** How a section draws its pictures, for every one of them that does not choose for itself. */
    public const PICTURES_OF_A_SECTION = [
        'image_fit'   => ['type' => 'select', 'label' => 'image_fit', 'default' => 'cover', 'options' => ['cover', 'contain']],
        'focal_point' => ['type' => 'focal', 'label' => 'focal_point', 'default' => null, 'hint' => 'drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view'],
        'mirror'      => ['type' => 'select', 'label' => 'turn_the_picture_round', 'default' => 'none', 'options' => ['none', 'in_left_to_right', 'in_right_to_left'], 'hint' => 'so_that_its_empty_side_stays_under_the_words_in_the_other_direction_of_reading'],
    ];

    /** The same two for one card. `section` is "as the section says". */
    public const PICTURE_OF_A_CARD = [
        'image_alt'   => self::DESCRIPTION,
        'image_fit'   => ['type' => 'select', 'label' => 'image_fit', 'default' => 'section', 'options' => ['section', 'cover', 'contain']],
        'focal_point' => ['type' => 'focal', 'label' => 'focal_point', 'default' => null, 'hint' => 'drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view', 'image_key' => 'image'],
    ];

    /** The brand or the department a section shows: one the merchant names, or the one of the page it stands on. */
    public const BRAND_OF_THE_PAGE = ['type' => 'select', 'label' => 'which_brand', 'default' => 'chosen', 'options' => ['chosen', PageSubject::THE_PAGE], 'on_pages' => PageSubject::OF_A_BRAND, 'hint' => 'on_every_brand_and_product_its_own_brand_and_nothing_where_there_is_none'];

    public const DEPARTMENT_OF_THE_PAGE = ['type' => 'select', 'label' => 'which_department', 'default' => 'chosen', 'options' => ['chosen', PageSubject::THE_PAGE], 'on_pages' => PageSubject::OF_A_DEPARTMENT, 'hint' => 'on_every_department_and_product_its_own_department_and_nothing_where_there_is_none'];

    public const HEADING = [
        'eyebrow'  => ['type' => 'text', 'label' => 'eyebrow', 'default' => ''],
        'title'    => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'subtitle' => ['type' => 'textarea', 'label' => 'subtitle', 'default' => ''],
    ];

    public const BUTTON = [
        'link'        => ['type' => 'link', 'label' => 'link', 'default' => ''],
        'button_text' => ['type' => 'text', 'label' => 'button_text', 'default' => ''],
    ];

    /** When a thing is shown: from the first of them until the second, and always where neither is written. */
    public const SEASON = [
        'starts_on' => ['type' => 'datetime', 'label' => 'starts_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        'ends_on' => ['type' => 'datetime', 'label' => 'ends_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
    ];

    public const GAP = ['type' => 'number', 'label' => 'gap', 'default' => 20, 'min' => 0, 'max' => 64, 'step' => 2, 'responsive' => true];

    /** Where the products of a section come from. The picker follows the source, and "manual" means exactly these products in this order. */
    public const PRODUCTS_FROM = [
        'source'        => ['type' => 'source', 'label' => 'product_source', 'default' => 'featured', 'options' => ['featured', 'best_selling', 'trending', 'new_arrival', 'top_rated', 'category', 'brand', 'manual', 'collection'],
                            'hint' => 'trending_is_what_visitors_opened_most_this_week_and_best_sellers_stand_in_while_there_are_too_few'],
        'source_id'     => ['type' => 'resource', 'label' => 'choose_category_or_brand', 'default' => null, 'resource_from' => 'source', 'depends_on' => ['source' => ['category', 'brand']]],
        'product_ids'   => ['type' => 'resource', 'label' => 'choose_products', 'default' => null, 'resource' => 'product', 'multiple' => true, 'depends_on' => ['source' => ['manual']]],
        'collection_id' => ['type' => 'resource', 'label' => 'choose_a_collection', 'default' => null, 'resource' => 'product_collection', 'depends_on' => ['source' => ['collection']]],
    ];

    /** Whether what carries a SEASON is in it. */
    public static function isInSeason(array $settings): bool
    {
        return (empty($settings['starts_on']) || Carbon::parse($settings['starts_on'])->isPast())
            && (empty($settings['ends_on']) || Carbon::parse($settings['ends_on'])->isFuture());
    }
}
