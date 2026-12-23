<?php

namespace Tests\Feature\Security;

use App\Models\WithdrawalMethod;
use App\Services\VendorPaymentInformationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * A vendor's stored payout details name a withdrawal method the platform offers vendors (G-14, E-05).
 *
 * The seller app and the vendor panel both let a shop save the account it is paid into, against one of the withdrawal methods the platform
 * offers. Both listings ask `is_active` and `vendor_status`; both write paths asked neither. They recorded `withdraw_method_id` straight
 * out of the request and read the field set from whatever row that id happened to find -- so payout details could be stored against a
 * method an admin had switched off, one never offered to vendors, or no row at all, in which case `$fields['method_fields']` on null left
 * the row with no fields and the account number the vendor typed went nowhere.
 *
 * `VendorWithdrawalMethod::offeredToVendors()` is the one reader now, the same one the withdraw request asks. The row records the resolved
 * method's id and holds the fields THAT method asks for. `method_name` stays the vendor's own: the panel asks them to "provide the method
 * name of this payment method" in a text box and shows their label beside the platform's name for the method, so it is a label, not a
 * mirror.
 */
class PayoutDetailsNameAMethodVendorsAreOfferedTest extends TestCase
{
    use BuildsSellerApiWorld;

    private const OFFERED = 1;

    private const SWITCHED_OFF = 2;

    private const KEPT_FROM_VENDORS = 3;

    private const OWN_DETAILS = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createPayoutDetailTables();

        $method = fn (int $id, string $name, int $isActive, int $vendorStatus) => DB::table('withdrawal_methods')->insert([
            'id' => $id, 'method_name' => $name, 'is_active' => $isActive, 'vendor_status' => $vendorStatus,
            'method_fields' => json_encode([['input_name' => 'iban', 'is_required' => 1]]),
        ]);
        $method(self::OFFERED, 'Bank', 1, 1);
        $method(self::SWITCHED_OFF, 'Retired bank', 0, 1);
        $method(self::KEPT_FROM_VENDORS, 'Admin only', 1, 0);

        DB::table('vendor_withdraw_method_infos')->insert([
            'id' => self::OWN_DETAILS, 'user_id' => self::SELLER, 'withdraw_method_id' => self::OFFERED, 'method_name' => 'My bank',
            'method_info' => json_encode(['iban' => 'SA-OWN-IBAN']), 'is_active' => 1, 'is_default' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    public function test_details_are_saved_against_a_method_vendors_are_offered(): void
    {
        $response = $this->addDetails(self::OFFERED, iban: 'SA-NEW-IBAN');

        $response->assertStatus(200);
        $this->assertSame(
            ['withdraw_method_id' => self::OFFERED, 'method_name' => 'My new bank', 'iban' => 'SA-NEW-IBAN'],
            $this->detailsOf(self::SELLER, 'My new bank'),
        );
    }

    public function test_details_are_not_saved_against_a_method_an_admin_switched_off(): void
    {
        $response = $this->addDetails(self::SWITCHED_OFF, iban: 'SA-NEW-IBAN');

        $response->assertStatus(404);
        $this->assertSame(1, $this->countOfDetails(), 'payout details were stored against a withdrawn method');
    }

    public function test_details_are_not_saved_against_a_method_vendors_are_not_offered(): void
    {
        $response = $this->addDetails(self::KEPT_FROM_VENDORS, iban: 'SA-NEW-IBAN');

        $response->assertStatus(404);
        $this->assertSame(1, $this->countOfDetails(), 'payout details were stored against a method kept from vendors');
    }

    /** @return array<string, array{mixed}> */
    public static function idsThatNameNoOfferedMethod(): array
    {
        return [
            'a method that does not exist' => [404],
            'zero' => [0],
            'the switched-off one as a string' => ['2'],
            'a number with a leading zero' => ['01'],
            'a word' => ['bank'],
            'nothing at all' => [null],
        ];
    }

    #[DataProvider('idsThatNameNoOfferedMethod')]
    public function test_an_id_that_names_no_offered_method_stores_nothing(mixed $methodId): void
    {
        $response = $this->addDetails($methodId, iban: 'SA-NEW-IBAN');

        $response->assertNotFound();
        $this->assertSame(1, $this->countOfDetails());
    }

    public function test_existing_details_cannot_be_moved_onto_a_method_vendors_are_not_offered(): void
    {
        $response = $this->sellerApi('POST', 'payment-information/update', [
            'id' => self::OWN_DETAILS, 'withdraw_method_id' => self::KEPT_FROM_VENDORS, 'method_name' => 'My bank',
            'method_info' => ['iban' => 'SA-MOVED-IBAN'], 'is_active' => 1,
        ]);

        $response->assertStatus(404);
        $this->assertSame(
            ['withdraw_method_id' => self::OFFERED, 'method_name' => 'My bank', 'iban' => 'SA-OWN-IBAN'],
            $this->detailsOf(self::SELLER, 'My bank'),
        );
    }

    public function test_the_seller_can_still_change_their_own_details_on_an_offered_method(): void
    {
        $response = $this->sellerApi('POST', 'payment-information/update', [
            'id' => self::OWN_DETAILS, 'withdraw_method_id' => self::OFFERED, 'method_name' => 'My bank renamed',
            'method_info' => ['iban' => 'SA-OWN-NEW-IBAN'], 'is_active' => 1,
        ]);

        $response->assertStatus(200);
        $this->assertSame(
            ['withdraw_method_id' => self::OFFERED, 'method_name' => 'My bank renamed', 'iban' => 'SA-OWN-NEW-IBAN'],
            $this->detailsOf(self::SELLER, 'My bank renamed'),
        );
    }

    public function test_the_list_the_app_is_offered_holds_only_methods_details_may_name(): void
    {
        $listed = $this->sellerApi('GET', 'payment-information/withdrawal-method-list');

        $listed->assertStatus(200);
        $this->assertSame([self::OFFERED], array_map('intval', array_column($listed->json('data'), 'id')));
    }

    /**
     * The vendor panel writes the same row through the same builder, and the builder now takes the RESOLVED method rather than a field
     * list, so neither surface can write payout details without one. Asserted on the signature because the panel's routes live behind a
     * different world (VendorPanelTestCase) and this is the guarantee that holds for both.
     */
    public function test_neither_surface_can_build_payout_details_without_a_resolved_method(): void
    {
        foreach (['getAddData', 'getApiAddData'] as $builder) {
            $parameter = collect((new ReflectionMethod(VendorPaymentInformationService::class, $builder))->getParameters())
                ->firstWhere(fn ($parameter) => $parameter->getName() === 'method');

            $this->assertNotNull($parameter, $builder . ' takes no resolved method');
            $this->assertSame(WithdrawalMethod::class, (string) $parameter->getType(), $builder . ' does not require a withdrawal method');
            $this->assertFalse($parameter->isOptional(), $builder . ' can be called without a method');
        }

        $panel = (string) file_get_contents(app_path('Http/Controllers/Vendor/VendorPaymentInfoController.php'));
        $this->assertSame(2, substr_count($panel, 'VendorWithdrawalMethod::class)->offeredForAnAccountOf('), 'the panel asks the one reader on add and update');
        $this->assertSame(1, substr_count($panel, 'VendorWithdrawalMethod::class)->offeredToVendors('), 'and on the field view');
        $this->assertStringNotContainsString("getFirstWhere(params: ['id' => \$request['withdraw_method_id']])", $panel);
    }

    private function addDetails(mixed $methodId, string $iban): \Illuminate\Testing\TestResponse
    {
        return $this->sellerApi('POST', 'payment-information/add', [
            'withdraw_method_id' => $methodId, 'method_name' => 'My new bank', 'method_info' => ['iban' => $iban], 'is_active' => 1,
        ]);
    }

    /** @return array{withdraw_method_id: int, method_name: string, iban: string|null}|null */
    private function detailsOf(int $sellerId, string $label): ?array
    {
        $row = DB::table('vendor_withdraw_method_infos')->where('user_id', $sellerId)->where('method_name', $label)->first();

        return $row === null ? null : [
            'withdraw_method_id' => (int) $row->withdraw_method_id,
            'method_name' => $row->method_name,
            'iban' => json_decode($row->method_info, true)['iban'] ?? null,
        ];
    }

    private function countOfDetails(): int
    {
        return DB::table('vendor_withdraw_method_infos')->count();
    }

    private function createPayoutDetailTables(): void
    {
        $this->createSellerApiTable('withdrawal_methods', function (Blueprint $table) {
            $table->string('method_name')->nullable();
            $table->text('method_fields')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('vendor_status')->default(true);
            $table->timestamps();
        });
        $this->createSellerApiTable('vendor_withdraw_method_infos', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('withdraw_method_id');
            $table->string('method_name');
            $table->json('method_info')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }
}
