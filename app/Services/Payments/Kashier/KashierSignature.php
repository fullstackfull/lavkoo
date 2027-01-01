<?php

namespace App\Services\Payments\Kashier;

use App\Services\Payments\Local\ProviderReply;
use SensitiveParameter;

/** The two texts Kashier signs with the Payment API Key: an order that is asked for, and a notification. Both are held to the examples of its documentation. */
final class KashierSignature
{
    /** The sender lists which fields it signed. A list that leaves one of these out proves nothing of the payment. */
    private const MUST_BE_SIGNED = ['merchantOrderId', 'transactionId', 'status', 'amount', 'currency'];

    public static function ofAnOrder(string $merchant, string $reference, string $amount, string $currency, #[SensitiveParameter] string $paymentKey): string
    {
        return hash_hmac('sha256', "/?payment={$merchant}.{$reference}.{$amount}.{$currency}", $paymentKey);
    }

    /** @param array<string, mixed> $data the `data` of the notification */
    public static function holds(array $data, ?string $signature, #[SensitiveParameter] ?string $paymentKey): bool
    {
        $signed = $data['signatureKeys'] ?? null;

        if ((string) $paymentKey === '' || (string) $signature === '' || !is_array($signed) || array_filter($signed, is_string(...)) !== $signed
            || array_diff(self::MUST_BE_SIGNED, $signed) !== []) {
            return false;
        }

        sort($signed, SORT_STRING);
        $fields = ProviderReply::holding(fields: $data);
        $text = implode('&', array_map(static fn (string $name): string => rawurlencode($name) . '=' . rawurlencode($fields->text($name)), $signed));

        return hash_equals(hash_hmac('sha256', $text, $paymentKey), strtolower($signature));
    }
}
