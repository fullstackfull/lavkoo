<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Models\OdooDocument;
use App\Models\Setting;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Payments\Bnpl\BnplMode;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** The ways money comes in and goes out here, under the names a payment is written down with. Each has a journal of its own in Odoo. */
class WaysOfTheShop
{
    public const SELLER_PAYOUT = 'seller_payout';

    public const CREATOR_PAYOUT = 'creator_payout';

    /** Money only leaves this way, so there is one journal and none to come back from. */
    public const ONLY_OUT = ['bank_transfer', self::SELLER_PAYOUT, self::CREATOR_PAYOUT];

    private const AT_THE_TILL = ['cash', 'card'];

    public function __construct(private readonly BnplMode $payLater)
    {
    }

    /**
     * @param list<string> $named the ways a journal is set for already
     * @return array<string, string> the word for each way, by its name
     */
    public function of(?OdooScope $scope, array $named = []): array
    {
        $gateways = $this->gateways();
        $ways = array_unique([
            'cash_on_delivery', ...self::AT_THE_TILL, TakenMoneyReader::WALLET, ...array_keys($gateways), ...$this->waitingFor(scope: $scope), ...$named, ...self::ONLY_OUT,
        ]);

        return collect($ways)->mapWithKeys(static fn (string $way): array => [$way => self::word(way: $way) ?? $gateways[$way] ?? Str::headline($way)])->all();
    }

    /**
     * The ways that are open to customers now, or that a payment waits for. Whether a shop uses its tills or pays by hand is not known here.
     *
     * @return list<string>
     */
    public function inUse(OdooScope $scope): array
    {
        $open = array_filter(
            ['cash_on_delivery' => 'cash_on_delivery', TakenMoneyReader::WALLET => 'wallet_status'],
            static fn (string $setting): bool => self::isOn(setting: getWebConfig(name: $setting)),
        );

        return array_values(array_unique([...array_keys($open), ...array_keys($this->gateways()), ...$this->waitingFor(scope: $scope)]));
    }

    private static function isOn(mixed $setting): bool
    {
        return (int) (is_array($setting) ? $setting['status'] ?? 0 : $setting) === 1;
    }

    /** @return array<string, string> the title of each gateway that is switched on, by its name */
    private function gateways(): array
    {
        $settings = Schema::hasTable('addon_settings')
            ? Setting::query()->where(['settings_type' => 'payment_config', 'is_active' => 1])->orderBy('key_name')->pluck('additional_data', 'key_name')
            : collect();
        $gateways = $settings->map(static fn (mixed $more, string $gateway): string => (json_decode((string) $more, true)['gateway_title'] ?? '') ?: Str::headline($gateway))->all();
        foreach ($this->payLater->isOn() ? $this->payLater->gateways() : [] as $gateway) {
            $gateways[$gateway] ??= Str::headline($gateway);
        }

        return $gateways;
    }

    /** @return list<string> */
    private function waitingFor(?OdooScope $scope): array
    {
        if ($scope === null || !Schema::hasTable('odoo_documents')) {
            return [];
        }

        // The same reason is written for a journal of invoices or of bills, which is named by its setting.
        return OdooDocument::query()->where(['scope_id' => $scope->id, 'reason' => DocumentWaits::NO_JOURNAL])->whereNotNull('reason_about')
            ->distinct()->pluck('reason_about')->reject(static fn (string $about): bool => str_ends_with($about, '_journal') || !self::isAName(way: $about))->values()->all();
    }

    private static function isAName(string $way): bool
    {
        return preg_match('/^[a-z0-9_-]{1,60}$/i', $way) === 1;
    }

    private static function word(string $way): ?string
    {
        return match ($way) {
            'cash_on_delivery' => translate('odoo_way_cash_on_delivery'),
            'cash' => translate('odoo_way_cash_at_the_till'),
            'card' => translate('odoo_way_card_at_the_till'),
            TakenMoneyReader::WALLET => translate('odoo_way_wallet'),
            'bank_transfer' => translate('odoo_way_bank_transfer'),
            self::SELLER_PAYOUT => translate('odoo_way_seller_payout'),
            self::CREATOR_PAYOUT => translate('odoo_way_creator_payout'),
            default => null,
        };
    }
}
