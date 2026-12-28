<?php

namespace App\Services\Commerce;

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

    /** A word as it stands inside a sentence and not at its head. */
    public static function within(string $word): string
    {
        return mb_strtolower(mb_substr($word, 0, 1)) . mb_substr($word, 1);
    }

    /** "and" before the next condition: Arabic writes it onto the word that follows. */
    public static function andThen(): string
    {
        return self::within(translate('and')) . (getDefaultLanguage() === 'sa' ? '' : ' ');
    }

    /** The value of a rule as it is read; the names of what stands for a number come in $names. */
    public static function valueOf(array $rule, array $names = []): string
    {
        $written = static fn (mixed $one): string => (string) ($names[$one] ?? (is_numeric($one) ? $one + 0 : $one));
        $value = $rule['value'] ?? '';

        return match (true) {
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
