<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Http\Controllers\Admin\MyFatoorah\SettingsController as MyFatoorahController;
use App\Http\Controllers\Admin\Order\OrderController;
use App\Http\Controllers\Admin\Order\PayLaterOrderController;
use App\Http\Controllers\Admin\Order\PayLaterPromiseController;
use App\Http\Controllers\Admin\Order\RefundController;
use App\Http\Controllers\Admin\Payment\OfflinePaymentMethodController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAttentionController;
use App\Http\Controllers\Admin\Settings\PagesController;
use App\Http\Controllers\Admin\Settings\StorageConnectionSettingsController;
use App\Http\Controllers\Admin\ThirdParty\GatewayAccountController;
use App\Http\Controllers\Admin\ThirdParty\PaymentMethodController;
use App\Http\Controllers\Admin\ZenderSettingController;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\RefundApproval;
use App\Services\Platform\PolicyRegistry;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Feature\MyFatoorah\AGatewayRefundWaitsForASecondPersonTest;
use Tests\Feature\Payments\Bnpl\ARefundOfAPromiseWaitsForASecondPersonTest;
use Tests\Feature\Refund\ACancellationThatRefundsWaitsForASecondPersonTest;
use Tests\Feature\Refund\ARefundOfTheDeskWaitsForASecondPersonTest;
use Tests\Feature\Refund\TheMoneyOfAnEditedOrderWaitsForASecondPersonTest;
use Tests\Feature\StaffScope\AStaffCountryGrantWaitsForASecondPersonTest;
use Tests\Feature\StaffScope\TheGatewayAccountsOfTheCompaniesTest;
use Tests\Feature\Storefront\StorefrontLegalPublisherTest;
use Tests\Support\ReadsRouteMiddleware;
use Tests\TestCase;

/**
 * l:333: "Payment account, settlement destination, legal policy publication, stock release, permission change, large refund and integration toggle
 * each need dual approval".
 *
 * How each of them waits is driven through its real address by the class named beside it. What is held here is that the list is whole: the seven are the
 * seven of the criterion, each has a policy of its own that ships off, and every address of the controllers that do them either asks a second person
 * or is written down with the reason it does not. An address added to one of them is red until somebody has decided which.
 */
class TheSevenActsThatNeedTwoPeopleTest extends TestCase
{
    use ReadsRouteMiddleware;

    private const CRITERION = 'Payment account, settlement destination, legal policy publication, stock release, permission change, large refund and integration toggle each need dual approval';

    /** @var array<string, array{policy: string, driven_by: list<class-string>}> in the words of the criterion */
    private const ACTS = [
        'payment account' => [
            'policy' => 'second_approver_for_credentials',
            'driven_by' => [ACredentialChangeWaitsForASecondPersonTest::class, EveryCredentialWriteOfThePanelAsksAgainTest::class, TheGatewayAccountsOfTheCompaniesTest::class],
        ],
        'settlement destination' => ['policy' => 'second_approver_for_settlement_destinations', 'driven_by' => [ATransferAccountChangeWaitsForASecondPersonTest::class]],
        'legal policy publication' => [
            'policy' => 'second_approver_for_legal_pages',
            'driven_by' => [APageOfPoliciesWaitsForASecondPersonTest::class, StorefrontLegalPublisherTest::class],
        ],
        'stock release' => [
            'policy' => 'second_approver_for_stock_releases',
            'driven_by' => [AnOrderLetThroughWaitsForASecondPersonTest::class, AShipmentSentByHandWaitsForASecondPersonTest::class],
        ],
        'permission change' => [
            'policy' => 'second_approver_for_role_changes',
            'driven_by' => [ARoleOrModuleChangeWaitsForASecondPersonTest::class, AStaffCountryGrantWaitsForASecondPersonTest::class],
        ],
        'large refund' => [
            'policy' => 'second_approver_refund_amount_sar',
            'driven_by' => [
                ARefundOfTheDeskWaitsForASecondPersonTest::class, ACancellationThatRefundsWaitsForASecondPersonTest::class, TheMoneyOfAnEditedOrderWaitsForASecondPersonTest::class,
                AGatewayRefundWaitsForASecondPersonTest::class, ARefundOfAPromiseWaitsForASecondPersonTest::class,
            ],
        ],
        'integration toggle' => ['policy' => 'second_approver_for_integration_switches', 'driven_by' => [AnIntegrationSwitchWaitsForASecondPersonTest::class]],
    ];

    private const ANOTHER_PERSON_IS_ASKED_BY = 'second_approver:';

    /** @var array<class-string, list<GuardedAction>> the controllers that do six of the seven, and for which of them each address may wait */
    private const DONE_BY = [
        GatewayAccountController::class => [GuardedAction::CredentialChange],
        PaymentMethodController::class => [GuardedAction::CredentialChange, GuardedAction::IntegrationSwitch],
        OfflinePaymentMethodController::class => [GuardedAction::SettlementDestination],
        PagesController::class => [GuardedAction::LegalPage],
        ProviderFulfillmentController::class => [GuardedAction::StockRelease],
        ChannelAttentionController::class => [GuardedAction::StockRelease],
        ChannelAccountController::class => [GuardedAction::CredentialChange, GuardedAction::IntegrationSwitch],
        ZenderSettingController::class => [GuardedAction::CredentialChange, GuardedAction::IntegrationSwitch],
        StorageConnectionSettingsController::class => [GuardedAction::CredentialChange, GuardedAction::IntegrationSwitch],
    ];

    /** @var array<string, string> the writes of those controllers that wait for nobody, and why */
    private const WAITS_FOR_NOBODY = [
        'admin/third-party/payment-method/currency-refusal' => 'refuses a payment a gateway cannot take in its currency, and names no account and no gateway',
        'admin/pages-and-media/delete-image' => 'takes the picture off a page and no word of it',
        'admin/fulfillment-providers/fulfillments/{id}/label' => 'fetches the label of a parcel the carrier already has',
        'admin/zender/test' => 'sends one message to a number typed for it',
    ];

    /** @var array<class-string, list<string>> the desks money is given back from, which ask by the amount and not by the address */
    private const REFUND_DESKS = [
        RefundController::class => ['whyTheRefundDeskWaits'],
        OrderController::class => ['whyTheAmountOfAnEditedOrderWaits', 'whyACancellationWaits'],
        PayLaterOrderController::class => [],
        PayLaterPromiseController::class => [],
        MyFatoorahController::class => [],
    ];

    public function test_the_seven_are_the_seven_of_the_criterion(): void
    {
        $acts = array_keys(self::ACTS);
        $last = array_pop($acts);

        $this->assertSame(self::CRITERION, ucfirst(implode(', ', $acts)) . " and {$last} each need dual approval");
        $this->assertStringContainsString('] ' . self::CRITERION, (string) file_get_contents(base_path('docs/gcc/tracker/axis-l-gcc-20-super-admin.md')));
    }

    /** @return array<string, array{0: string, 1: list<class-string>}> */
    public static function everyAct(): array
    {
        return array_map(static fn (array $act): array => [$act['policy'], $act['driven_by']], self::ACTS);
    }

    /** @param list<class-string> $drivenBy */
    #[DataProvider('everyAct')]
    public function test_each_has_a_policy_that_ships_off_and_tests_that_drive_it(string $policy, array $drivenBy): void
    {
        $settings = PolicyRegistry::GROUPS['second_approver']['policies'];

        $this->assertArrayHasKey($policy, $settings);
        $this->assertEmpty($settings[$policy]['default'], 'a shop that chose nothing is the shop it was');
        foreach ($drivenBy as $class) {
            $this->assertTrue(class_exists($class), $class);
        }
    }

    /** @return array<string, array{0: class-string, 1: list<GuardedAction>}> */
    public static function everyControllerThatDoesOne(): array
    {
        return array_combine(array_map(class_basename(...), array_keys(self::DONE_BY)), array_map(null, array_keys(self::DONE_BY), array_values(self::DONE_BY)));
    }

    /** @param list<GuardedAction> $actions */
    #[DataProvider('everyControllerThatDoesOne')]
    public function test_every_write_of_the_controllers_that_do_them_waits_or_says_why_not(string $controller, array $actions): void
    {
        $asked = [];

        foreach ($this->writesOf(controller: $controller) as $address => $middleware) {
            $asks = array_values(array_filter($middleware, static fn (string $one): bool => str_starts_with($one, self::ANOTHER_PERSON_IS_ASKED_BY)));

            if (isset(self::WAITS_FOR_NOBODY[$address])) {
                $this->assertSame([], $asks, "{$address} waits for a second person now, so it leaves the list of those that do not");

                continue;
            }

            $this->assertCount(1, $asks, "{$address} is one of the seven acts and asks no second person, or says here why not");
            $asked[] = GuardedAction::from(explode(',', substr($asks[0], strlen(self::ANOTHER_PERSON_IS_ASKED_BY)))[0]);
            $again = array_search($asks[0], $middleware, true) > array_search(true, array_map(static fn (string $one): bool => str_starts_with($one, 'admin_step_up'), $middleware), true);
            $this->assertTrue($again, "{$address} asks who is asking before it asks a second person");
        }

        foreach ($actions as $action) {
            $this->assertContains($action, $asked, "{$controller} has no address left that waits for {$action->value}");
        }
    }

    public function test_every_desk_that_gives_money_back_asks_by_the_amount(): void
    {
        foreach (self::REFUND_DESKS as $controller => $questions) {
            $source = (string) file_get_contents((string) (new ReflectionClass($controller))->getFileName());

            $this->assertStringContainsString(class_basename(RefundApproval::class), $source, $controller);
            foreach ($questions as $question) {
                $this->assertStringContainsString("->{$question}(", $source, "{$controller} no longer asks {$question}");
            }
        }
    }

    /** @return array<string, list<string>> by address, what stands before each write of the controller */
    private function writesOf(string $controller): array
    {
        $writes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->getControllerClass() === $controller && !in_array('GET', $route->methods(), true)) {
                $writes[$route->uri()] = array_values($this->declaredMiddleware(route: $route));
            }
        }

        return $writes;
    }
}
