<?php

namespace App\Services\Payments\PayPlans\Data;

use App\Enums\Bnpl\LendingProgramme;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\NameOfAGateway;
use App\Services\Payments\Panel\WordsOfPaying;

/**
 * Whom a customer would owe: a company with a gateway of its own, or a company or a bank that other gateways carry. `key` is the name the engine gives it in a
 * list of the ways to pay, and the one these settings are written under.
 */
final readonly class WhoLends
{
    private function __construct(public string $key, public ?ChosenWay $way)
    {
    }

    public static function called(string $key): self
    {
        [$kind, $programme] = [...explode(':', $key, 2), null];
        $way = match (PaymentMethodKind::tryFrom($kind)) {
            PaymentMethodKind::PAY_LATER => blank($programme) ? null : new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: $programme),
            PaymentMethodKind::BANK_INSTALMENTS => new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, programme: blank($programme) ? null : $programme),
            default => null,
        };

        return new self(key: $key, way: $way);
    }

    public function isABank(): bool
    {
        return $this->way?->kind === PaymentMethodKind::BANK_INSTALMENTS;
    }

    /** One company is one, whether it has a gateway of its own or others carry it. */
    public function company(): string
    {
        return $this->way === null || $this->isABank() ? $this->key : (string) $this->way->programme;
    }

    public function name(): string
    {
        return match (true) {
            $this->way === null => NameOfAGateway::shown(key: $this->key),
            $this->way->programme === null => WordsOfPaying::way(value: $this->way->kind->value),
            // translate() begins every English text with a capital, and this name has none.
            $this->way->programme === LendingProgramme::VALU->value => lcfirst(WordsOfPaying::programme(value: $this->way->programme)),
            default => WordsOfPaying::programme(value: $this->way->programme),
        };
    }
}
