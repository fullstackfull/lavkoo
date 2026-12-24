<?php

namespace Tests\Feature\Payments;

use App\Events\OrderPlacedEvent;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\KeepsOrderDebugLogClean;

/**
 * A guest who asked for an account while paying, and whose number is registered already when the money arrives (A2-06).
 *
 * Nobody can be asked for another number then, and the order may not be lost, so it is filed with the account that holds the number, however
 * it was spelled. That is ALL it is: typing a number at a checkout does not prove whose it is. So the account keeps its name, its e-mail, its
 * password and its address book exactly as they were, the parcel goes where the payer said, what is written about the order goes to the
 * account's own address, and nobody is signed in.
 *
 * The payer was a guest, and a guest's id is a number of its own: a customer who happens to have the same one is somebody else, and is never
 * handed the order.
 */
final class APaidOrderIsFiledWithTheHolderOfItsNumberTest extends ApiAddressTestCase
{
    use AddsTheCustomerColumns;
    use KeepsOrderDebugLogClean;

    private const HOLDER = 71;

    private const GUEST = 9001;

    private const SPELLINGS = ['+966551234567', '00966551234567', '0551234567', '551234567', '966551234567', '055-123 4567', '٠٥٥١٢٣٤٥٦٧'];

    private const A_NUMBER_NOBODY_HAS = '+966559876543';

    /** How a payment started on the website names a guest who asked for an account, and how one started in the app does. */
    private const AT_THE_WEBSITE = ['is_guest_in_order' => 0, 'payment_mode' => 'web', 'payment_request_from' => 'web'];

    private const IN_THE_APP = ['is_guest_in_order' => 1, 'guest_id' => self::GUEST, 'payment_mode' => 'app', 'payment_request_from' => 'app'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->rememberOrderDebugLog();
        $this->addTheCustomerColumns();
        config(['gcc.identity.canonical_phone.checked' => true]);

        DB::table('products')->insert([
            'id' => 1, 'name' => 'Paracetamol', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 100,
        ]);
        $this->accountOf(id: self::HOLDER, name: 'Dana', phone: '055 123-4567');
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    private function accountOf(int $id, string $name, string $phone): void
    {
        User::query()->forceCreate([
            'id' => $id, 'f_name' => $name, 'l_name' => 'Khalil', 'name' => "{$name} Khalil", 'email' => strtolower($name) . '@example.test',
            'phone' => $phone, 'password' => bcrypt('irrelevant'), 'is_active' => 1,
        ]);
    }

    /**
     * The money of a guest's online payment arrives: they asked for an account under this number at the checkout.
     *
     * @param array<string, int|string> $checkout
     */
    private function thePaymentArrives(string $phone, ?string $email = 'huda@example.test', array $checkout = self::AT_THE_WEBSITE): object
    {
        DB::table('carts')->insert([
            'customer_id' => self::GUEST, 'is_guest' => true, 'cart_group_id' => 'group-' . self::GUEST, 'product_id' => 1, 'quantity' => 1,
            'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $address = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['contact_person_name' => 'Huda Alqahtani', 'phone' => $phone]);
        $transaction = 'TXN-' . uniqid();

        digital_payment_success([
            'is_paid' => 1, 'payment_method' => 'ssl_commerz', 'transaction_id' => $transaction,
            'additional_data' => json_encode($checkout + [
                'customer_id' => self::GUEST, 'is_guest' => 1, 'new_customer_id' => self::GUEST,
                'address_id' => $address->id, 'billing_address_id' => $address->id, 'order_note' => null, 'coupon_code' => null,
                'new_customer_info' => [
                    'name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => $email, 'phone' => $phone, 'password' => 'secret123',
                    'referral_code' => 'NEWREF1',
                ],
            ]),
        ]);

        return DB::table('orders')->where('transaction_ref', $transaction)->sole();
    }

    /** @return array{int, int} whose order it is: the id, and whether the id is a guest's */
    private function ownerOf(object $order): array
    {
        return [(int) $order->customer_id, (int) $order->is_guest];
    }

    /** @return array<string, mixed> */
    private function rowOf(int $account): array
    {
        return (array) DB::table('users')->where('id', $account)->first();
    }

    private function addressesOf(int $account): int
    {
        return DB::table('shipping_addresses')->where(['customer_id' => $account, 'is_guest' => 0])->count();
    }

    /** @return array<string, array{array<string, int|string>}> */
    public static function bothCheckouts(): array
    {
        return ['the website' => [self::AT_THE_WEBSITE], 'the app' => [self::IN_THE_APP]];
    }

    /** @param array<string, int|string> $checkout */
    #[DataProvider('bothCheckouts')]
    public function test_a_paid_order_is_filed_with_the_account_that_holds_the_number_in_every_spelling(array $checkout): void
    {
        $holder = $this->rowOf(self::HOLDER);

        foreach (self::SPELLINGS as $typed) {
            $order = $this->thePaymentArrives($typed, checkout: $checkout);
            $deliveredTo = json_decode($order->shipping_address_data, true);

            $this->assertSame([self::HOLDER, 0], $this->ownerOf($order), "{$typed}: the order is the holder's own");
            $this->assertSame('paid', $order->payment_status);
            $this->assertSame(
                ['Huda Alqahtani', $typed],
                [$deliveredTo['contact_person_name'], $deliveredTo['phone']],
                'the parcel goes where the payer said',
            );
            $this->assertSame(1, DB::table('users')->count(), "{$typed} opened a second account");
        }

        $this->assertSame($holder, $this->rowOf(self::HOLDER), 'the account is as it was');
        $this->assertSame(0, $this->addressesOf(self::HOLDER), 'and so is its address book');
        $this->assertFalse(auth('customer')->check(), 'a payment signs nobody in');
    }

    public function test_what_is_written_about_the_order_goes_to_the_address_the_account_holds(): void
    {
        Event::fake([OrderPlacedEvent::class]);
        $this->theOrdersMailIsOn();

        $this->thePaymentArrives('+966551234567');

        $writtenTo = Event::dispatched(OrderPlacedEvent::class)
            ->map(static fn (array $arguments): ?string => $arguments[0]->email)
            ->filter()->values()->all();
        $this->assertContains('dana@example.test', $writtenTo);
        $this->assertNotContains('huda@example.test', $writtenTo, 'nor to the one the payer typed, who may be somebody else');
    }

    /** The mail names the shop's administrator and carries the invoice, whose page needs a whole shop around it: an empty page stands in for it. */
    private function theOrdersMailIsOn(): void
    {
        Schema::create('admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('admin_role_id')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        DB::table('admins')->insert(['id' => 1, 'name' => 'Admin', 'email' => 'master@example.test', 'admin_role_id' => 1]);

        $pages = storage_path('framework/testing/an-empty-invoice');
        File::ensureDirectoryExists("{$pages}/web-views/order");
        File::put("{$pages}/web-views/order/invoice.blade.php", 'invoice');
        View::getFinder()->prependLocation($pages);
        Storage::fake('public');
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }

        DB::table('business_settings')->where('type', 'mail_config')->update(['value' => json_encode(['status' => 1])]);
        cache()->flush();
    }

    /** @param array<string, int|string> $checkout */
    #[DataProvider('bothCheckouts')]
    public function test_a_number_nobody_has_opens_the_account_that_was_asked_for(array $checkout): void
    {
        $order = $this->thePaymentArrives(self::A_NUMBER_NOBODY_HAS, checkout: $checkout);

        $opened = User::query()->where('id', '!=', self::HOLDER)->sole();
        $this->assertSame([$opened->id, 0], $this->ownerOf($order));
        $this->assertSame([self::A_NUMBER_NOBODY_HAS, self::A_NUMBER_NOBODY_HAS], [$opened->phone, $opened->canonical_phone]);
        $this->assertSame(1, $this->addressesOf($opened->id), 'the address they typed is the first of their own address book');
        $this->assertFalse(auth('customer')->check());
    }

    /** @return array<string, array{bool}> */
    public static function bothStatesOfTheSwitch(): array
    {
        return ['the number is compared' => [true], 'the string is compared, as today' => [false]];
    }

    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_customer_whose_id_is_also_the_guests_id_is_not_handed_the_order(bool $checked): void
    {
        config(['gcc.identity.canonical_phone.checked' => $checked]);
        $this->accountOf(id: self::GUEST, name: 'Noura', phone: '+966550000001');

        $ofTheHolder = $this->thePaymentArrives('055 123-4567');
        $ofSomebodyNew = $this->thePaymentArrives(self::A_NUMBER_NOBODY_HAS);

        $this->assertSame([self::HOLDER, 0], $this->ownerOf($ofTheHolder));
        $this->assertSame([(int) User::query()->where('phone', self::A_NUMBER_NOBODY_HAS)->value('id'), 0], $this->ownerOf($ofSomebodyNew));
        $this->assertSame(0, DB::table('orders')->where('customer_id', self::GUEST)->count());
    }

    /** An e-mail address that was left empty is nobody's, and not the one of every account that has none. */
    #[DataProvider('bothStatesOfTheSwitch')]
    public function test_a_guest_who_typed_no_e_mail_address_is_not_taken_for_the_customer_who_has_none(bool $checked): void
    {
        config(['gcc.identity.canonical_phone.checked' => $checked]);
        DB::table('users')->where('id', self::HOLDER)->update(['email' => null]);

        $order = $this->thePaymentArrives(self::A_NUMBER_NOBODY_HAS, email: null);

        $this->assertSame([(int) User::query()->where('phone', self::A_NUMBER_NOBODY_HAS)->value('id'), 0], $this->ownerOf($order));
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_with_the_switch_off_another_spelling_opens_a_second_account_as_it_does_today(): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);

        $order = $this->thePaymentArrives('+966551234567');

        $this->assertSame(2, DB::table('users')->count());
        $this->assertNotSame(self::HOLDER, (int) $order->customer_id);
    }
}
