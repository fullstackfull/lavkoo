<?php

namespace App\Services\Staff;

use App\Enums\GlobalConstant;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\DeveloperPortal\DeveloperPortalPermissionService;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Geography\GeographyPermissionService;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Theme\ThemePermissionService;

/**
 * Every module a role of the panel may hold: the boxes of the role form, which draws each of these lists as a section of its own.
 *
 * What the form takes back is held against this list, so a list the form gains is added here with it.
 */
final class EmployeeRoleModules
{
    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(
            GlobalConstant::EMPLOYEE_ROLE_MODULE_PERMISSION
            + MonitoringPermissionService::all()
            + StorefrontPermissionService::all()
            + StaffPermissionService::all()
            + ThemePermissionService::all()
            + AnalyticsPermissionService::all()
            + DeveloperPortalPermissionService::all()
            + GeographyPermissionService::all()
            + LogisticsRight::all()
            + PaymentPanelPermissionService::all()
        );
    }
}
