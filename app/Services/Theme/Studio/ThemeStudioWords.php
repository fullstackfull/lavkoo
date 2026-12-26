<?php

namespace App\Services\Theme\Studio;

use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\SectionRegistry;

/** The words of the look panel, in the language of whoever is editing. */
final class ThemeStudioWords
{
    private const GROUPS = ['preset', 'colors', 'typography', 'layout', 'shape', 'glass', 'motion', 'components', 'appearance'];

    /** The choices of a look whose name alone does not say what comes of them. */
    private const HINTS = ['card_pictures', 'sold_out'];

    private const SENTENCES = [
        'saving' => 'saving', 'saved' => 'saved', 'failed' => 'could_not_save_try_again', 'reset' => 'reset_to_default', 'reset_group' => 'reset_this_group',
        'reset_all' => 'reset_the_whole_look', 'reset_all_ask' => 'every_change_made_to_the_look_of_this_draft_will_go_you_can_undo_this', 'add_after' => 'add_a_section_after_this_one', 'empty_slot' => 'empty_slot_only_you_see_this',
        'web_and_app' => 'website_and_app', 'app_only' => 'app_only', 'app_only_hint' => 'values_changed_here_reach_the_customer_app_and_leave_the_website_as_it_is',
        'surface' => 'where_the_change_applies', 'presets_hint' => 'choosing_a_preset_changes_this_draft_only', 'reset_to_inherited' => 'reset_to_inherited',
        'preset_replaces' => 'the_changes_you_made_to_the_look_will_be_replaced_you_can_undo_this', 'inherited' => 'this_market_inherits_its_look_from_the_global_brand',
        'palette' => 'palette', 'contrast_low' => 'some_text_is_hard_to_read_publishing_waits_for_this', 'contrast_good' => 'text_contrast_meets_wcag_aa',
        'needs' => 'needs_at_least', 'glass_clear' => 'text_over_photos_stays_readable_from_a_glass_opacity_of', 'play_motion' => 'play_the_motion',
        'one_on_each_line' => 'one_on_each_line_up_to_eight',
        'motion_hint' => 'a_visitor_who_asks_their_device_for_less_motion_always_gets_less',
    ];

    /** What builder.js says, by the key it is translated under. */
    private const BUILDER = [
        'what_stands_in_a_deleted_area_moves_to_the_area_before_it',
        'Mobile_App', 'Uploading', 'Website', 'about_this_component', 'add_item', 'add_to_this_area', 'allowed_values_are_between', 'are_you_sure', 'arrangement', 'back_to_section',
        'back_to_the_middle', 'bold', 'cancel', 'clear', 'clear_formatting', 'content', 'could_not_save_try_again', 'customer_app', 'delete', 'delete_image',
        'delete_this_image_from_the_library', 'delete_this_section_and_everything_in_it', 'demonstration_picture', 'desktop', 'duplicate', 'ends_at', 'for_a_phone', 'for_dark_mode',
        'for_the_app', 'guests', 'heading', 'hidden', 'https_example_com_page', 'in_the_app', 'inherit', 'italic',
        'leave_empty_to_run_always_times_are_the_stores_clock_not_the_visitors', 'library', 'link', 'list', 'load_the_newer_draft', 'logged_in_customers',
        'manage_banners_in_banner_setup', 'minutes', 'mobile', 'no_connection_your_changes_are_kept_here_and_sent_when_it_is_back', 'no_images_uploaded_yet',
        'no_linked_banner_use_the_image_below', 'no_matches', 'nothing_here_yet_add_the_first_item', 'nothing_picked_showing_all', 'nothing_picked_yet',
        'nothing_ticked_means_every_surface_use_this_only_to_keep_a_section_out_of_one_app', 'nothing_ticked_means_everyone', 'other_versions_of_this_picture',
        'play_the_motion_of_this_section', 'reaches_apps_that_say_they_can_draw_it', 'reaches_the_website_and_every_app', 'replace_it_with_your_own_before_you_open', 'reset_to_default', 'save_mine_on_top_of_it',
        'saved', 'saving', 'schedule', 'search_to_pick', 'settings', 'show_hide', 'shows_in_every_place_you_tick_nothing_ticked_means_everywhere',
        'somebody_else_changed_this_draft_after_you_opened_it', 'starts_at', 'tablet', 'this_draft_was_changed_elsewhere', 'this_link_works_for_the_next',
        'this_section_does_not_move_by_itself', 'this_section_has_nothing_to_write', 'this_is_no_address_a_link_can_lead_to', 'this_version_is_published_and_read_only_duplicate_it_to_a_draft_to_edit',
        'unsaved_changes', 'upload', 'vendor_app', 'visible', 'web_storefront', 'website_and_app', 'website_and_newer_apps', 'website_only', 'what_it_shows', 'what_the_section_shows',
        'what_to_search_for', 'where_it_appears', 'where_it_leads', 'which_app', 'who_sees_it',
        'you_were_signed_out_sign_in_again_in_another_window_and_your_changes_are_sent',
    ];

    /** What workshop.js says. */
    private const MEDIA = [
        'Uploading', 'could_not_save_try_again', 'crop_this_picture', 'delete_this_image_from_the_library', 'demonstration_picture', 'no_images_uploaded_yet', 'no_picture_matches_your_search',
        'part_of_the_picture', 'picture_cropped_the_first_one_is_still_here', 'picture_is_small', 'saved', 'shown_in_its_place_in', 'show_this_picture_where_the_draft_shows_the_other',
        'delete_this_film_from_the_library', 'no_film_matches_your_search', 'no_films_uploaded_yet', 'show_this_film_where_the_draft_shows_the_other', 'the_server_takes_smaller_files_than_this_film',
        'the_draft_does_not_show_that_picture', 'file_is_over_the_limit', 'uploaded',
    ];

    private const WORKSHOP = [
        'add', 'add_below_them', 'cancel', 'delete', 'keep_this_page_layout', 'keep_this_section', 'kept_things_can_be_added_to_any_page', 'name_it', 'nothing_kept_yet',
        'remove_this_from_the_library', 'replace_the_sections_here', 'replacing_can_be_undone', 'save', 'section', 'section_copied',
        'some_sections_cannot_stand_on_this_page_and_were_left_out', 'use_this_page_layout', 'whole_page',
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return array_map(translate(...), self::SENTENCES) + [
            'groups' => self::named('look_group_', self::GROUPS),
            'fields' => self::named('look_', array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), ExperienceContract::groups())))))),
            'hints' => self::named('look_hint_', self::HINTS),
            'options' => self::options(),
            'builder' => self::named('', self::BUILDER),
            'pages' => self::pages(),
            'media' => self::named('', self::MEDIA),
            'workshop' => self::named('', self::WORKSHOP),
        ];
    }

    /** @return array<string, string> the pages every theme has, by their slugs. A page somebody made has a title of its own */
    public static function pages(): array
    {
        return ['home' => translate('Home'), 'header' => translate('header'), 'footer' => translate('Footer')];
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     * @return array<string, string> the names and the short descriptions of these components or looks, by their keys
     */
    public static function describing(array $definitions): array
    {
        return self::named('', array_values(array_unique([...array_column($definitions, 'label'), ...array_column($definitions, 'hint')])));
    }

    /** @return array<string, string> the families of the library, by the name a component gives */
    public static function categories(): array
    {
        return array_combine(array_keys(SectionRegistry::CATEGORIES), self::named('', array_values(SectionRegistry::CATEGORIES)));
    }

    /** @return array<string, string> every choice of a select of the studio, by the name it is stored under */
    public static function options(): array
    {
        $banners = self::bannerTypes();

        return self::named('look_option_', self::choices()) + array_combine($banners, array_map(static fn (string $type): string => translate(str_replace(' ', '_', $type)), $banners));
    }

    /** @return array<int, string> what a value of the look or of a section may be, the types of banner apart: those are named in Promotion as well */
    public static function choices(): array
    {
        $ofTheLook = array_merge(...array_values(array_map(static fn (array $fields): array => self::optionsIn($fields), ExperienceContract::groups())));

        return array_values(array_unique(['theme', 'rise', 'zoom', ...$ofTheLook, ...array_diff(self::optionsOfTheSections(), self::bannerTypes())]));
    }

    /** @return array<int, string> */
    private static function bannerTypes(): array
    {
        return array_values(array_filter(self::optionsOfTheSections(), static fn (string $option): bool => str_contains($option, ' ')));
    }

    /** @return array<int, string> */
    private static function optionsOfTheSections(): array
    {
        $registry = app(SectionRegistry::class);
        $schemas = [$registry->commonSchema(), ...array_column($registry->types(), 'schema'), ...array_column($registry->blockTypes(), 'schema')];

        return array_values(array_unique(array_merge(...array_map(static fn (array $schema): array => self::optionsIn($schema), $schemas))));
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<int, string>
     */
    private static function optionsIn(array $fields): array
    {
        return array_map(strval(...), array_merge(...array_values(array_map(static fn (array $field): array => $field['type'] === 'markets' ? [] : array_values($field['options'] ?? []), $fields))));
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, string>
     */
    private static function named(string $prefix, array $names): array
    {
        return array_combine($names, array_map(static fn (string $name): string => translate($prefix . $name), $names));
    }
}
