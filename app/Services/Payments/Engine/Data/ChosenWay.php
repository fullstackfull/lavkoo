<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentMethodKind;

/**
 * What the customer pays with inside one gateway. `programme` is the bank, the company that lends or the network of outlets by our own name for it, the
 * same whichever gateway carries it; what a gateway calls it stays in its connector. `plan` is the plan as the provider numbers it, good only at the
 * account that gave it out; on its way from the customer it carries the mark of {@see \App\Services\Payments\Engine\Routing\PlanMark}. `integration` is
 * the number of the account for this way, filled in by the server.
 */
final readonly class ChosenWay
{
    private const A_PROGRAMME = '/^[a-z0-9_]{1,64}$/';

    private const LONGEST_PLAN = 191;

    public function __construct(
        public PaymentMethodKind $kind,
        public ?string $programme = null,
        public ?string $plan = null,
        public ?string $integration = null,
    ) {
    }

    /** What a client may name: a way, a programme and a plan. Anything else it sends is not read. Null where what it sent is no way at all. */
    public static function named(mixed $said): ?self
    {
        $text = static fn (string $part): ?string => is_array($said) && is_scalar($said[$part] ?? null) && (string) $said[$part] !== '' ? (string) $said[$part] : null;
        $kind = PaymentMethodKind::tryFrom((string) $text('kind'));
        $programme = $text('programme');
        $plan = $text('plan');
        if ($kind === null || ($programme !== null && !self::isAProgramme($programme)) || strlen((string) $plan) > self::LONGEST_PLAN) {
            return null;
        }

        return new self(kind: $kind, programme: $programme, plan: $plan);
    }

    public static function isAProgramme(string $name): bool
    {
        return preg_match(self::A_PROGRAMME, $name) === 1;
    }

    /** `pay_later:valu`, or `instapay` where there is no programme. */
    public function name(): string
    {
        return self::nameOf(kind: $this->kind->value, programme: $this->programme);
    }

    public static function nameOf(string $kind, ?string $programme): string
    {
        return blank($programme) ? $kind : "$kind:$programme";
    }

    public function isTheSameAs(?self $other): bool
    {
        return $other !== null && $this->name() === $other->name() && $this->plan === $other->plan;
    }
}
