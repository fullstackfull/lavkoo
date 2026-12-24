<?php

namespace Tests\Feature\Customer;

use App\Http\Controllers\Admin\Customer\CustomerController;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCustomerPanelWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The four admin customer screens that take a date range, each driven for the range it offers.
 *
 * `Admin\Customer\CustomerController` reads three ranges -- `order_date`, `customer_joining_date` and `subscription_date` -- through one
 * private `getDateRangeInMDY()`, and six call sites then turn its two strings into Carbon by hand. Until this test nothing drove any of
 * them for their dates: `NewsletterMarketTest` drives `getSubscriberListView` for the MARKET, and no world in `tests/Support` held both
 * `users` and the `orders` the customer list reaches through `whereHas`. {@see BuildsCustomerPanelWorld} is that world.
 *
 * What is pinned here is the behaviour as it stands, so the collapse onto `App\Utils\DateRangeFilter` can be shown to change none of it:
 *
 *   - a LIST shows exactly the rows inside the range and refuses an unreadable one with the `Invalid_date_range_format` toast, because the
 *     operator is standing in front of it;
 *   - an EXPORT has nowhere to say it -- `exportList(): BinaryFileResponse` -- so an unreadable range exports UNFILTERED, which is what the
 *     comment at the `implode` says and what every other filter on these screens does with a value nobody can spell.
 *
 * The exports are read through `Excel::fake()` and the export's own `view()`, whose `getData()` carries the very collection the controller
 * handed it. Reading the data rather than rendering the sheet is deliberate: what is in question is which rows the filter reached, and a
 * rendered sheet would drag in a Blade view, its images and its styles to answer it.
 *
 * Storefronts are left OFF, as they ship: `NewsletterMarkets::applies()` is then false, so the market chooser, the bind and the scope are
 * each a no-op and the subscriber list is the whole list. The market half is `NewsletterMarketTest`'s.
 */
class ACustomerPanelDateFilterReachesExactlyTheRowsItNamesTest extends TestCase
{
    use BuildsCustomerPanelWorld;
    use RestoresLanguageFiles;

    /** The range every screen here is asked for, in the `m/d/Y - m/d/Y` the pickers send and `checkDateFormatInMDY` accepts. */
    private const THE_RANGE = '01/15/2026 - 01/31/2026';

    private const INSIDE_THE_RANGE = '2026-01-20';

    private const BEFORE_THE_RANGE = '2026-01-05';

    /** One token with no ` - ` in it: the value that threw at the `[0]` parse. */
    private const NOT_A_RANGE = '1';

    /** One valid day where two were wanted: the value that threw at the `[1]` parse. */
    private const ONE_DAY_NOT_TWO = '01/15/2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCustomerPanelWorld();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function panel(): CustomerController
    {
        return app(CustomerController::class);
    }

    /** @return list<array{type: string, message: string}> */
    private function toasts(): array
    {
        return array_map(
            static fn (array $message): array => ['type' => $message['type'], 'message' => $message['message']],
            session('laravel-toaster-magic::messages', []),
        );
    }

    private function listOf(array $query): mixed
    {
        return $this->panel()->index(Request::create('/admin/customer/list', 'GET', $query));
    }

    private function subscribersOf(array $query): mixed
    {
        return $this->panel()->getSubscriberListView(Request::create('/admin/customer/subscriber-list', 'GET', $query));
    }

    /** @return list<string> the e-mail of every customer the export was handed. */
    private function exportedCustomers(array $query): array
    {
        Excel::fake();

        $this->panel()->exportList(Request::create('/admin/customer/export', 'GET', $query));

        $emails = [];
        Excel::assertDownloaded('Customers.xlsx', static function ($export) use (&$emails): bool {
            $emails = $export->view()->getData()['data']['customers']->pluck('email')->all();

            return true;
        });

        return $emails;
    }

    private function customerWhoJoinedOn(string $day): User
    {
        return $this->makeCustomer(['created_at' => $day . ' 12:00:00', 'updated_at' => $day . ' 12:00:00']);
    }

    public function test_the_customer_list_shows_the_customers_who_ordered_inside_the_range(): void
    {
        $ordered = $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);
        $orderedTooEarly = $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);
        $this->makeOrderFor($ordered, self::INSIDE_THE_RANGE);
        $this->makeOrderFor($orderedTooEarly, self::BEFORE_THE_RANGE);

        $customers = $this->listOf(['order_date' => self::THE_RANGE])->getData()['customers'];

        $this->assertSame([], $this->toasts(), 'a range in the format the check asks for is not an invalid range');
        $this->assertSame([$ordered->email], $customers->pluck('email')->all());
    }

    public function test_the_customer_list_shows_the_customers_who_joined_inside_the_range(): void
    {
        $joined = $this->customerWhoJoinedOn(self::INSIDE_THE_RANGE);
        $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);

        $customers = $this->listOf(['customer_joining_date' => self::THE_RANGE])->getData()['customers'];

        $this->assertSame([], $this->toasts());
        $this->assertSame([$joined->email], $customers->pluck('email')->all());
    }

    public static function unreadableRanges(): array
    {
        return ['one token' => [self::NOT_A_RANGE], 'one day of two' => [self::ONE_DAY_NOT_TWO]];
    }

    #[DataProvider('unreadableRanges')]
    public function test_the_customer_list_refuses_an_order_range_it_cannot_read(string $value): void
    {
        $this->customerWhoJoinedOn(self::INSIDE_THE_RANGE);

        $response = $this->listOf(['order_date' => $value]);

        $this->assertTrue($response->isRedirect(), 'the list bounces back rather than rendering a filter it could not read');
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }

    #[DataProvider('unreadableRanges')]
    public function test_the_customer_list_refuses_a_joining_range_it_cannot_read(string $value): void
    {
        $this->customerWhoJoinedOn(self::INSIDE_THE_RANGE);

        $response = $this->listOf(['customer_joining_date' => $value]);

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }

    public function test_the_customer_export_carries_the_customers_who_ordered_inside_the_range(): void
    {
        $ordered = $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);
        $orderedTooEarly = $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);
        $this->makeOrderFor($ordered, self::INSIDE_THE_RANGE);
        $this->makeOrderFor($orderedTooEarly, self::BEFORE_THE_RANGE);

        $this->assertSame([$ordered->email], $this->exportedCustomers(['order_date' => self::THE_RANGE]));
    }

    /**
     * An export has nowhere to put a refusal, so it exports every customer rather than failing -- both customers, including the one the
     * range would have excluded had it been readable.
     *
     */
    #[DataProvider('unreadableRanges')]
    public function test_the_customer_export_carries_every_customer_when_the_range_cannot_be_read(string $value): void
    {
        $first = $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);
        $second = $this->customerWhoJoinedOn(self::BEFORE_THE_RANGE);
        $this->makeOrderFor($first, self::INSIDE_THE_RANGE);
        $this->makeOrderFor($second, self::BEFORE_THE_RANGE);

        $this->assertSame([$first->email, $second->email], $this->exportedCustomers(['order_date' => $value]));
    }

    public function test_the_subscriber_list_shows_the_addresses_subscribed_inside_the_range(): void
    {
        $this->makeSubscriber(self::INSIDE_THE_RANGE, 'inside@example.test');
        $this->makeSubscriber(self::BEFORE_THE_RANGE, 'before@example.test');

        $subscribers = $this->subscribersOf(['subscription_date' => self::THE_RANGE])->getData()['subscriberList'];

        $this->assertSame([], $this->toasts());
        $this->assertSame(['inside@example.test'], $subscribers->pluck('email')->all());
    }

    #[DataProvider('unreadableRanges')]
    public function test_the_subscriber_list_refuses_a_range_it_cannot_read(string $value): void
    {
        $this->makeSubscriber(self::INSIDE_THE_RANGE, 'inside@example.test');

        $response = $this->subscribersOf(['subscription_date' => $value]);

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }

    public function test_the_subscriber_export_carries_the_addresses_subscribed_inside_the_range(): void
    {
        $this->makeSubscriber(self::INSIDE_THE_RANGE, 'inside@example.test');
        $this->makeSubscriber(self::BEFORE_THE_RANGE, 'before@example.test');

        Excel::fake();

        $this->panel()->exportSubscribersList(
            Request::create('/admin/customer/subscriber-export', 'GET', ['subscription_date' => self::THE_RANGE]),
        );

        $emails = [];
        Excel::assertDownloaded('Subscriber-list.xlsx', static function ($export) use (&$emails): bool {
            $emails = $export->view()->getData()['data']['subscription']->pluck('email')->all();

            return true;
        });

        $this->assertSame(['inside@example.test'], $emails);
    }
}
