<?php

namespace App\Services\Odoo\Channels;

use App\Enums\Odoo\MatchState;
use Locale;

/** How the pages of the settlements call a state and a country. */
final class InWords
{
    public static function state(MatchState $state): string
    {
        return translate('money_state_' . $state->value);
    }

    public static function toneOf(MatchState $state): string
    {
        return match ($state) {
            MatchState::Matched, MatchState::MatchedWithinRounding => 'success',
            MatchState::Differs, MatchState::Duplicate, MatchState::MissingHere, MatchState::MissingInOdoo => 'danger',
            MatchState::Partial, MatchState::AwaitingTransfer => 'warning',
            MatchState::NoEvidence, MatchState::NotApplicable => 'neutral',
        };
    }

    /** A column is called by the kind of its amounts, where it holds amounts of one kind. */
    public static function column(string $field): string
    {
        return match ($field) {
            'held' => translate('held_back'),
            'collected' => MovementKind::CashCollected->inWords(),
            default => MovementKind::tryFrom($field)?->inWords() ?? translate('money_column_' . $field),
        };
    }

    public static function country(string $code): string
    {
        return $code === '' ? '' : (Locale::getDisplayRegion('-' . $code, getLanguageCode(country_code: getDefaultLanguage())) ?: $code);
    }
}
