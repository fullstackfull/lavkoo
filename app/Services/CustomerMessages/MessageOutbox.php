<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;
use App\Services\Marketing\MarketingSubject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Where a thing worth saying is put down the moment it happens. Nothing is sent here: `customer-messages:send` does that a minute later, so whoever moved the stock or
 * the order never waits for a mail server, and a move that is taken back leaves nothing.
 */
final class MessageOutbox
{
    public function __construct(private readonly MessageRules $rules)
    {
    }

    public function takes(MessageKind $kind): bool
    {
        return $this->rules->isOn(kind: $kind) && self::isReady();
    }

    public static function isReady(): bool
    {
        return once(static fn (): bool => Schema::hasTable('customer_messages'));
    }

    /**
     * @param string $about names the one thing this is about; the same thing is said to the same person once
     * @param string|null $email the address of a guest, who is known by nothing else; it is not kept
     * @param array<string, mixed> $facts
     *
     * @return bool whether it is new
     */
    public function put(
        MessageKind $kind,
        string $about,
        ?int $customerId,
        ?string $email = null,
        ?string $market = null,
        ?int $orderId = null,
        ?int $productId = null,
        ?int $subjectId = null,
        array $facts = [],
        ?Carbon $notBefore = null,
    ): bool {
        if (!$this->takes(kind: $kind) || (!$customerId && !$email)) {
            return false;
        }
        $recipient = $customerId ? MarketingSubject::forCustomer(customerId: $customerId) : MarketingSubject::forEmail(email: (string) $email);

        return CustomerMessage::query()->insertOrIgnore([
            'once' => hash('sha256', implode('|', [$kind->value, $recipient, $about])),
            'kind' => $kind->value,
            'customer_id' => $customerId ?: null,
            'recipient' => $recipient,
            'market' => $market ?: null,
            'order_id' => $orderId,
            'product_id' => $productId,
            'subject_id' => $subjectId,
            'facts' => $facts === [] ? null : json_encode($facts),
            'status' => CustomerMessage::WAITING,
            'not_before' => $notBefore,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
