<?php

namespace App\Services\Payments\Ziina;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\ProviderAnswer;

/**
 * A payment intent as Ziina describes it, whether it was read or came in a notification. The details of the card it may carry are never taken out of it.
 */
final readonly class ZiinaIntent
{
    private const STATES = [
        'requires_payment_instrument' => PaymentState::WAITING,
        'requires_user_action' => PaymentState::WAITING,
        'pending' => PaymentState::WAITING,
        'completed' => PaymentState::COLLECTED,
        'failed' => PaymentState::FAILED,
        'canceled' => PaymentState::CANCELLED,
    ];

    public const MORE_WAS_TAKEN = 'more_was_taken';

    /** States in which the customer still has something to do on the page. */
    private const ON_THE_PAGE = ['requires_payment_instrument', 'requires_user_action'];

    /** @param array<string, mixed> $body */
    public function __construct(private array $body)
    {
    }

    public function state(): PaymentState
    {
        return self::STATES[$this->text('status') ?? ''] ?? PaymentState::UNKNOWN;
    }

    public function id(): ?string
    {
        return $this->text('id');
    }

    public function units(): ?int
    {
        return self::whole($this->body['amount'] ?? null);
    }

    public function currency(): ?string
    {
        $currency = $this->text('currency_code');

        return $currency === null ? null : strtoupper($currency);
    }

    public function account(): ?string
    {
        return $this->text('account_id');
    }

    public function hasATip(): bool
    {
        return (self::whole($this->body['tip_amount'] ?? 0) ?? 1) !== 0;
    }

    public function answer(?PaymentState $instead = null, ?string $because = null): ProviderAnswer
    {
        return new ProviderAnswer(
            state: $instead ?? $this->state(),
            reference: $this->id(),
            units: $this->units(),
            currency: $this->currency(),
            externalMerchant: $this->account(),
            ourReference: ZiinaAddresses::attemptOf(address: $this->text('success_url')),
            redirectTo: $instead === null && in_array($this->text('status'), self::ON_THE_PAGE, true) ? $this->page() : null,
            said: $because ?? $this->text('status'),
            keep: $this->worthKeeping(),
        );
    }

    /** Money that is not as it was asked for, in Ziina's own figures. Where only a tip came on top it is counted in, so that the figure says so. */
    public function moneyThatDisagrees(string $because): ProviderAnswer
    {
        $answer = $this->answer(because: $because);
        $tip = self::whole($this->body['tip_amount'] ?? 0);

        return $because !== self::MORE_WAS_TAKEN ? $answer : new ProviderAnswer(...[
            ...get_object_vars($answer),
            'units' => $answer->units === null || $tip === null ? null : $answer->units + $tip,
        ]);
    }

    public function page(): ?string
    {
        $page = $this->text('redirect_url');

        return $page !== null && ZiinaAddresses::isTheirs(address: $page) ? $page : null;
    }

    /**
     * What a settlement is matched with later. Ziina does not say in which currency `fee_amount` is counted, so that stays unsaid, and no rate is worked out.
     *
     * @return array<string, scalar>
     */
    private function worthKeeping(): array
    {
        $settled = is_array($this->body['settled'] ?? null) ? $this->body['settled'] : [];
        $error = is_array($this->body['latest_error'] ?? null) ? $this->body['latest_error'] : [];

        return array_filter([
            'account_id' => $this->account(),
            'operation_id' => $this->text('operation_id'),
            'status' => $this->text('status'),
            'page' => $this->page(),
            'tip_units' => self::whole($this->body['tip_amount'] ?? null),
            'vat_units' => self::whole($this->body['vat_amount'] ?? null),
            'fee_units' => self::whole($this->body['fee_amount'] ?? null),
            'settled_units' => self::whole($settled['amount'] ?? null),
            'settled_currency' => is_string($settled['currency_code'] ?? null) ? strtoupper($settled['currency_code']) : null,
            'error_code' => is_scalar($error['code'] ?? null) ? substr((string) $error['code'], 0, 40) : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function text(string $name): ?string
    {
        $value = $this->body[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** A count of coins, or null for anything that is not a whole number. */
    private static function whole(mixed $value): ?int
    {
        return match (true) {
            is_int($value) => $value,
            is_float($value) && floor($value) === $value && abs($value) < 2 ** 53 => (int) $value,
            default => null,
        };
    }
}
