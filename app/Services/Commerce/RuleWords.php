<?php

namespace App\Services\Commerce;

use Illuminate\Support\Facades\Session;

/**
 * A rule said as a person says it: "number of orders is more than 3". The rows of the form, the lists and the words of a refusal all speak from here.
 */
final class RuleWords
{
    /** What a rule about a customer reads, as the subject of its sentence. */
    public static function ofTheCustomer(string $field): string
    {
        return match ($field) {
            'orders_count' => translate('their_number_of_orders'),
            'days_since_last_order' => translate('the_days_since_their_last_order'),
            'days_since_registration' => translate('the_days_since_they_signed_up'),
            'total_spent' => translate('what_they_spent_in_all'),
            default => CommerceWords::of(word: $field),
        };
    }

    /** What a rule about a product reads, as the subject of its sentence. */
    public static function ofTheProduct(string $field): string
    {
        return match ($field) {
            'price' => translate('the_price_of_theirs'),
            'stock' => translate('the_pieces_in_stock'),
            'discount' => translate('the_discount_on_them'),
            'category' => translate('the_category_of_theirs'),
            'brand' => translate('the_brand_of_theirs'),
            'featured' => translate('the_featured_mark_is_on'),
            'created_at' => translate('the_day_they_were_added'),
            'rating' => translate('the_stars_of_theirs'),
            'sales_30d' => translate('the_sales_in_the_last_30_days'),
            'views_30d' => translate('the_views_in_the_last_30_days'),
            'carted_30d' => translate('the_times_put_in_a_cart_in_the_last_30_days'),
            'wishlist_count' => translate('the_customers_who_keep_them_as_favourite'),
            default => CommerceWords::of(word: $field),
        };
    }

    /** The order a collection stands in. */
    public static function ofTheOrder(string $sort): string
    {
        return match ($sort) {
            'sales_30d' => translate('most_sold_first'),
            'views_30d' => translate('most_viewed_first'),
            'carted_30d' => translate('most_put_in_a_cart_first'),
            'rating' => translate('best_rated_first'),
            'wishlist_count' => translate('most_kept_as_favourite_first'),
            'newest' => translate('newest_first'),
            'price_low' => translate('cheapest_first'),
            'price_high' => translate('dearest_first'),
            default => CommerceWords::of(word: $sort),
        };
    }

    /** One of the ready lists of the shop. */
    public static function ofTheSource(string $source): string
    {
        return match ($source) {
            'featured' => translate('featured_products'),
            'best_selling' => translate('best_selling'),
            'new_arrival' => translate('new_arrivals'),
            'top_rated' => translate('top_rated'),
            default => CommerceWords::of(word: $source),
        };
    }

    /**
     * A rule of a collection whole: "price is less than 100".
     *
     * @param array<string, array<int, string>> $names of the categories and brands, by field
     */
    public static function ofTheRule(array $rule, array $names = []): string
    {
        $field = $rule['field'] ?? '';
        $subject = self::within(self::ofTheProduct(field: $field));

        return $field === 'featured' ? $subject : implode(' ', [$subject, self::within(CommerceWords::of(word: $rule['operator'] ?? '')), self::valueOf(rule: $rule, names: $names[$field] ?? [])]);
    }

    /** A word as it stands inside a sentence and not at its head. */
    public static function within(string $word): string
    {
        return mb_strtolower(mb_substr($word, 0, 1)) . mb_substr($word, 1);
    }

    /** "and" before the next condition: Arabic writes it onto the word that follows. */
    public static function andThen(): string
    {
        return self::within(translate('and')) . (Session::get('direction') === 'rtl' ? '' : ' ');
    }

    /** The value of a rule as it is read; the names of what stands for a number come in $names. */
    public static function valueOf(array $rule, array $names = []): string
    {
        $written = static fn (mixed $one): string => (string) ($names[$one] ?? (is_numeric($one) ? $one + 0 : $one));
        $value = $rule['value'] ?? '';

        return match (true) {
            ($rule['operator'] ?? '') === 'within_last_days' && is_numeric($value) => countOf(of: 'day', count: (int) $value),
            !is_array($value) => $written($value),
            ($rule['operator'] ?? '') === 'between' => implode(' ' . self::within(translate('and')) . ' ', array_map($written, $value)),
            default => implode(getDefaultLanguage() === 'en' ? ', ' : '، ', array_map($written, $value)),
        };
    }

    /**
     * What the server found wrong, said to the person who wrote it.
     *
     * @param array<int, string> $errors as SegmentRules, CollectionRuleRegistry, MerchandisingRules and ExperimentRules name them: "rule_2:value_must_be_a_number"
     */
    public static function ofTheFaults(array $errors): string
    {
        return implode(' ', array_unique(array_map(static function (string $error): string {
            [$where, $what] = array_pad(explode(':', $error, 2), 2, '');
            $said = match (true) {
                $what === 'between_needs_two_numbers' => translate('write_a_number_in_both_fields'),
                $what === 'value_must_be_a_number' => translate('write_a_number'),
                str_starts_with($what, 'value_does_not_fit_') => translate('what_you_wrote_does_not_fit_this_condition'),
                str_starts_with($what, 'at_most_') => translate('there_is_room_for_at_most') . ' ' . (int) substr($what, 8),
                $where === 'pinned_and_excluded_at_once' => translate('a_product_cannot_be_fixed_in_its_place_and_left_out_at_once'),
                $what === 'weight_out_of_range' => translate('the_lift_is_a_number_from_1_to_1000'),
                str_ends_with($what, '_needs_an_id') => translate('choose_what_it_is_about'),
                $what === 'cycle_detected' => translate('two_collections_cannot_stand_in_for_each_other'),
                $what === 'key_taken' => translate('two_versions_have_the_same_name'),
                $what === 'weight_must_be_1_to_99' => translate('the_share_of_a_version_is_a_number_from_1_to_99'),
                $what === 'weights_exceed_100_percent' => translate('the_shares_come_to_more_than_100_percent'),
                $what === 'changes_nothing_the_section_type_understands' => translate('this_version_changes_nothing'),
                default => translate('this_condition_is_not_known'),
            };

            return preg_match('/^(?:rule|variant)_(\d+)$/', $where, $number) ? '(' . $number[1] . ') ' . $said . '.' : $said . '.';
        }, $errors)));
    }
}
