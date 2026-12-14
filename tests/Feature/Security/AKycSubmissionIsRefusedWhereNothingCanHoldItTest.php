<?php

namespace Tests\Feature\Security;

use App\Models\SellerVerificationDocument;
use App\Services\Marketplace\SellerVerificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;

/**
 * A KYC submission an installation cannot hold is refused before the seller's file is written, not after.
 *
 * `seller_verification_documents` arrives with the installation dump, not with a migration of this repository, so an install that
 * never loaded it has the KYC screens and no table. Everything that READS it already treats that as a real state:
 * `SellerVerificationService::documentsFor()` answers an empty collection, `SellerCenter\Counts` leaves the pending badge at zero and
 * the admin list runs no query. The WRITE asked nothing. `submit()` went straight to `SellerVerificationDocument::create()`, which on
 * such an install is `SQLSTATE[42S02] Base table or view not found` -- a 500 on the vendor panel and on the seller app, the only two
 * callers there are.
 *
 * The 500 is the smaller half. Both controllers call `storeDocumentFile()` FIRST and `submit()` second, so by the time the insert
 * fails the seller's upload is already on the private `local` disk under a high-entropy name. No row will ever reference it and
 * nothing sweeps the directory, so every retry leaves another copy of up to 5 MB behind. That is why the check is in the controllers,
 * ahead of the upload, and in the service as well: a caller added later must not be able to reach `create()` on a table that is not
 * there.
 *
 * The same reasoning as `Storefront\ShippingRuleDrafts`, which refuses with a language key when its own table is absent. The table is
 * deliberately NOT declared by a migration here: production's shape for it is in the dump, and a migration written from a guess would
 * become the shape every fixture-fidelity guard compares a fixture against.
 */
class AKycSubmissionIsRefusedWhereNothingCanHoldItTest extends VendorPanelTestCase
{
    private const API_TOKEN = 'kyc-absent-table-token-that-is-longer-than-thirty-characters';

    /** Where `storeDocumentFile()` puts an upload, and the directory that collected the orphans. */
    private const UPLOADS = 'seller/kyc';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('sellers', static function (Blueprint $table): void {
            $table->text('auth_token')->nullable();
        });
        DB::table('sellers')->where('id', self::SELLER)->update(['auth_token' => self::API_TOKEN]);

        // The state this case is about: the screens are there and the table is not. Dropped rather than never created, because another
        // fixture in the same run may have built it.
        Schema::dropIfExists('seller_verification_documents');

        Storage::fake('local');
    }

    // ---- the service, which no later caller may bypass ----

    public function test_the_service_refuses_to_file_a_document_where_the_table_is_not_installed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(SellerVerificationService::NOT_AVAILABLE);

        app(SellerVerificationService::class)->submit(sellerId: self::SELLER, type: 'identity');
    }

    public function test_the_service_says_whether_this_installation_can_hold_a_document(): void
    {
        $verification = app(SellerVerificationService::class);

        $this->assertFalse($verification->available());

        $this->installTheTable();

        $this->assertTrue($verification->available());
    }

    // ---- the vendor panel ----

    public function test_the_vendor_panel_refuses_rather_than_answering_a_server_error(): void
    {
        $response = $this->submitThroughThePanel();

        $response->assertRedirect($this->screen());
        $this->assertSame(['error'], array_column((array) session('laravel-toaster-magic::messages', []), 'type'));
        $this->assertStringContainsString(
            'not available on this installation',
            (string) json_encode(session('laravel-toaster-magic::messages', []), JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_the_vendor_panel_leaves_no_file_behind_when_it_refuses(): void
    {
        $this->submitThroughThePanel();

        $this->assertSame([], Storage::disk('local')->allFiles(self::UPLOADS), 'the upload was stored for a row that was never written');
    }

    public function test_the_vendor_panel_still_files_the_document_and_keeps_its_file_where_the_table_is_installed(): void
    {
        $this->installTheTable();

        $response = $this->submitThroughThePanel();

        $response->assertRedirect($this->screen());
        $response->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('seller_verification_documents')->count());
        $this->assertCount(1, Storage::disk('local')->allFiles(self::UPLOADS));
        $this->assertSame(
            DB::table('seller_verification_documents')->value('file_path'),
            basename(Storage::disk('local')->allFiles(self::UPLOADS)[0]),
            'the row names the file that was stored',
        );
    }

    // ---- the seller app ----

    public function test_the_seller_app_refuses_with_a_reason_instead_of_a_server_error(): void
    {
        $response = $this->submitThroughTheApp();

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['verification'], array_column((array) $response->json('errors'), 'code'));
    }

    public function test_the_seller_app_leaves_no_file_behind_when_it_refuses(): void
    {
        $this->submitThroughTheApp();

        $this->assertSame([], Storage::disk('local')->allFiles(self::UPLOADS));
    }

    public function test_the_seller_app_still_files_the_document_where_the_table_is_installed(): void
    {
        $this->installTheTable();

        $response = $this->submitThroughTheApp();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('identity', DB::table('seller_verification_documents')->value('document_type'));
        $this->assertCount(1, Storage::disk('local')->allFiles(self::UPLOADS));
    }

    // ---- the screen the seller is shown ----

    public function test_the_screen_says_why_instead_of_offering_a_form_nothing_can_accept(): void
    {
        $response = $this->signInAs(self::SELLER)->get($this->screen());

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringContainsString('not available on this installation', $html);
        // The file box is the form's own, and the store route is a POST to the screen's own URL, so the markup is what tells the two
        // states apart rather than the action attribute.
        $this->assertStringNotContainsString('name="document_file"', $html);
    }

    public function test_the_screen_offers_the_form_where_the_table_is_installed(): void
    {
        $this->installTheTable();

        $response = $this->signInAs(self::SELLER)->get($this->screen());

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringContainsString('name="document_file"', $html);
        $this->assertStringNotContainsString('not available on this installation', $html);
    }

    // ---- helpers ----

    private function screen(): string
    {
        return route('vendor.business-settings.seller-verification.index');
    }

    private function submitThroughThePanel(): TestResponse
    {
        return $this->signInAs(self::SELLER)->from($this->screen())->post($this->screen(), [
            'document_type' => 'identity',
            'document_file' => UploadedFile::fake()->image('national-id.jpg'),
        ]);
    }

    private function submitThroughTheApp(): TestResponse
    {
        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer ' . self::API_TOKEN])
            ->post('/api/v3/seller/seller-center/verification/submit', [
                'document_type' => 'identity',
                'document_file' => UploadedFile::fake()->image('national-id.jpg'),
            ]);
    }

    /**
     * The table as the installation dump leaves it: the model's own fillable list and its casts
     * ({@see SellerVerificationDocument}), the same declaration {@see AKycDocumentIsFiledUnderATypeTheGateCanReadTest} uses.
     */
    private function installTheTable(): void
    {
        Schema::create('seller_verification_documents', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('document_type', 60);
            $table->string('document_number', 120)->nullable();
            $table->string('file_path')->nullable();
            $table->string('status', 24)->default(SellerVerificationDocument::STATUS_PENDING);
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }
}
