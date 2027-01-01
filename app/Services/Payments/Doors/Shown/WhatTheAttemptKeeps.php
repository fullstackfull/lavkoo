<?php

namespace App\Services\Payments\Doors\Shown;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use LogicException;

/** What was given to the customer, read from what the connector asked to have kept with the attempt. It knows of no other form of the same payment. */
final class WhatTheAttemptKeeps implements ShowsWhatToPayWith
{
    private const KEPT_AS = 'shown_';

    /** @return array<string, string|null> for {@see \App\Services\Payments\Engine\Data\ProviderAnswer::keeping()} */
    public static function toKeep(ShownToPay $shown): array
    {
        return collect(get_object_vars($shown))->mapWithKeys(static fn (?string $value, string $name): array => [self::KEPT_AS . $name => $value])->all();
    }

    public function shownOf(Attempt $attempt): ?ShownToPay
    {
        $kept = static fn (string $name): ?string => blank($attempt->kept[self::KEPT_AS . $name] ?? null) ? null : (string) $attempt->kept[self::KEPT_AS . $name];

        return $kept('as') === null ? null : new ShownToPay(as: $kept('as'), text: $kept('text'), endsAt: $kept('endsAt'), programme: $kept('programme'));
    }

    public function otherFormsOf(Attempt $attempt): array
    {
        return [];
    }

    public function giveInstead(Attempt $attempt, string $as, ?string $address): Attempt
    {
        throw new LogicException('No other form of this payment is known.');
    }
}
