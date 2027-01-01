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

    /** What the engine of payments is asked for it by. Each asking after a refusal adds its number. */
    public function prefix(): string
    {
        return "{$this->type}-{$this->id}-";
    }

    /** The decision an asking was made for, or null where it was made for none. */
    public static function askedAs(string $name): ?self
    {
        return preg_match('/^(' . self::BY_THE_DESK . '|' . self::ON_CANCELLATION . ')-(\d+)-\d+$/D', $name, $found) === 1 ? new self(type: $found[1], id: (int) $found[2]) : null;
    }

    public function is(string $type, int|string|null $id): bool
    {
        return $this->type === $type && $this->id === (int) $id;
    }
}
