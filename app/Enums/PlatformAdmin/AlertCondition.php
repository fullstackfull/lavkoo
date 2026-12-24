<?php

namespace App\Enums\PlatformAdmin;

/**
 * The condition an alert was raised for, as the lists it leads to take it (`condition=oversold`).
 *
 * A list under a condition holds what the alert counted and nothing near it: each condition is read by the query, or by the condition of the
 * query, that made the figure ({@see \App\Services\PlatformAdmin\PlatformConditionedLists}).
 */
enum AlertCondition: string
{
    case ZeroStock = 'zero_stock';
    case Oversold = 'oversold';
    case PendingTooLong = 'pending_too_long';
    case PaymentStuck = 'payment_stuck';
    case WebhookFailed = 'webhook_failed';
    case OpenIssue = 'open_issue';
    case AwaitingApproval = 'awaiting_approval';

    /** The conditions each list of the API can be asked for. A list that is not here takes none. */
    private const OF_A_LIST = [
        'orders' => [self::PendingTooLong, self::PaymentStuck, self::WebhookFailed],
        'products' => [self::ZeroStock, self::Oversold],
        'inventory' => [self::ZeroStock, self::Oversold],
        'sellers' => [self::OpenIssue, self::AwaitingApproval, self::WebhookFailed],
        'returns' => [self::AwaitingApproval],
    ];

    /** @return list<self> */
    public static function ofList(string $list): array
    {
        return self::OF_A_LIST[$list] ?? [];
    }
}
