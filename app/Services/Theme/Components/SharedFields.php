<?php

namespace App\Services\Theme\Components;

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
    ];

    /** The same two for one card. `section` is "as the section says". */
    public const PICTURE_OF_A_CARD = [
        'image_alt'   => self::DESCRIPTION,
        'image_fit'   => ['type' => 'select', 'label' => 'image_fit', 'default' => 'section', 'options' => ['section', 'cover', 'contain']],
        'focal_point' => ['type' => 'focal', 'label' => 'focal_point', 'default' => null, 'hint' => 'drag_the_dot_onto_the_part_of_the_picture_that_must_stay_in_view', 'image_key' => 'image'],
    ];

    public const HEADING = [
        'eyebrow'  => ['type' => 'text', 'label' => 'eyebrow', 'default' => ''],
        'title'    => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'subtitle' => ['type' => 'textarea', 'label' => 'subtitle', 'default' => ''],
    ];

    public const BUTTON = [
        'link'        => ['type' => 'link', 'label' => 'link', 'default' => ''],
        'button_text' => ['type' => 'text', 'label' => 'button_text', 'default' => ''],
    ];

    public const GAP = ['type' => 'number', 'label' => 'gap', 'default' => 20, 'min' => 0, 'max' => 64, 'step' => 2, 'responsive' => true];
}
