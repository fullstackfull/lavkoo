<?php

namespace App\Services\Media;

/** What media-guide.js says about a file somebody chose, in the language of whoever chose it. */
final class MediaGuideWords
{
    private const SCRIPT = [
        'cancel', 'crop', 'crop_again', 'crop_happens_before_sending_and_the_file_on_your_device_stays_as_it_is', 'free_shape', 'go_back_to_the_original_picture',
        'move_the_frame_or_tap_what_matters_most_to_centre_it', 'part_of_the_picture', 'recommended_shape', 'size_after_the_crop', 'size_of_the_frame', 'use_this_part',
        'film_as_it_is_seen', 'film_cannot_be_played_here', 'film_is_heavy', 'film_is_long', 'film_is_small', 'film_judged_good', 'film_seen_after_the_cut', 'film_shape_is_cut',
        'film_shape_leaves_room', 'file_is_not_a_picture_we_can_read', 'file_is_over_the_limit', 'file_judged_good', 'format_is_not_taken', 'picture_has_no_transparency', 'picture_is_heavy',
        'picture_is_small', 'picture_judged_good', 'picture_shape_is_cut', 'picture_shape_leaves_room', 'picture_was_squeezed', 'preview_of_the_cut', 'preview_of_the_picture',
    ];

    /** @return array<string, string> */
    public static function forTheScript(): array
    {
        return array_combine(self::SCRIPT, array_map(translate(...), self::SCRIPT));
    }
}
