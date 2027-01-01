<?php

namespace App\Services\Payments\Panel;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Contracts\PaymentSettings;

/** Whether this shop works with the new pages of the gateways. Off until somebody turns it on, and off means that the old pages are all there is. */
final class PaymentPanelSwitch
{
    public const SETTING = 'payment_gateways_panel';

    public function __construct(private readonly BusinessSettingRepositoryInterface $settings, private readonly AuditLogger $audit)
    {
    }

    public static function isOn(): bool
    {
        return (string) getWebConfig(name: self::SETTING) === '1';
    }

    /** The settings are written by another part of the program, which this installation may not have yet. */
    public static function isInstalled(): bool
    {
        return app()->bound(PaymentSettings::class) && app()->bound(MerchantAccounts::class) && app()->bound(PaymentConnectors::class) && app(PaymentSettings::class)->areThere();
    }

    public static function isReady(): bool
    {
        return self::isOn() && self::isInstalled();
    }

    /** The old pages lead to the new ones once these are on. Before that only somebody who may switch them on is told of them, and only where there is something to switch on. */
    public static function isShownInTheMenu(): bool
    {
        return self::isOn()
            ? PaymentPanelPermissionService::canOpenThePages()
            : self::isInstalled() && PaymentPanelPermissionService::can(permission: PaymentPanelPermissionService::ORDER_AND_SWITCH);
    }

    public function turn(bool $on): void
    {
        $was = self::isOn();
        $this->settings->updateOrInsert(type: self::SETTING, value: $on ? '1' : '0');
        $this->audit->record(action: 'payments.panel_switched', subject: ['type' => 'business_setting', 'id' => self::SETTING], before: ['on' => $was], after: ['on' => $on]);
    }
}
