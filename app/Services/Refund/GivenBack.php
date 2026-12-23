<?php

namespace App\Services\Refund;

/**
 * One time money of an order was given back, named by what gave it: a refund request, the edit whose return it was, or the order's cancellation.
 *
 * It is the name `order_payment_returns` records it under once, and the one its own share is left out of the sums by when that share is worked
 * out.
 */
final readonly class GivenBack
{
    public const BY_THE_DESK = 'refund';

    public const ON_AN_EDIT = 'order_edit';

    public const ON_CANCELLATION = 'cancellation';

    private function __construct(public string $type, public int $id)
    {
    }

    public static function byTheDesk(int|string $refundRequestId): self
    {
        return new self(type: self::BY_THE_DESK, id: (int) $refundRequestId);
    }

    public static function onAnEdit(int|string $editHistoryId): self
    {
        return new self(type: self::ON_AN_EDIT, id: (int) $editHistoryId);
    }

    public static function onCancellation(int|string $orderId): self
    {
        return new self(type: self::ON_CANCELLATION, id: (int) $orderId);
    }

    public function is(string $type, int|string|null $id): bool
    {
        return $this->type === $type && $this->id === (int) $id;
    }
}
