<?php

namespace App\Services\Refund;

/** What a person says of money an order has on record as given back another way: these records are wrong, nobody handed it over, and why they say so. */
final readonly class NotHandedOver
{
    public const LONGEST_REASON = 500;

    public const RECORDS_FIELD = 'not_handed_over';

    public const REASON_FIELD = 'why_not_handed_over';

    public const RULES = [
        self::RECORDS_FIELD => 'nullable|array|max:50',
        self::RECORDS_FIELD . '.*' => 'string|max:60',
        self::REASON_FIELD => 'nullable|string|max:' . self::LONGEST_REASON,
    ];

    /** @param list<string> $records the names of the records ({@see RecordedAnotherWay::$name}) */
    private function __construct(public array $records, public string $reason, public ?int $by)
    {
    }

    /** Null where nothing was ticked, or no reason was written. */
    public static function said(mixed $records, mixed $reason, ?int $by): ?self
    {
        $names = is_array($records) ? array_values(array_unique(array_filter($records, 'is_string'))) : [];
        $why = is_string($reason) ? mb_substr(trim($reason), 0, self::LONGEST_REASON) : '';
        sort($names);

        return $names === [] || $why === '' ? null : new self(records: $names, reason: $why, by: $by);
    }
}
