<?php

namespace Tests\Support;

use App\Http\Controllers\Admin\Employee\CustomRoleController;
use App\Http\Controllers\Admin\Employee\EmployeeController;
use App\Http\Controllers\Admin\LongSheetController;
use App\Http\Controllers\Admin\Marketplace\ApprovalController;
use App\Http\Controllers\Admin\Marketplace\AuditLogController;
use App\Http\Controllers\Admin\Marketplace\ExchangeRateController;
use App\Http\Controllers\Admin\Marketplace\SettlementController;
use App\Http\Controllers\Admin\OperationalCosts\ContractController;
use App\Http\Controllers\Admin\OperationalCosts\CostEntryController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\Profiles\ProfileMemberController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountController;
use App\Http\Controllers\Admin\Shipping\ProductDestinationPermissionController;
use App\Http\Controllers\Admin\Settings\InhouseShopController;
use App\Http\Controllers\Admin\Settings\PhoneAccessController;
use App\Http\Controllers\Admin\Storefront\StorefrontLegalTextController;
use App\Http\Controllers\Admin\ThirdParty\PaymentMethodController;
use App\Http\Controllers\Admin\ThirdParty\SMSModuleController;
use App\Http\Controllers\Admin\Vendor\VendorController;

/**
 * Every controller of the admin panel that reads or writes the GOVERNANCE of the panel itself -- the employees, their roles, the countries
 * they work with, the audit trail and the credentials of the integrations -- and what a staff country scope does about it (GCC-14c).
 *
 * The third survey beside the products' and the orders', and it answers a different question. Those two ask which market a row of the SHOP
 * belongs to; this one asks who may change who may see it. The criterion it closes is that these screens were in NEITHER scan, so a screen
 * that hands an employee the power to widen their own reach could be added with nobody deciding so.
 *
 * `master_only`: the screen is behind `EnsureMasterAdmin`, so no restricted employee reaches it at all and a country scope has nothing to
 * narrow. That is a real answer and not an omission -- but it is only true while the middleware is there, so the guard asserts it on every
 * route of such a controller. `scoped`: a slice narrows it. `not_needed`: it holds no row that belongs to a market, or the rows it reads are
 * the asker's own. `out`: it still shows every market to a restricted employee; the slice or the open question that takes it is named.
 */
final class StaffGovernanceInventory
{
    public const MASTER_ONLY = 'master_only';

    public const SCOPED = 'scoped';

    public const NOT_NEEDED = 'not_needed';

    public const OUT = 'out';

    /** The slices and open questions that take what is still out. */
    public const SLICES = [
        'slice 6' => 'integrations and costs: sales channels, fulfilment providers and the operational costs',
        'owner' => 'the settings the whole installation shares, which the owner\'s switch gcc.staff.gateway_settings.scoped refuses to an employee of some countries: what belongs to a country is the gateway ACCOUNT of its company, on a screen of its own (docs/gcc/DECISIONS.md)',
    ];

    /** @var array<class-string, array{class: string, slice: string|null, reason: string}> */
    public const CONTROLLERS = [
        EmployeeController::class => [
            'class' => self::MASTER_ONLY, 'slice' => null,
            'reason' => 'Creating, listing, viewing, editing, exporting and switching off an employee, and giving one a role. The whole route group is behind EnsureMasterAdmin, so there is no such thing as a restricted employee managing staff, and the three questions a people manager would raise -- not reaching the master account, not creating an employee wider than oneself, not handing out a role one does not hold -- are answered by the gate rather than by a scope. AdminService::isOutOfReachOfStaffManagement and ::assignableRoleId guard the actions as well, so the master account and the master ROLE stay out of reach even of the first admin\'s own screens.',
        ],
        CustomRoleController::class => [
            'class' => self::MASTER_ONLY, 'slice' => null,
            'reason' => 'Creating, editing, exporting, switching off and deleting a role, which is what decides every other employee\'s modules. Behind EnsureMasterAdmin for the same reason, and the master role itself is refused by AdminService::assignableRoleId whoever asks.',
        ],
        AuditLogController::class => [
            'class' => self::SCOPED, 'slice' => null,
            'reason' => 'The audit centre. A restricted employee reads the lines that NAME one of their countries, and both reads of the screen are narrowed -- the listing and the module list of its filter, because the second would otherwise tell them which areas another market\'s actions came from. A line that names no market is nobody\'s: AuditLogger refuses to file a panel action as the default market\'s, so a reading that handed those lines to whoever holds the default market would invent the same fact at the other end.',
        ],
        ChannelAccountController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for the NAMES of the employees who approved each rung of an account\'s capability ladder and each extra scope, to print them beside the approvals (CapabilityLadder::adminNames). It reaches no employee\'s row as an employee: no role, no country, no switching off. The account screens themselves are scoped in slice 6 by the market the account sells in.',
        ],
        ApprovalController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for the NAMES of the employees who asked for the changes that wait (ApprovalInbox::namesOfTheAskers), to print them beside each request. It reaches no employee\'s row as an employee. Which requests a restricted employee is shown and may decide is judged for the request itself, by ApprovalAccess: a module of theirs and a country of theirs, and what belongs to the whole platform only by an administrator without a restriction. AnApprovalIsAnsweredByItsOwnModuleAndCountryTest drives both.',
        ],
        ExchangeRateController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for the NAMES of the employees who changed a rate, to print them beside the change. It reaches no employee\'s row as an employee: no role, no country, no switching off. The rates are the whole installation\'s and belong to no market.',
        ],
        SettlementController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for the NAME of the employee who approved a settlement, to print it on the statement. It reaches no employee\'s row as an employee. The settlements themselves are scoped by the shops and markets they are of.',
        ],
        ProductDestinationPermissionController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads an employee\'s ROLE to answer one question: may this employee record a regulatory clearance (RegulatedShippingGate::mayRecordClearance), with the role they hold in the country the product is sold from. The screen asks it of the SIGNED-IN employee, to decide whether to offer the control, and of the `recorded_by` of a stored clearance, to decide whether that clearance still counts -- narrowing either by the reader\'s countries would change whether a parcel may cross a border, not hide anything. The two actions themselves are scoped in slice 1 by the product they name (H1-03, H1-04).',
        ],
        ProfileController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The signed-in employee\'s OWN profile, read and written by the id of the account that asks. It reaches no other employee\'s row.',
        ],
        VendorController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for one thing only: to refuse a vendor registering under the master account\'s e-mail address (Admin::masterAdminUsesEmail). That answer must hold whatever countries the employee works with. The vendor screens themselves are scoped in slice 3 (StaffOrderInventory).',
        ],
        InhouseShopController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads admin 1 to build the in-house shop object (its created_at). It reaches no employee\'s row as an employee. The page itself is scoped in slice 4 (StaffPromotionRoutes).',
        ],
        StorefrontLegalTextController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for the NAMES of the employees who wrote and approved each legal text, so that the board can say who did (StorefrontLegalTextBoard). It reaches no employee\'s row as an employee: no role, no country, no switching off. The screen itself is one market\'s by its own path -- `{country}`, refused with a 404 unless it is a configured country -- and what an employee may write or approve on it is decided by StorefrontPermissionService, not by a scope.',
        ],
        ContractController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Names the employees who made the revisions of a contract, to print their names beside the revisions. Those employees are whoever they were: narrowing the NAMES by the reader\'s countries would blank out the history rather than hide anything. The contract rows themselves are out of slice 6 (the operational costs).',
        ],
        CostEntryController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Names the employee who approved a cost entry, for the same reason. The cost rows themselves are out of slice 6.',
        ],
        PaymentMethodController::class => [
            'class' => self::OUT, 'slice' => 'owner',
            'reason' => 'The credentials of every payment gateway, in one global settings row each (`live_values`). A restricted employee with the third-party setup module reads and writes every market\'s. What belongs to a country is the gateway ACCOUNT of its company (docs/gcc/DECISIONS.md), which has a screen of its own judged by the account\'s country and company; this screen is the global one, and nothing on it can be narrowed to a market. So it is REFUSED (D2-08): `App\\Services\\Staff\\StaffGatewayRoutes` gives every action of this screen the rule `unavailable` and `ScopeGatewaySettingsToStaffCountries` enforces it, behind `gcc.staff.gateway_settings.scoped`. The status here stays `out` because that switch ships OFF, so the screen a restricted employee reaches today is still every market\'s.',
        ],
        SMSModuleController::class => [
            'class' => self::OUT, 'slice' => 'owner',
            'reason' => 'The credentials of every SMS gateway, in the same global settings rows. Refused by the same registry behind the same switch, `gcc.staff.gateway_settings.scoped`, and out here for the same reason: the switch ships OFF.',
        ],
        PhoneAccessController::class => [
            'class' => self::MASTER_ONLY, 'slice' => null,
            'reason' => 'Who may manage the shop from the phone: the main administrator reads it, gives it, takes it back and enrols the second factor. The whole route group is behind EnsureMasterAdmin, so no restricted employee reaches it.',
        ],
        LongSheetController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the employee who asked for a long list, to ask before the file is handed over whether they may still open that list and still hold the countries it was written for (LongSheets). It reaches no other employee\'s row, and changes none.',
        ],
        ProfileMemberController::class => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'Reads the admins table for one thing only: an invitation to look after a page is not sent to the address of the master account (Admin::masterAdminUsesEmail). It gives nobody a role, a country or a permission of the panel. The people it lists are narrowed to the employee\'s countries by PeopleOfTheReader.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\ParcelsOfAnOrderController' => [
            'class' => self::OUT, 'slice' => 'slice 6',
            'reason' => 'The parcels of one order and the choice of their carrier, by the order. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Fulfillment\WhoShips\RulesController' => [
            'class' => self::OUT, 'slice' => 'slice 6',
            'reason' => 'The rules that choose a carrier, each of one market, with who changed them. Every action has a rule in StaffIntegrationRoutes.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The expenses of a market, with their papers and files. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\Expenses\ExpenseSettingsController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'The kinds, the rules and the budgets of the expenses of a market. ExpenseAccess gives every query the companies the employee may see, and another one answers 404.',
        ],
        'App\Http\Controllers\Admin\Odoo\MatchingEventController' => [
            'class' => self::NOT_NEEDED, 'slice' => null,
            'reason' => 'One event compared with Odoo, of one company. NarrowOdooMatchingToStaff lets only the companies of the employee through (MatchingScopes).',
        ],
        'App\Http\Controllers\Admin\Odoo\Purchases\AgreementController' => [
            'class' => self::OUT, 'slice' => 'slice 6',
            'reason' => 'What a supplier and we agreed on, by company, with who approved it. Every action has a rule in StaffCostRoutes.',
        ],
    ];

    /** @return array<string, int> how many controllers there are of each status */
    public static function countsByStatus(): array
    {
        $counts = [self::MASTER_ONLY => 0, self::SCOPED => 0, self::NOT_NEEDED => 0, self::OUT => 0];
        foreach (self::CONTROLLERS as $entry) {
            $counts[$entry['class']]++;
        }

        return $counts;
    }
}
