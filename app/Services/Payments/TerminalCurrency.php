<?php

namespace App\Services\Payments;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Which of a gateway's currencies the shop's own terminal takes, where the operator has recorded it (axis-d:811).
 *
 * Paymera is told a terminal and a figure and no currency, so the platform cannot learn this from Paymera and the operator says it on the settings screen.
 * It narrows the currencies the platform offers Paymera for, and it does so where that list is read, so that the currency a payment is stored in, the
 * refusal before a payment is made and the question asked before Paymera is all give one answer.
 */
class TerminalCurrency
{
    public const GATEWAY = 'paymera';

    public const SETTING = 'terminal_currency';

    /**
     * @param array<string, string> $currencies currency code => name
     * @return array<string, string> the recorded one of them, or all of them where nothing is recorded
     */
    public static function among(array $currencies, ?string $recorded): array
    {
        $recorded = strtoupper(trim((string) $recorded));

        return $recorded === '' ? $currencies : array_intersect_key($currencies, [$recorded => true]);
    }

    /**
     * What is recorded for the mode the gateway is in, or null.
     *
     * The list of currencies is also read where there is no shop to ask, and nothing is recorded there.
     */
    public function recorded(): ?string
    {
        if (!app()->bound('db') || !Schema::hasTable('addon_settings')) {
            return null;
        }

        $settings = Setting::where(['key_name' => self::GATEWAY, 'settings_type' => 'payment_config'])->first();

        return match ($settings?->mode) {
            'live' => $settings->live_values[self::SETTING] ?? null,
            'test' => $settings->test_values[self::SETTING] ?? null,
            default => null,
        };
    }
}
