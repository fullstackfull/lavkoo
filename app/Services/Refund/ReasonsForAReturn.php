<?php

namespace App\Services\Refund;

use App\Services\Platform\Policy;

/** The reasons a customer chooses from when they send something back, which the owner picks out of the ones there are. While the list is off they write in their own words. */
final class ReasonsForAReturn
{
    public const LIST_IS_USED = 'sent_back_reasons_from_a_list';

    public const LIST = 'sent_back_reasons';

    public const ALL = [
        'it_arrived_damaged', 'it_does_not_work', 'the_wrong_item_came', 'the_wrong_shade_or_size_came', 'it_is_not_as_described',
        'something_is_missing', 'it_came_too_late', 'it_is_past_its_date', 'i_ordered_by_mistake', 'i_changed_my_mind', 'another_reason',
    ];

    public const TO_BEGIN_WITH = [
        'it_arrived_damaged', 'the_wrong_item_came', 'the_wrong_shade_or_size_came', 'it_is_not_as_described', 'i_changed_my_mind', 'another_reason',
    ];

    /** @return list<string> nothing while the list is off */
    public static function offered(): array
    {
        $policy = app(Policy::class);

        return $policy->get(self::LIST_IS_USED) ? array_values((array) $policy->get(self::LIST)) : [];
    }

    /** @return list<array{code: string, label: string}> */
    public static function inWords(): array
    {
        return array_map(static fn (string $code): array => ['code' => $code, 'label' => translate($code)], self::offered());
    }

    /** What is kept as the reason: the customer's own words, or the words of the reason they chose where they wrote none. */
    public static function toKeep(?string $code, ?string $written): string
    {
        $written = trim((string) $written);

        return match (true) {
            $written !== '' => $written,
            $code !== null => translate($code),
            default => '',
        };
    }
}
