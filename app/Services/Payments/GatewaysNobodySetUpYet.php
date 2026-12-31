<?php

namespace App\Services\Payments;

use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Gateways the shop can use and has never had a row for, so that the page of the payment gateways offers their form as well. Nothing is stored by showing one: its
 * row is made by the first save, switched off until the keys are there.
 */
final class GatewaysNobodySetUpYet
{
    /** What each asks for, in the order of its form. */
    private const ASKS = [
        'paymera' => ['terminal_id', 'username', 'token'],
        'mtn_cash' => ['serial', 'api_url', 'terminal_id', 'activation_code'],
    ];

    /**
     * @param Collection<int, Setting> $stored the gateways that have a row
     * @return Collection<int, Setting>
     */
    public function beside(Collection $stored): Collection
    {
        return collect(self::ASKS)->except($stored->pluck('key_name')->all())->map(self::blank(...))->values();
    }

    /** @param list<string> $asks */
    private static function blank(array $asks, string $gateway): Setting
    {
        $keys = ['gateway' => $gateway, 'mode' => 'test', 'status' => '0', ...array_fill_keys($asks, '')];

        return new Setting(['key_name' => $gateway, 'settings_type' => 'payment_config', 'live_values' => $keys, 'test_values' => $keys, 'mode' => 'test', 'is_active' => 0]);
    }
}
