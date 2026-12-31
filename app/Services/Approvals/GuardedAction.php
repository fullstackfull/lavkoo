<?php

namespace App\Services\Approvals;

/**
 * The critical actions of the panel for which the shop's policy may ask a second person (G-14).
 *
 * Each one is its own setting and each ships off, so a shop turns on the ones it has the staff for. The value is what a route names in
 * `second_approver:{value}` and what a form names in `<x-k.step-up action="...">`, so a route and its form cannot mean two different actions.
 */
enum GuardedAction: string
{
    case RoleChange = 'role_change';
    case StaffCountries = 'staff_countries';
    case CredentialChange = 'credential_change';
    case StoreSwitch = 'store_switch';
    case SettlementDestination = 'settlement_destination';
    case StockRelease = 'stock_release';
    case IntegrationSwitch = 'integration_switch';
    case LegalPage = 'legal_page';
    case CommissionRate = 'commission_rate';
    case Refund = 'refund';

    /** Lowering or switching off one of these settings: guarded by the setting it weakens, for as long as that setting is on. */
    case SecondApproverSetting = 'second_approver_setting';

    private const WORKFLOW_PREFIX = 'panel_';

    /** The name its requests are kept under in `approval_requests`, apart from the payouts that share the table. */
    public function workflow(): string
    {
        return self::WORKFLOW_PREFIX . $this->value;
    }

    /** The switch that asks a second person for it, or null where an amount or the setting being changed decides instead. */
    public function policy(): ?string
    {
        return match ($this) {
            self::RoleChange => 'second_approver_for_role_changes',
            self::StaffCountries => 'second_approver_for_staff_countries',
            self::CredentialChange => 'second_approver_for_credentials',
            self::StoreSwitch => 'second_approver_for_store_switches',
            self::SettlementDestination => 'second_approver_for_settlement_destinations',
            self::StockRelease => 'second_approver_for_stock_releases',
            self::IntegrationSwitch => 'second_approver_for_integration_switches',
            self::LegalPage => 'second_approver_for_legal_pages',
            self::CommissionRate => 'second_approver_for_commission_rates',
            self::Refund, self::SecondApproverSetting => null,
        };
    }

    public static function ofWorkflow(?string $workflow): ?self
    {
        return is_string($workflow) && str_starts_with($workflow, self::WORKFLOW_PREFIX)
            ? self::tryFrom(substr($workflow, strlen(self::WORKFLOW_PREFIX)))
            : null;
    }
}
