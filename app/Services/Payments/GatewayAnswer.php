<?php

namespace App\Services\Payments;

use Closure;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * What a gateway said, as fields: the answer to a call of the server's, or a return the gateway signed (D2-11).
 *
 * Another company's server wrote it, and on a bad day that is an error page, an empty body, a list where a word belongs, or no answer at all. All of
 * them read here as fields that are not there, so a malformed answer is an unknown outcome and never a server error on a payment the customer may have
 * made. What the fields MEAN is each gateway's own and stays in its controller.
 */
final readonly class GatewayAnswer
{
    /** @param array<array-key, mixed> $fields */
    private function __construct(private array $fields)
    {
    }

    /** @param mixed $decoded what was read out of an answer, in whatever shape it came */
    public static function of(mixed $decoded): self
    {
        return new self(fields: is_array($decoded) ? $decoded : []);
    }

    /**
     * What the gateway answers to this call, and nothing for a call it did not answer.
     *
     * @param string $gateway the key this shop stores the gateway's settings and payments under
     * @param Closure(PendingRequest): Response $call
     */
    public static function to(string $gateway, Closure $call): self
    {
        try {
            $response = $call(Http::acceptJson()
                ->connectTimeout((int) config('gcc.storefronts.payment_accounts.inquiry.connect_timeout', 10))
                ->timeout((int) config('gcc.storefronts.payment_accounts.inquiry.timeout', 30))
                // A redirect would send the shop's credentials on to wherever it points.
                ->withoutRedirecting());
        } catch (HttpClientException) {
            // A dropped connection, or an answer cut off in the middle, says nothing about whether the money moved.
            Log::warning('gateway.unreachable', ['gateway' => $gateway]);

            return self::of(decoded: null);
        }

        if (!$response->successful()) {
            Log::warning('gateway.refused_to_answer', ['gateway' => $gateway, 'status' => $response->status()]);

            return self::of(decoded: null);
        }

        return self::of(decoded: $response->json());
    }

    /**
     * The fields of a return exactly as the gateway sent them.
     *
     * A signature is over bytes, and this application trims every value it is sent and turns an empty one into null before a controller reads it. So
     * they are read from the request as it arrived, and from what is left of it only where PHP does not keep the original, as for a multipart form.
     * What is posted is read without what the address carries: that part is this shop's own, and no gateway signs it.
     */
    public static function sentIn(Request $request): self
    {
        $isPosted = $request->isMethod('POST');
        parse_str($isPosted ? $request->getContent() : (string) $request->server('QUERY_STRING'), $fields);

        return self::of(decoded: $fields !== [] ? $fields : ($isPosted ? $request->post() : $request->query()));
    }

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }

    /** One field as text, by its name or its dotted path; empty for a field that is not there or holds no single value. */
    public function text(string $field): string
    {
        $value = Arr::get($this->fields, $field);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * One field as an amount in plain decimals, whether the gateway wrote it as text or as a number; null for anything that is no amount.
     *
     * A number has been a float since it was decoded, and what PHP makes of one as text depends on the server's settings, so it is written out here.
     */
    public function amount(string $field): ?string
    {
        $value = Arr::get($this->fields, $field);
        $text = is_float($value) ? rtrim(rtrim(sprintf('%.6F', $value), '0'), '.') : $this->text($field);

        return preg_match('/^\d+(\.\d+)?$/D', $text) === 1 ? $text : null;
    }

    /**
     * Every entry of a field that holds a list, each to be read the way the whole is; none for a field that is not there or holds no list.
     *
     * @return list<self>
     */
    public function entries(string $field): array
    {
        $entries = Arr::get($this->fields, $field);

        return is_array($entries) ? array_values(array_map(self::of(...), $entries)) : [];
    }

    /**
     * Every field that holds a single value, untouched, for a signature to be computed over.
     *
     * @return array<string, string>
     */
    public function signedValues(): array
    {
        $values = array_filter($this->fields, static fn (mixed $value): bool => $value === null || is_scalar($value));

        return array_map(static fn (mixed $value): string => (string) $value, $values);
    }

    /**
     * PAID, by a gateway that writes the amount it took in whole units of the currency.
     *
     * An answer that says the money was taken and leaves out which transaction, how much or of what is not a confirmation of anything: unknown.
     *
     * @param string $reference the field of the gateway's own reference for the transaction
     * @param string $amount the field of the amount it took
     * @param string $currency the field of the currency it took it in
     * @param string $merchantReference the payment the gateway says it was for, empty when it names none of ours
     */
    public function paidInWholeUnits(string $reference, string $amount, string $currency, string $merchantReference): GatewayTransactionState
    {
        if ($this->text($reference) === '' || $this->text($currency) === '' || !is_numeric($this->text($amount))) {
            return GatewayTransactionState::unknown(reference: $this->text($reference), saysTaken: true);
        }

        return GatewayTransactionState::paid(
            reference: $this->text($reference),
            minorUnits: CurrencyMinorUnit::of(amount: $this->text($amount), currencyCode: $this->text($currency)),
            currency: $this->text($currency),
            merchantReference: $merchantReference,
        );
    }
}
