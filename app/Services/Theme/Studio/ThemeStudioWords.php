<?php

namespace App\Services\Theme\Studio;

use App\Services\Theme\Experience\ExperienceContract;

/** The words of the look panel, in the language of whoever is editing. */
final class ThemeStudioWords
{
    private const GROUPS = ['preset', 'colors', 'typography', 'layout', 'shape', 'glass', 'motion', 'components', 'appearance'];

    private const SENTENCES = [
        'saving' => 'saving', 'saved' => 'saved', 'failed' => 'could_not_save_try_again', 'reset' => 'reset_to_default', 'reset_group' => 'reset_this_group',
        'reset_to_inherited' => 'reset_to_inherited', 'add_after' => 'add_a_section_after_this_one', 'empty_slot' => 'empty_slot_only_you_see_this',
        'web_and_app' => 'website_and_app', 'app_only' => 'app_only', 'app_only_hint' => 'values_changed_here_reach_the_customer_app_and_leave_the_website_as_it_is',
        'surface' => 'where_the_change_applies', 'engine' => 'theme_engine', 'engine_signature' => 'signature', 'engine_classic' => 'classic',
        'presets_hint' => 'choosing_a_preset_changes_this_draft_only', 'classic_hint' => 'the_classic_theme_stays_exactly_as_customers_know_it',
        'preset_replaces' => 'the_changes_you_made_to_the_look_will_be_replaced_you_can_undo_this', 'inherited' => 'this_market_inherits_its_look_from_the_global_brand',
        'palette' => 'palette', 'contrast_low' => 'some_text_is_hard_to_read_publishing_waits_for_this', 'contrast_good' => 'text_contrast_meets_wcag_aa',
        'needs' => 'needs_at_least', 'glass_clear' => 'text_over_photos_stays_readable_from_a_glass_opacity_of', 'play_motion' => 'play_the_motion',
        'motion_hint' => 'a_visitor_who_asks_their_device_for_less_motion_always_gets_less',
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return array_map(translate(...), self::SENTENCES) + [
            'groups' => self::named('look_group_', self::GROUPS),
            'fields' => self::named('look_', array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), ExperienceContract::groups())))))),
            'options' => self::options(),
        ];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return self::named('look_option_', self::choices());
    }

    /** @return array<int, string> every choice a value of a look may be, by the name it is stored under */
    public static function choices(): array
    {
        $options = ['theme', 'rise', 'zoom'];

        foreach (ExperienceContract::groups() as $fields) {
            foreach ($fields as $field) {
                $options = [...$options, ...($field['options'] ?? [])];
            }
        }

        return array_values(array_unique($options));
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
