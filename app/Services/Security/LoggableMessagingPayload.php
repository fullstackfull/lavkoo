<?php

namespace App\Services\Security;

use App\Services\Fulfillment\Support\SecretRedactor;

/**
 * Builds the copy of a messaging-gateway payload that may be written to the application log (A2-05).
 *
 * A send to an SMS or WhatsApp gateway carries three things the log must not keep: the gateway credential, the message -- which is
 * the one-time code in words, so whoever reads the log can take the account the code was for -- and the destination number, which is
 * a customer's or a seller's telephone number beside the fact that their password was being reset.
 *
 * The log is still worth writing: it is the only record that a send was attempted at all. So the destination is MASKED rather than
 * dropped (last three digits, {@see SecretRedactor::maskPhone}), which is enough to match a support ticket to a send and not enough
 * to call anybody; the credential and the message are replaced outright, because no amount of either is useful in a log.
 *
 * Pure and DB-free, so every rule is unit-testable: {@see \Tests\Unit\Security\LoggableMessagingPayloadTest}. Call it at the log
 * site, never before the send -- the payload that goes to the gateway is the real one.
 */
final class LoggableMessagingPayload
{
    public const HIDDEN = '***HIDDEN***';

    /** Replaced outright: a credential, or the message that carries the code. */
    private const REPLACED = ['secret', 'token', 'api_key', 'apikey', 'password', 'message', 'text', 'body'];

    /** Masked to its last digits: the destination of the send. */
    private const MASKED = ['phone', 'recipient', 'mobile', 'whatsapp', 'to', 'number', 'msisdn'];

    /**
     * @param  array<string, mixed>  $payload  exactly what is about to be sent
     * @return array<string, mixed>  the same keys, with the credential and the message replaced and the destination masked
     */
    public static function of(array $payload): array
    {
        foreach ($payload as $key => $value) {
            $name = strtolower((string) $key);

            if (in_array($name, self::REPLACED, true)) {
                $payload[$key] = self::HIDDEN;

                continue;
            }

            if (in_array($name, self::MASKED, true) && is_scalar($value) && (string) $value !== '') {
                $payload[$key] = self::maskedDestination((string) $value);
            }
        }

        return $payload;
    }

    /**
     * The gateway's own answer, as a log may hold it.
     *
     * **Redacting the request half alone does not close the round trip.** A gateway is free to echo back what it was handed -- Zender's
     * send endpoints return the queued message -- and both senders write `$response->body()` to the log verbatim, so the text and the
     * destination can arrive in the log from the far side. Everything the caller just sent is taken out of the answer wherever it
     * appears, at any depth and under any key, and what the gateway says about itself (its status, its own identifiers, its error
     * text) is left alone, because that is what the call is logged for.
     *
     * @param  mixed  $body  the decoded answer, or its raw text when it did not decode
     * @param  string  $code  the one-time code on its own, for a gateway that echoes only that; ignored under four characters, where
     *                        removing every occurrence would take more of the answer than it leaves
     */
    public static function ofResponse(mixed $body, string $message, string $code, string $destination): mixed
    {
        $replacements = [];

        if ($message !== '') {
            $replacements[$message] = self::HIDDEN;
        }

        if (strlen($code) >= 4) {
            $replacements[$code] = self::HIDDEN;
        }

        if ($destination !== '') {
            $replacements[$destination] = self::maskedDestination($destination);
        }

        return $replacements === [] ? $body : self::replaceDeeply($body, $replacements);
    }

    /** @param  array<string, string>  $replacements */
    private static function replaceDeeply(mixed $value, array $replacements): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $nested) {
                $value[$key] = self::replaceDeeply($nested, $replacements);
            }

            return $value;
        }

        if (is_string($value)) {
            return str_replace(array_keys($replacements), array_values($replacements), $value);
        }

        if (is_int($value) || is_float($value)) {
            return $replacements[(string) $value] ?? $value;
        }

        return $value;
    }

    /** The destination as a log may hold it. Separate because two senders log the number outside a payload array. */
    public static function maskedDestination(string $phone): string
    {
        return SecretRedactor::maskPhone(phone: $phone);
    }
}
