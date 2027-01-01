<?php

namespace App\Services\Payments\Local\Paymob;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * What Paymob signs, which differs by the kind of message: a transaction it tells the server, the same transaction in the address a browser comes back
 * on, and a card it saved. By "HMAC transaction callback" (1 June 2026) and "HMAC for card tokens" (16 November 2026), both read 31 December 2026.
 *
 * The signature covers neither our reference (`merchant_order_id`) nor the merchant, so a true signature proves the transaction and not whose payment
 * it is: that is read from Paymob.
 */
final class PaymobSignature
{
    private const TRANSACTION = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture',
        'is_refunded', 'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    private const CARD = ['card_subtype', 'created_at', 'email', 'id', 'masked_pan', 'merchant_id', 'order_id', 'token'];

    public static function holds(Request $message, #[SensitiveParameter] ?string $secret): bool
    {
        $given = $message->query('hmac');
        $signed = self::signedTextOf(message: $message);

        return $secret !== null && $secret !== '' && is_string($given) && $signed !== null
            && hash_equals(hash_hmac('sha512', $signed, $secret), strtolower($given));
    }

    /** What the signature is over, or null for a message Paymob does not sign in a way that is written down. */
    public static function signedTextOf(Request $message): ?string
    {
        if (!$message->isMethod('POST')) {
            // PHP writes the dots of a name in an address as underscores, and the order stands there under either of two names.
            $fields = $message->query();
            $names = array_map(static fn (string $name): string => str_replace('.', '_', $name), self::TRANSACTION);

            return self::joined(values: array_map(static fn (string $name): mixed => $fields[$name] ?? ($name === 'order_id' ? ($fields['order'] ?? null) : null), $names));
        }

        $body = self::bodyOf(message: $message);
        $names = match ($body['type'] ?? null) {
            'TRANSACTION' => self::TRANSACTION,
            'TOKEN' => self::CARD,
            default => null,
        };

        return $names === null || !is_array($body['obj'] ?? null) ? null
            : self::joined(values: array_map(static fn (string $name): mixed => Arr::get($body['obj'], $name), $names));
    }

    /** @return array<string, mixed> the body as it came, before this application trimmed anything in it */
    public static function bodyOf(Request $message): array
    {
        $body = json_decode($message->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /** @param list<mixed> $values */
    private static function joined(array $values): ?string
    {
        $text = '';

        foreach ($values as $value) {
            if (is_array($value)) {
                return null;
            }
            $text .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return $text;
    }
}
