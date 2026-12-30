<?php

namespace App\Services\Theme\Components;

use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Storefront\HomeCountry;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\PageSubject;

/**
 * The settings every section has beside its own: how it stands on the page, how it arrives, and where it is shown.
 *
 * `theme`, or nothing at all for a number, is "as the theme says", which is where every section starts. A field marked `look` is drawn by the style sheet of a
 * look and is offered only where the version has one. One with `on_pages` is offered on those pages alone.
 */
final class CommonFields
{
    public const DESIGN = 'design';

    public const MOTION = 'motion';

    public const VISIBILITY = 'visibility';

    /** The ones the footer of a page draws; the header's bar draws only the first and the last two. */
    public const IN_THE_FOOTER = ['background', 'padding_top', 'padding_bottom', 'width', 'alignment', 'visible', 'markets'];

    public const IN_THE_HEADER = ['background', 'visible', 'markets'];

    /** @return array<string, array<string, mixed>> */
    public static function schema(): array
    {
        $boxed = ['frame' => ['box']];
        $moving = ['section_motion' => ['fade', 'rise', 'zoom', 'blur', 'wipe']];

        return [
            'background'     => ['group' => self::DESIGN, 'type' => 'color', 'label' => 'background', 'default' => null],
            'padding_top'    => ['group' => self::DESIGN, 'type' => 'number', 'label' => 'padding_top', 'default' => 40, 'min' => 0, 'max' => 240, 'step' => 4, 'responsive' => true],
            'padding_bottom' => ['group' => self::DESIGN, 'type' => 'number', 'label' => 'padding_bottom', 'default' => 40, 'min' => 0, 'max' => 240, 'step' => 4, 'responsive' => true],
            'width'          => ['group' => self::DESIGN, 'type' => 'select', 'label' => 'width', 'default' => 'container', 'options' => ['container', 'narrow', 'full']],
            'alignment'      => ['group' => self::DESIGN, 'type' => 'select', 'label' => 'alignment', 'default' => 'start', 'options' => ['start', 'center', 'end']],
            'heading_style'  => ['group' => self::DESIGN, 'type' => 'select', 'label' => 'heading_style', 'default' => 'standard', 'options' => ['standard', 'editorial', 'compact']],
            'section_scheme' => ['group' => self::DESIGN, 'look' => true, 'type' => 'select', 'label' => 'section_scheme', 'default' => 'theme', 'options' => ['theme', 'light', 'dark', 'brand']],
            'frame'          => ['group' => self::DESIGN, 'look' => true, 'type' => 'select', 'label' => 'section_frame', 'default' => 'theme', 'options' => ['theme', 'box'], 'hint' => 'a_box_carries_the_background_and_stands_apart_from_the_page'],
            'frame_radius'   => ['group' => self::DESIGN, 'look' => true, 'type' => 'number', 'label' => 'corner_radius', 'default' => null, 'min' => 0, 'max' => 60, 'step' => 2, 'depends_on' => $boxed],
            'frame_border'   => ['group' => self::DESIGN, 'look' => true, 'type' => 'select', 'label' => 'border', 'default' => 'none', 'options' => ['none', 'line', 'accent'], 'depends_on' => $boxed],
            'frame_shadow'   => ['group' => self::DESIGN, 'look' => true, 'type' => 'select', 'label' => 'shadow', 'default' => 'none', 'options' => ['none', 'soft', 'deep'], 'depends_on' => $boxed],
            'section_glass'  => ['group' => self::DESIGN, 'look' => true, 'type' => 'select', 'label' => 'section_glass', 'default' => 'theme', 'options' => ['theme', 'glass', 'solid'], 'hint' => 'it_counts_for_the_cards_and_panes_of_this_section_one_without_any_wears_it_in_a_box'],
            'image_ratio'    => ['group' => self::DESIGN, 'look' => true, 'type' => 'select', 'label' => 'image_ratio', 'default' => 'theme', 'options' => ['theme', 'square', 'portrait', 'tall', 'landscape'], 'hint' => 'it_counts_for_pictures_in_rows_and_grids_a_picture_that_fills_the_section_keeps_its_height'],

            'section_motion'   => ['group' => self::MOTION, 'look' => true, 'type' => 'select', 'label' => 'section_motion', 'default' => 'theme', 'options' => ['theme', 'none', 'fade', 'rise', 'zoom', 'blur', 'wipe'], 'responsive' => true],
            'motion_direction' => ['group' => self::MOTION, 'look' => true, 'type' => 'select', 'label' => 'motion_direction', 'default' => 'up', 'options' => ['up', 'down', 'forward', 'backward'], 'depends_on' => ['section_motion' => ['rise', 'wipe']]],
            'motion_intensity' => ['group' => self::MOTION, 'look' => true, 'type' => 'select', 'label' => 'motion_intensity', 'default' => 'medium', 'options' => ['gentle', 'medium', 'strong'], 'depends_on' => ['section_motion' => ['rise', 'zoom', 'blur']]],
            'motion_duration'  => ['group' => self::MOTION, 'look' => true, 'type' => 'number', 'label' => 'motion_duration_ms', 'default' => null, 'min' => 100, 'max' => 2000, 'step' => 50, 'depends_on' => $moving],
            'motion_delay'     => ['group' => self::MOTION, 'look' => true, 'type' => 'number', 'label' => 'motion_delay_ms', 'default' => 0, 'min' => 0, 'max' => 2000, 'step' => 50, 'depends_on' => $moving],
            'motion_easing'    => ['group' => self::MOTION, 'look' => true, 'type' => 'select', 'label' => 'motion_easing', 'default' => 'theme', 'options' => ['theme', ...array_keys(ExperienceContract::EASINGS)], 'depends_on' => $moving],
            'motion_trigger'   => ['group' => self::MOTION, 'look' => true, 'type' => 'select', 'label' => 'motion_trigger', 'default' => 'seen', 'options' => ['seen', 'page_opens'], 'depends_on' => $moving],
            'motion_repeat'    => ['group' => self::MOTION, 'look' => true, 'type' => 'select', 'label' => 'motion_repeat', 'default' => 'once', 'options' => ['once', 'every_time'], 'depends_on' => $moving + ['motion_trigger' => ['seen']]],
            'motion_stagger'   => ['group' => self::MOTION, 'look' => true, 'type' => 'boolean', 'label' => 'motion_one_after_another', 'default' => true, 'depends_on' => $moving],

            'visible' => ['group' => self::VISIBILITY, 'type' => 'boolean', 'label' => 'visible', 'default' => true, 'responsive' => true],
            'only_in_an_empty_basket' => ['group' => self::VISIBILITY, 'type' => 'boolean', 'label' => 'only_in_an_empty_basket', 'default' => false, 'on_pages' => ['shop-cart'], 'hint' => 'it_goes_as_soon_as_there_is_something_in_the_basket'],
            'markets' => ['group' => self::VISIBILITY, 'type' => 'markets', 'label' => 'show_in_markets', 'default' => null, 'options' => HomeCountry::with(GatewayCapabilityRegistry::MARKETS), 'hint' => 'nothing_ticked_means_every_market_this_theme_reaches'],
            PageSubject::ONLY_BRANDS => ['group' => self::VISIBILITY, 'type' => 'resource', 'label' => 'only_on_these_brands', 'default' => null, 'resource' => 'brand', 'multiple' => true, 'on_pages' => PageSubject::OF_A_BRAND, 'hint' => 'nothing_chosen_means_every_brand_the_preview_opens_one_of_those_you_choose'],
            PageSubject::ONLY_DEPARTMENTS => ['group' => self::VISIBILITY, 'type' => 'resource', 'label' => 'only_in_these_departments', 'default' => null, 'resource' => 'category', 'multiple' => true, 'on_pages' => PageSubject::OF_A_DEPARTMENT, 'hint' => 'nothing_chosen_means_every_department_one_you_choose_counts_for_all_that_lies_in_it'],
        ];
    }
}
