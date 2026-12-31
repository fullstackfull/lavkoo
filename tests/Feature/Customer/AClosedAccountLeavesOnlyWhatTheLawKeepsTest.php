<?php

namespace Tests\Feature\Customer;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Privacy\CopyOfACustomersData;
use App\Services\Privacy\RecordsOfACustomer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** Closing an account takes away what the shop holds about the person, leaves the books, and touches nobody else's. */
class AClosedAccountLeavesOnlyWhatTheLawKeepsTest extends TestCase
{
    use OpensTheWholeShop;

    /** Tables with a column that looks like a customer's and is not: the people of the shop, their doors, and the settings of the platform. */
    private const NOT_A_CUSTOMERS = [
        'admins', 'audit_logs', 'auction_transactions', 'brand_claim_documents', 'delivery_man_transactions', 'delivery_mans', 'delivery_men', 'email_templates', 'emergency_contacts', 'legal_entities',
        'markets', 'monitoring_alert_rules', 'newsletter_deliveries', 'notification_messages', 'notifications', 'order_edit_histories', 'platform_admin_audit_logs', 'platform_admin_mfa_challenges',
        'platform_admin_tokens', 'products', 'seller_staff', 'sellers', 'stock_clearance_products', 'stock_clearance_setups', 'suppliers', 'v2_sidebar_pins', 'vendor_bank_change_logs',
        'vendor_withdraw_method_infos', 'guest_users', 'analytics_campaign_clicks', 'billing_addresses',
        // The account itself, and its keys, which CustomerAccountDeletionService answers for.
        'users', 'oauth_access_tokens', 'oauth_auth_codes', 'oauth_clients',
    ];

    private const VISITS = ['recent_searches', 'analytics_visitors', 'analytics_sessions', 'analytics_events', 'visit_sessions', 'telemetry_requests', 'monitoring_errors', 'monitoring_traces'];

    private const COUNTED_BY_VISITOR = ['analytics_visitors', 'analytics_sessions', 'analytics_events', 'visit_sessions', 'telemetry_requests'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->openTheWholeShop();
        foreach (self::VISITS as $table) {
            $this->letItSayWhoVisited($table);
        }
        DB::table('refund_requests')->update(['status' => 'refunded']);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_what_no_law_keeps_goes_and_the_books_stay(): void
    {
        $before = $this->rowsOf(WholeShop::CUSTOMER_ID);
        $asked = DB::table('product_questions')->where('customer_id', WholeShop::CUSTOMER_ID)->sole()->question;
        $this->closeOverTheApp();
        $after = $this->rowsOf(WholeShop::CUSTOMER_ID);

        foreach (RecordsOfACustomer::byNumber() as $table => $rule) {
            if (!isset($rule['by'])) {
                continue;
            }
            $rule['becomes'] === RecordsOfACustomer::STAYS || $this->assertGreaterThan(0, $before[$table], "The test says nothing about {$table}, which held nothing.");
            $this->assertSame($rule['becomes'] === RecordsOfACustomer::GOES || array_key_exists($rule['by'], $rule['blank'] ?? []) ? 0 : $before[$table], $after[$table], $table);
        }
        $this->assertSame([null], DB::table('product_questions')->where('question', $asked)->pluck('customer_id')->all(), 'the question stays and is nobody\'s');
        $this->assertSame(0, DB::table('support_ticket_convs')->where('support_ticket_id', WholeShop::CUSTOMER_ID)->count());
        $this->assertSame(1, DB::table('order_details')->where('order_id', WholeShop::CUSTOMERS_ORDER)->count());
    }

    public function test_nothing_that_was_counted_leads_back_to_the_account(): void
    {
        $this->closeOverTheApp();

        $left = [];
        foreach (self::VISITS as $table) {
            foreach (DB::table($table)->get() as $row) {
                in_array('api:customer:' . WholeShop::CUSTOMER_ID, array_map(strval(...), (array) $row), true) && $left[] = $table;
            }
        }
        $this->assertSame([], $left);
        $names = array_map(static fn (string $table): ?string => DB::table($table)->where('visitor_id', 'like', 'gone:%')->value('visitor_id'), self::COUNTED_BY_VISITOR);
        $this->assertCount(1, array_unique($names), 'What was one visitor is still counted as one.');
        $this->assertNotNull($names[0]);
        $this->assertStringNotContainsString((string) WholeShop::CUSTOMER_ID . ':', $names[0]);
        $this->assertTrue(DB::table('telemetry_requests')->where('visitor_id', 'api:customer:' . WholeShop::STRANGER_ID)->exists(), 'The visits of somebody else keep their name.');
    }

    /** @return array<string, array{0: string}> */
    public static function doorsOfTheCustomer(): array
    {
        return ['the app' => ['app'], 'the website' => ['web'], 'the panel' => ['panel']];
    }

    #[DataProvider('doorsOfTheCustomer')]
    public function test_the_request_that_closes_the_account_does_not_write_the_number_down_again(string $door): void
    {
        foreach (['telemetry_requests', 'visit_sessions'] as $table) {
            Schema::drop($table);
        }
        (require database_path('installation-tables/2026_08_18_000001_create_telemetry_tables.php'))->up();
        $number = WholeShop::CUSTOMER_ID;
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->signIn();
        $yes = [PrivacyGate::APP_HEADER => PrivacyGate::ACCEPTED];
        DB::table('orders')->where('customer_id', $number)->update(['order_status' => 'pending']);
        $this->getJson("/api/v1/customer/account-delete/{$number}", $yes)->assertForbidden();
        $this->assertSame([$number, "api:customer:{$number}", "api/v1/customer/account-delete/{$number}"], array_values((array) DB::table('telemetry_requests')->first(['user_id', 'visitor_id', 'path'])), 'Who still has an account is counted as before.');
        DB::table('orders')->where('customer_id', $number)->update(['order_status' => 'delivered']);

        match ($door) {
            'app' => $this->getJson("/api/v1/customer/account-delete/{$number}", $yes)->assertOk(),
            'web' => $this->withUnencryptedCookie(PrivacyGate::CONSENT_COOKIE, PrivacyGate::ACCEPTED)->post(route('account-delete', [$number]))->assertRedirect(),
            'panel' => $this->closeOverThePanel(),
        };

        $this->assertFalse(DB::table('users')->where(['id' => $number, 'is_active' => 1])->exists());
        $this->assertSame(2, DB::table('telemetry_requests')->count(), 'The request itself is still counted.');
        foreach (['telemetry_requests', 'visit_sessions', 'analytics_visitors', 'analytics_sessions', 'analytics_events', 'monitoring_errors', 'monitoring_traces'] as $table) {
            foreach (DB::table($table)->get() as $row) {
                $this->assertFalse(($row->user_type ?? null) === 'customer' && (int) $row->user_id === $number, $table);
                $this->assertNotSame("api:customer:{$number}", $row->visitor_id ?? null, $table);
                $this->assertDoesNotMatchRegularExpression("~/{$number}(/|$)~", $row->path ?? '', $table);
            }
        }
    }

    public function test_the_row_that_stays_for_the_books_says_nothing_of_the_person(): void
    {
        $person = array_filter((array) DB::table('users')->where('id', WholeShop::CUSTOMER_ID)
            ->first(['name', 'f_name', 'l_name', 'email', 'phone', 'canonical_phone', 'street_address', 'zip', 'image', 'referral_code', 'social_id', 'cm_firebase_token', 'cm_firebase_token_web']));
        $this->assertGreaterThan(8, count($person));

        $this->closeOverTheApp();

        $left = (array) DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->first(array_keys($person));
        $this->assertNotSame([], $left);
        $this->assertSame([], array_intersect_assoc($person, $left));
    }

    public function test_nothing_of_a_stranger_or_a_guest_with_the_same_number_goes(): void
    {
        DB::table('shipping_addresses')->where('id', WholeShop::GUEST_ID)->update(['customer_id' => WholeShop::CUSTOMER_ID]);
        DB::table('carts')->where('customer_id', WholeShop::GUEST_ID)->update(['customer_id' => WholeShop::CUSTOMER_ID]);
        $this->shop->row('recent_searches', WholeShop::CUSTOMER, ['user_id' => WholeShop::CUSTOMER_ID, 'user_type' => 'admin']);
        $before = $this->rowsOf(WholeShop::STRANGER_ID);

        $this->closeOverTheApp();

        $this->assertSame($before, $this->rowsOf(WholeShop::STRANGER_ID));
        $this->assertTrue(DB::table('shipping_addresses')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 1])->exists());
        $this->assertTrue(DB::table('carts')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 1])->exists());
        $this->assertTrue(DB::table('recent_searches')->where(['user_id' => WholeShop::CUSTOMER_ID, 'user_type' => 'admin'])->exists(), 'What an employee of the same number looked for.');
    }

    public function test_the_pictures_of_the_conversations_and_reviews_go_with_them(): void
    {
        foreach (['chatting' => 'chattings', 'support-ticket' => 'support_tickets', 'review' => 'reviews'] as $folder => $table) {
            $owner = in_array($table, ['chattings'], true) ? 'user_id' : 'customer_id';
            foreach ([WholeShop::CUSTOMER_ID => 'mine.webp', WholeShop::STRANGER_ID => 'theirs.webp'] as $id => $name) {
                Storage::disk('public')->put("{$folder}/{$name}", 'a picture');
                DB::table($table)->where($owner, $id)->update(['attachment' => $table === 'support_tickets' ? json_encode(json_encode([$name])) : json_encode([['file_name' => $name, 'storage' => 'public']])]);
            }
        }

        $this->closeOverTheApp();

        foreach (['chatting', 'support-ticket', 'review'] as $folder) {
            Storage::disk('public')->assertMissing("{$folder}/mine.webp");
            Storage::disk('public')->assertExists("{$folder}/theirs.webp");
        }
        $review = DB::table('reviews')->where('customer_id', WholeShop::CUSTOMER_ID)->first(['rating', 'attachment']);
        $this->assertSame([5, '[]'], [(int) $review->rating, $review->attachment], 'The rating stays, its pictures do not.');
    }

    public function test_an_invoice_that_reads_its_address_from_the_address_book_keeps_that_address(): void
    {
        DB::table('orders')->where('id', WholeShop::CUSTOMERS_ORDER)->update(['shipping_address_data' => null]);

        $this->closeOverTheApp();

        $this->assertSame([WholeShop::CUSTOMER_ID * 10], DB::table('shipping_addresses')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0])->pluck('id')->all());
    }

    public function test_a_message_goes_by_its_address_only_when_the_address_was_proved(): void
    {
        $email = DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->value('email');
        foreach ([[0, true], [1, false]] as [$isProven, $stays]) {
            DB::table('contacts')->update(['email' => $email]);
            DB::table('subscriptions')->update(['email' => $email]);
            DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['is_email_verified' => $isProven, 'email' => $email, 'is_active' => 1]);

            $this->closeOverTheApp();

            $this->assertSame($stays, DB::table('contacts')->where('email', $email)->exists());
            $this->assertFalse(DB::table('subscriptions')->where('email', $email)->exists(), 'No letter goes to a closed account.');
        }
    }

    public function test_the_copy_the_customer_asked_for_goes_with_the_account(): void
    {
        app(CopyOfACustomersData::class)->write(customerId: WholeShop::CUSTOMER_ID);
        $this->assertCount(1, Storage::disk('local')->allFiles('customer-data'));

        $this->closeOverTheApp();

        $this->assertSame([], Storage::disk('local')->allFiles('customer-data'));
    }

    public function test_every_table_that_names_a_customer_says_what_becomes_of_it(): void
    {
        $tables = json_decode(file_get_contents(base_path('tests/Fixtures/whole-shop-structure.json')), true)['tables'];
        $naming = array_keys(array_filter($tables, static fn (array $table): bool => preg_grep('/^(customer_id|user_id|email|phone|mobile_number|phone_or_email|visitor_id)$/', array_keys($table['columns'])) !== []));
        $said = [...array_keys(RecordsOfACustomer::byNumber()), ...array_keys(RecordsOfACustomer::byAddress()), ...array_keys(RecordsOfACustomer::belonging()), ...self::NOT_A_CUSTOMERS];

        $this->assertSame([], array_values(array_diff($naming, $said)), 'Say in RecordsOfACustomer what becomes of it when an account closes.');
    }

    /** The shop of the tests holds these tables without the two columns that say who it was. */
    private function letItSayWhoVisited(string $table): void
    {
        if (!Schema::hasTable($table)) {
            Schema::create($table, static fn (Blueprint $blueprint) => $blueprint->id());
        }
        foreach (['user_type' => 'string', 'user_id' => 'unsignedBigInteger', ...(in_array($table, self::COUNTED_BY_VISITOR, true) ? ['visitor_id' => 'string'] : [])] as $column => $kind) {
            if (!Schema::hasColumn($table, $column)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->{$kind}($column)->nullable());
            }
        }
        DB::table($table)->delete();
        foreach ([WholeShop::CUSTOMER => WholeShop::CUSTOMER_ID, WholeShop::STRANGER => WholeShop::STRANGER_ID] as $owner => $id) {
            $this->shop->row($table, $owner, ['user_type' => 'customer', 'user_id' => $id, ...(Schema::hasColumn($table, 'visitor_id') ? ['visitor_id' => "api:customer:{$id}"] : [])]);
        }
    }

    private function closeOverTheApp(): void
    {
        $this->signIn();
        $this->getJson('/api/v1/customer/account-delete/' . WholeShop::CUSTOMER_ID)->assertOk();
    }

    private function closeOverThePanel(): void
    {
        auth('customer')->forgetUser();
        auth('api')->forgetUser();
        $this->withoutMiddleware(AdminMiddleware::class)->actingAs(Admin::query()->findOrFail(1), 'admin')
            ->delete(route('admin.customer.delete', [WholeShop::CUSTOMER_ID]), ['all_the_same' => 1])->assertRedirect();
    }

    /** @return array<string, int> */
    private function rowsOf(int $customer): array
    {
        $rules = array_filter(RecordsOfACustomer::byNumber(), static fn (array $rule): bool => isset($rule['by']));

        return array_map(static fn (string $table): int => DB::table($table)->where($rules[$table]['by'], $customer)->where($rules[$table]['where'] ?? [])->count(), array_combine(array_keys($rules), array_keys($rules)));
    }
}
