<?php

namespace App\Services\Staff;

use App\Http\Controllers\Admin\Notification\PushNotificationSettingsController;
use App\Http\Controllers\Admin\Payment\OfflinePaymentMethodController;
use App\Http\Controllers\Admin\Settings\FirebaseOTPVerificationController;
use App\Http\Controllers\Admin\Settings\StorageConnectionSettingsController;
use App\Http\Controllers\Admin\ThirdParty\GatewayAccountController;
use App\Http\Controllers\Admin\ThirdParty\GoogleMapAPIController;
use App\Http\Controllers\Admin\ThirdParty\MailController;
use App\Http\Controllers\Admin\ThirdParty\MetaAppIntegrationController;
use App\Http\Controllers\Admin\ThirdParty\PaymentMethodController;
use App\Http\Controllers\Admin\ThirdParty\SMSModuleController;
use App\Http\Controllers\Admin\ThirdParty\SocialLoginSettingsController;
use App\Http\Controllers\Admin\ZenderSettingController;
use App\Http\Controllers\Payment_Methods\MtnCashPaymentController;
use Modules\AI\app\Http\Controllers\Admin\AISettingController;

/**
 * The payment-gateway SETTINGS screens and the other screens that hold the installation's one set of credentials with a provider, and what an
 * employee scoped to one country may do on them (D2-08).
 *
 * The gap in one line: these screens held `module:3rd_party_setup` and nothing else, so an employee given one market and that module could
 * read and rewrite the credentials every market takes card payments with. `Tests\Support\StaffGovernanceInventory` has recorded
 * `PaymentMethodController` as still out since the governance survey; this is the mechanism that takes it, behind a switch.
 *
 * **Why the answer for a restricted employee is the whole screen rather than a subset of its rows.** A gateway's configuration is ONE row of
 * `addon_settings` for the whole installation -- its secret key, its integration id, its HMAC, its live-or-test mode -- and the per-company
 * accounts of `payment_gateway_accounts` do not replace it: `gcc.storefronts.payment_accounts.enabled` ships off, the table ships empty,
 * only `paymob_accept` may be configured per company at all, and a market with no account of its own reads that platform row. So a write
 * here is not an act of one market: it is a write to every market's merchant account at once, including the five an employee of Kuwait was
 * never given, and its gentlest form -- pointing a gateway at the sandbox, or switching it off -- stops the shop taking money in countries
 * that employee has no standing in. A READ is no better: a form that is filled in shows which accounts every market is paid through.
 *
 * `unavailable` is therefore the honest scope, and it is not a new idea: {@see StaffIntegrationRoutes} already gives a restricted employee
 * that same answer for the MyFatoorah settings screen -- the same kind of credential screen, decided in slice 6 -- and
 * {@see StaffOrderRoutes} gives it for a hand-made wallet credit. The SMS providers, the WhatsApp gateway, the mail server, Firebase, the
 * social sign-in, the storage, the map key, the AI provider and the Meta app are here for the same reason: each is one row for the installation.
 *
 * **A gateway account belongs to its country's company** (DECISIONS.md: a separate selling company per country, with its own gateway
 * accounts), so the screen of those accounts is the one screen here that is NARROWED rather than refused. {@see GatewayAccountController}
 * lists the accounts of the employee's countries, opens one only for a country they hold, and judges an account by its country and by the
 * company it is filed under ({@see StaffCompanyScope}).
 *
 * Every action of a covered screen has a rule, and a route without one is REFUSED to a restricted employee rather than let through, so a new
 * action on one of these screens is unreachable to a restricted employee until somebody decides what it reads. The alternative is a new
 * credential screen that is open by default. What a rule can say:
 *
 *   none            the action reads and writes nothing that belongs to a market
 *   unavailable     it reads or writes the installation's one configuration of a provider, which is every market's
 *   own_accounts    it lists gateway accounts, and the list holds only the employee's
 *   posted_country  it opens a gateway account for the country the form names
 *   named_account   it changes the gateway account the address names
 *
 * **The switch ships OFF** (`gcc.staff.gateway_settings.scoped`). While it is off every rule of {@see RULES} is `none`, which is these
 * screens exactly as they are today: the module permission is the whole gate and no extra query is made. {@see STANDING_RULES} does not wait
 * for it. The account screen is new, so there is nothing it was before the switch that it should go on being; and `UpdateCurrencyRefusal`
 * had no rule, which is a refusal whatever the switch says, so naming it `unavailable` for good is what keeps its answer.
 *
 * The MyFatoorah screen is deliberately absent, because slice 6 already covers it and two middlewares on one route would be two places with
 * one rule between them. `MtnCashPaymentController`'s customer-facing and point-of-sale actions are absent for a different reason: they are not
 * settings, they are somebody paying, and the middleware is registered on the five administrative actions alone.
 */
final class StaffGatewayRoutes
{
    /** The rule of an action that reads nothing belonging to a market. */
    public const NONE = 'none';

    /** The rule of an action that reads or writes the installation's one configuration of a gateway, or of another provider. */
    public const UNAVAILABLE = 'unavailable';

    /** The rule of the list of the companies' gateway accounts, which holds only the accounts of the employee's countries and companies. */
    public const OWN_ACCOUNTS = 'own_accounts';

    /** The rule of opening a gateway account: the country the form names has to be one of the employee's. */
    public const POSTED_COUNTRY = 'posted_country';

    /** The rule of changing a gateway account: the country of the named account, and the company it is filed under, have to be the employee's. */
    public const NAMED_ACCOUNT = 'named_account';

    /** The switch that puts the gateway settings screens inside the employee's country scope (D2-08). Off as it ships. */
    public const SWITCH = 'gcc.staff.gateway_settings.scoped';

    /**
     * Every action of every covered screen, with the rule it takes while {@see SWITCH} is on.
     *
     * The offline payment methods are here beside the gateways because what they hold is the same kind of fact: the bank account, the wallet
     * number or the branch a customer is told to pay into, with no market column of its own. Changing one changes where every market's
     * customers send their money.
     *
     * @var array<class-string, array<string, string>>
     */
    private const RULES = [
        PaymentMethodController::class => [
            'index' => self::UNAVAILABLE,
            'UpdatePaymentConfig' => self::UNAVAILABLE,
            'UpdateStatus' => self::UNAVAILABLE,
        ],
        OfflinePaymentMethodController::class => [
            'index' => self::UNAVAILABLE,
            'getAddView' => self::UNAVAILABLE,
            'add' => self::UNAVAILABLE,
            'getUpdateView' => self::UNAVAILABLE,
            'update' => self::UNAVAILABLE,
            'updateStatus' => self::UNAVAILABLE,
            'delete' => self::UNAVAILABLE,
        ],
        MtnCashPaymentController::class => [
            'generateKeys' => self::UNAVAILABLE,
            'activationPrecheck' => self::UNAVAILABLE,
            'activate' => self::UNAVAILABLE,
            'authTest' => self::UNAVAILABLE,
            'importOriginalKeys' => self::UNAVAILABLE,
        ],
        // The one account the platform sends its messages through, by each of its roads. A market's own mail account has a screen of its own,
        // which asks the employee's countries itself (NotificationAccountBoard, NotificationAccountWriter).
        SMSModuleController::class => [
            'index' => self::UNAVAILABLE,
            'update' => self::UNAVAILABLE,
            'sendSMS' => self::UNAVAILABLE,
        ],
        ZenderSettingController::class => [
            'show' => self::UNAVAILABLE,
            'update' => self::UNAVAILABLE,
            'test' => self::UNAVAILABLE,
            'toggleStatus' => self::UNAVAILABLE,
        ],
        MailController::class => [
            'index' => self::UNAVAILABLE,
            'update' => self::UNAVAILABLE,
            'updateSendGrid' => self::UNAVAILABLE,
            'send' => self::UNAVAILABLE,
        ],
        PushNotificationSettingsController::class => [
            'getFirebaseConfigurationView' => self::UNAVAILABLE,
            'getFirebaseConfigurationUpdate' => self::UNAVAILABLE,
        ],
        FirebaseOTPVerificationController::class => [
            'index' => self::UNAVAILABLE,
            'updateAuthentication' => self::UNAVAILABLE,
            'getConfigValidation' => self::UNAVAILABLE,
        ],
        SocialLoginSettingsController::class => [
            'index' => self::UNAVAILABLE,
            'update' => self::UNAVAILABLE,
            'updateAppleLogin' => self::UNAVAILABLE,
        ],
        StorageConnectionSettingsController::class => [
            'index' => self::UNAVAILABLE,
            'updateStorageType' => self::UNAVAILABLE,
            'updateS3Credential' => self::UNAVAILABLE,
        ],
        GoogleMapAPIController::class => [
            'index' => self::UNAVAILABLE,
            'update' => self::UNAVAILABLE,
        ],
        AISettingController::class => [
            'index' => self::UNAVAILABLE,
            'store' => self::UNAVAILABLE,
            'getVendorUsagesLimitView' => self::UNAVAILABLE,
            'updateVendorUsagesLimit' => self::UNAVAILABLE,
            'getCustomerUsagesLimitView' => self::UNAVAILABLE,
            'updateCustomerUsagesLimit' => self::UNAVAILABLE,
        ],
        MetaAppIntegrationController::class => [
            'index' => self::UNAVAILABLE,
            'store' => self::UNAVAILABLE,
        ],
    ];

    /**
     * The rules that hold whatever {@see SWITCH} says.
     *
     * @var array<class-string, array<string, string>>
     */
    private const STANDING_RULES = [
        GatewayAccountController::class => [
            'index' => self::OWN_ACCOUNTS,
            'store' => self::POSTED_COUNTRY,
            'update' => self::NAMED_ACCOUNT,
            'updateStatus' => self::NAMED_ACCOUNT,
            'updateAgreement' => self::NAMED_ACCOUNT,
        ],
        PaymentMethodController::class => [
            'UpdateCurrencyRefusal' => self::UNAVAILABLE,
        ],
    ];

    /** @return list<class-string> the screens whose actions a staff country scope covers */
    public static function controllers(): array
    {
        return array_keys(self::RULES + self::STANDING_RULES);
    }

    /** Whether the gateway settings screens are inside the employee's country scope (D2-08). Off as it ships. */
    public static function areScoped(): bool
    {
        return filter_var(config(self::SWITCH, false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The rule of every action of a covered screen, by the name of the action.
     *
     * While the switch is off every rule that waits for it is `none`, so these screens are what they are today and anything that reads this
     * registry reads the same answer the platform gave before the registry existed.
     *
     * @return array<string, string>
     */
    public static function rulesOf(string $controller): array
    {
        $controller = ltrim($controller, '\\');
        $rules = self::RULES[$controller] ?? [];

        return (self::STANDING_RULES[$controller] ?? []) + (self::areScoped() ? $rules : array_map(static fn (): string => self::NONE, $rules));
    }

    public static function ruleOf(string $controller, string $method): ?string
    {
        return self::rulesOf(controller: $controller)[$method] ?? null;
    }

    public static function isKnown(string $rule): bool
    {
        return in_array($rule, [self::NONE, self::UNAVAILABLE, self::OWN_ACCOUNTS, self::POSTED_COUNTRY, self::NAMED_ACCOUNT], true);
    }
}
