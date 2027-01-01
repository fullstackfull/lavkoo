<?php

namespace App\Exceptions;

use RuntimeException;

/** Somebody saved or published since this was opened. `since` says what changed meanwhile, so that nobody loses the work of another unseen. */
final class StalePaymentSettingsException extends RuntimeException
{
    /** @param list<array<string, mixed>> $since as {@see \App\Services\Payments\Engine\Settings\SettingsDifference::between()} answers */
    public function __construct(public readonly int $number, public readonly array $since)
    {
        parent::__construct(translate('the_payment_settings_changed_meanwhile_look_at_the_changes_and_save_again'));
    }
}
