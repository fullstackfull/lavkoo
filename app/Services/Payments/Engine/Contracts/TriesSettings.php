<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;

/** The choice by settings that are not in force: a draft before it is published, or an earlier version. Writes nothing, holds nothing and calls nobody. */
interface TriesSettings
{
    /**
     * What {@see RoutesPayments::decide()} would answer if this document were in force. Rules, stops, mandates and what was moved are those of now, because
     * publishing changes none of them. An assignment that is not stored yet answers without a number.
     *
     * @param array<string, mixed> $document as {@see \App\Services\Payments\Engine\Settings\SettingsDocument} holds it
     */
    public function decideWith(array $document, PaymentContext $context): RoutingDecision;
}
