<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Credit\OrderCredit;

/** What the panel calls the settings of the profiles and what each may answer. */
final class ProfileSettingWords
{
    public static function group(string $group): string
    {
        return match ($group) {
            'system' => translate('profiles_in_this_shop'),
            'door' => translate('people_look_after_their_own_page'),
            'networks' => translate('social_networks_of_people'),
            'following' => translate('following_people'),
            'beside' => translate('a_picture_or_a_film_beside_a_product'),
            'links' => translate('links_and_who_brought_an_order'),
            'compare' => translate('people_beside_each_other'),
            'trending' => translate('who_is_asked_for_most'),
            'letters' => translate('letters_to_whoever_looks_after_a_page'),
            'filled' => translate('what_a_page_must_have_before_it_is_shown'),
            'search' => translate('own_words_for_search_engines'),
            'open_app' => translate('links_that_open_the_app'),
            'quiet' => translate('pages_nobody_uses'),
            'steps' => translate('settings_of_a_country_and_of_a_theme'),
            'carry' => translate('these_settings_as_a_file'),
            'advice' => translate('advice_from_the_figures'),
            'commission' => translate('what_people_earn'),
            'directory' => translate('the_lists_of_people'),
            'show' => translate('what_is_shown_of_somebody'),
            'content' => translate('products_they_recommend'),
            'storefront' => translate('a_small_shop_of_their_own'),
            'look' => translate('how_a_card_looks'),
            'limits' => translate('what_the_shop_allows'),
        };
    }

    /** What a member may change, in the words of the person who reads it. */
    public static function ability(string $ability): string
    {
        return match ($ability) {
            'words' => translate('words_of_the_page'),
            'pictures' => translate('pictures'),
            'look' => translate('the_look'),
            'goods' => translate('lists_of_products'),
            'networks' => translate('accounts_on_social_networks'),
            default => $ability,
        };
    }

    public static function memberState(string $state): string
    {
        return match ($state) {
            ProfileMember::ACTIVE => translate('signs_in'),
            ProfileMember::STOPPED => translate('may_not_come_in'),
            default => translate('invited'),
        };
    }

    public static function cameBy(string $basis): string
    {
        return $basis === OrderCredit::BY_CODE ? translate('a_coupon') : translate('a_link');
    }

    /** The words the lists of orders use. */
    public static function stateOfAnOrder(string $status): string
    {
        return translate(['processing' => 'packaging', 'failed' => 'failed_to_deliver'][$status] ?? $status);
    }

    /** What the pages a link opens are gathered under. */
    public static function opens(string $kind): string
    {
        return match ($kind) {
            ProfileLink::LIST => translate('lists_of_products'),
            ProfileLink::PRODUCT => translate('products'),
            default => translate('the_page'),
        };
    }

    public static function name(string $key): string
    {
        return match ($key) {
            'system.on' => translate('the_profiles_are_on'),
            'system.web' => translate('shown_on_the_website'),
            'system.app' => translate('shown_in_the_app'),
            'system.storefronts' => translate('people_may_have_a_small_shop_of_their_own'),
            'door.on' => translate('they_may_sign_in'),
            'door.applications' => translate('take_people_from_the_applications_to_sell'),
            'door.apply' => translate('a_form_where_people_ask_for_a_page_of_their_own'),
            'door.words' => translate('they_may_change_their_words'),
            'door.pictures' => translate('they_may_change_their_pictures'),
            'door.look' => translate('they_may_change_the_look'),
            'door.goods' => translate('they_may_choose_their_products'),
            'door.networks' => translate('they_may_write_their_networks'),
            'networks.on' => translate('networks_are_shown_on_their_pages'),
            'networks.approved' => translate('a_network_they_write_waits_for_your_yes'),
            'networks.which' => translate('networks_that_may_be_shown'),
            'following.on' => translate('customers_may_follow_people'),
            'beside.on' => translate('something_may_stand_beside_a_product_of_a_list'),
            'beside.what' => translate('what_may_stand_beside_a_product'),
            'links.on' => translate('links_count_and_orders_are_credited'),
            'links.coupons' => translate('a_coupon_of_a_person_is_credited_too'),
            'links.seen' => translate('they_see_their_links_and_figures'),
            'links.made' => translate('they_may_make_links_themselves'),
            'links.days' => translate('days_a_link_holds_after_it_was_opened'),
            'links.wins' => translate('when_an_order_has_a_coupon_and_a_link'),
            'links.several' => translate('when_links_of_several_people_were_opened'),
            'links.share_of_the_first' => translate('share_of_the_first_one_in_percent'),
            'links.least' => translate('they_see_no_figure_smaller_than'),
            'compare.on' => translate('the_administration_compares_people_with_each_other'),
            'trending.on' => translate('lists_and_sections_may_stand_by_what_is_asked_for_most'),
            'trending.by' => translate('what_is_counted'),
            'trending.days' => translate('in_how_many_days'),
            'trending.least' => translate('named_only_from_this_number'),
            'letters.accepted' => translate('when_they_are_let_in'),
            'letters.stopped' => translate('when_they_are_stopped'),
            'letters.approved' => translate('when_a_product_a_film_or_another_change_is_approved'),
            'letters.refused' => translate('when_a_change_is_sent_back_with_the_reason'),
            'letters.figures' => translate('what_their_links_brought_on_the_first_of_the_month'),
            'letters.paid' => translate('when_a_payment_to_them_is_recorded'),
            'filled.which' => translate('a_page_is_shown_only_with'),
            'search.on' => translate('a_page_may_have_a_title_a_sentence_and_a_picture_for_search_engines'),
            'links.enter_code' => translate('the_coupon_of_the_person_whose_link_was_opened_is_written_in_the_basket'),
            'open_app.on' => translate('the_address_of_a_page_opens_the_app_of_the_customers'),
            'content.whole_groups' => translate('a_whole_category_or_brand_may_be_added_to_a_list'),
            'quiet.on' => translate('propose_to_hide_pages_nobody_uses'),
            'quiet.days' => translate('days_without_a_change_an_opened_link_or_an_order'),
            'quiet.by_itself' => translate('hide_them_by_itself_every_night'),
            'steps.on' => translate('a_page_for_what_a_country_or_a_theme_says_otherwise'),
            'carry.on' => translate('they_may_be_taken_out_and_brought_into_another_shop'),
            'advice.on' => translate('the_shop_reads_the_figures_and_suggests'),
            'advice.seen' => translate('they_see_suggestions_for_their_own_page'),
            'advice.worded' => translate('the_writing_assistant_may_sum_them_up_when_asked'),
            'commission.trial' => translate('worked_out_on_trial_since'),
            'commission.real' => translate('for_real_since'),
            'commission.seen' => translate('they_see_what_they_earn'),
            'commission.hold' => translate('days_after_the_delivery_before_it_can_be_approved'),
            'commission.own_goods' => translate('they_earn_by_their_own_goods_too'),
            'commission.less_invitation' => translate('the_discount_of_an_invitation_is_taken_off_first'),
            'commission.notes' => translate('smallest_amount_that_can_be_paid'),
            'directory.order' => translate('order_of_the_list'),
            'directory.per_page' => translate('how_many_on_a_page'),
            'directory.endless' => translate('the_list_goes_on_by_itself_when_its_end_is_near'),
            'directory.followers' => translate('the_number_of_followers'),
            'show.type' => translate('what_somebody_is_called_under_the_name'),
            'show.headline' => translate('the_short_line'),
            'show.count' => translate('the_number_of_products'),
            'show.about' => translate('the_words_about_them'),
            'show.networks' => translate('their_accounts_on_networks'),
            'show.networks_on_card' => translate('networks_on_a_card_too'),
            'show.alike' => translate('others_like_them_at_the_end_of_the_page'),
            'show.alike_most' => translate('how_many_others_at_most'),
            'show.share' => translate('the_share_button_and_the_code'),
            'content.products_max' => translate('most_products_on_a_page'),
            'content.chosen_by' => translate('named_on_the_page_of_a_product_they_chose'),
            'storefront.open' => translate('the_small_shop_is_open'),
            'storefront.way_back' => translate('a_way_back_to_it_stands_in_the_basket_and_at_the_checkout'),
            'look.card' => translate('design_of_the_card'),
            'look.shape' => translate('shape_of_the_picture'),
            'look.ground' => translate('ground_of_the_card'),
            'look.align' => translate('side_of_the_words'),
            'look.name_size' => translate('size_of_the_name_in_percent'),
            'look.colours' => translate('colours_of_the_small_shop'),
            'look.letters' => translate('letters_of_the_small_shop'),
            'limits.cards' => translate('designs_that_may_be_chosen'),
            'limits.colours' => translate('colours_that_may_be_chosen'),
            'limits.letters' => translate('letters_that_may_be_chosen'),
            'limits.products_max' => translate('no_page_shows_more_products_than'),
        };
    }

    public static function answer(string $key, mixed $value): string
    {
        return match (true) {
            ProfileSettingRegistry::of($key)['type'] === 'moment' => $value === null ? translate('No') : dateForItsReaders(date: $value, format: 'd M Y, H:i'),
            $key === 'commission.notes' => sideBySide(array_map(static fn (float $note, string $code): string => amountWithCode(amount: $note, currencyCode: $code), $value, array_keys($value))),
            is_bool($value) => $value ? translate('Yes') : translate('No'),
            is_array($value) => sideBySide(array_map(static fn (string $one): string => self::oneOf($key, $one), $value)),
            $key === 'look.card' => self::card($value),
            is_int($value) => (string) $value,
            default => self::choice($value),
        };
    }

    /** One answer of a list of what may be chosen. */
    public static function oneOf(string $key, string $value): string
    {
        return match ($key) {
            'limits.cards' => self::card($value),
            'networks.which' => SocialNetworks::called($value),
            'filled.which' => self::part($value),
            'beside.what' => match ($value) {
                BesideAProduct::PICTURE => translate('a_picture_they_upload'),
                BesideAProduct::FILM => translate('a_film_they_upload'),
                default => translate('a_film_from_youtube'),
            },
            default => self::choice($value),
        };
    }

    public static function card(string $card): string
    {
        return match ($card) {
            'store_logo' => translate('card_sign_of_a_shop'),
            'influencer_portrait' => translate('card_portrait'),
            'circular_story' => translate('card_round_story'),
            'full_cover' => translate('card_full_picture'),
            'luxury_creator' => translate('card_evening'),
            'minimal' => translate('card_quiet_line'),
            'product_showcase' => translate('card_with_products'),
            'video_profile' => translate('card_with_a_video'),
            'horizontal_compact' => translate('card_small_row'),
            'editorial' => translate('card_magazine'),
            'expandable' => translate('card_that_opens'),
            'featured_campaign' => translate('card_of_a_campaign'),
        };
    }

    public static function status(string $status): string
    {
        return match ($status) {
            PublicProfile::DRAFT => translate('profile_not_published'),
            PublicProfile::PENDING => translate('profile_waits_for_approval'),
            PublicProfile::ACTIVE => translate('profile_published'),
            PublicProfile::HIDDEN => translate('profile_hidden'),
            PublicProfile::SUSPENDED => translate('profile_stopped'),
            PublicProfile::REJECTED => translate('profile_refused'),
        };
    }

    public static function step(string $step): string
    {
        return match ($step) {
            'store' => translate('from_the_settings_of_the_shop'),
            'store_market' => translate('from_the_settings_of_the_country'),
            'theme' => translate('from_the_theme'),
            'type' => translate('from_the_settings_of_the_type'),
            'profile' => translate('from_this_profile'),
            default => translate('as_it_came'),
        };
    }

    /** A part of a page that the shop may ask for before the page is shown. */
    public static function part(string $part): string
    {
        return match ($part) {
            'avatar' => translate('picture_of_the_card'),
            'cover' => translate('wide_picture'),
            'headline' => translate('the_short_line'),
            'about' => translate('the_words_about_them'),
            'networks' => translate('accounts_on_social_networks'),
            default => translate('a_list_with_a_product'),
        };
    }

    private static function choice(string $choice): string
    {
        return match ($choice) {
            'code' => translate('the_coupon_wins'),
            'link' => translate('the_link_wins'),
            'last' => translate('the_last_one_before_the_order'),
            'first' => translate('the_first_one'),
            'shared' => translate('the_first_and_the_last_share_it'),
            'manual' => translate('as_i_arrange_them'),
            'newest' => translate('newest_first'),
            ProfileTrends::TRENDING => translate('trending_first'),
            ProfileTrends::FOLLOWED => translate('the_most_followed_first'),
            ProfileTrends::BY_ORDERS => translate('orders_that_came_by_them'),
            ProfileTrends::BY_OPENINGS => translate('visitors_who_opened_their_links'),
            'name' => translate('by_name'),
            'arch' => translate('shape_arch'),
            'round' => translate('shape_round'),
            'soft' => translate('shape_soft_corners'),
            'square' => translate('shape_square'),
            'cut' => translate('shape_cut_corner'),
            'none' => translate('ground_none'),
            'surface' => translate('ground_white'),
            'tint' => translate('ground_tint'),
            'lamp' => translate('ground_main_colour'),
            'evening' => translate('ground_dark'),
            'gradient' => translate('ground_gradient'),
            'start' => translate('words_at_the_start'),
            'centre' => translate('words_in_the_middle'),
            'shop' => translate('as_the_shop_has_it'),
            'rose' => translate('colour_rose'),
            'plum' => translate('colour_plum'),
            'sea' => translate('colour_sea'),
            'clay' => translate('colour_clay'),
            'olive' => translate('colour_olive'),
            'night' => translate('colour_night_blue'),
            'fine' => translate('letters_fine'),
            'strong' => translate('letters_strong'),
        };
    }
}
