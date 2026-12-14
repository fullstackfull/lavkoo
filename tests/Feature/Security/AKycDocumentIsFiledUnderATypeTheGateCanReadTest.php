<?php

namespace Tests\Feature\Security;

use App\Models\SellerVerificationDocument;
use App\Services\Marketplace\SellerVerificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * A seller's KYC document is filed under the word they send, and `overallStatus()` reads it back by that exact word.
 *
 * `SellerVerificationService::overallStatus()` groups a seller's documents by `document_type` and asks
 * `$byType->get($type)` for each type `requiredDocumentTypes()` names. Both submit paths asked for
 * `required|string|max:60`, so `Identity`, `id card` or `passport` were all accepted, stored, shown to the admin and
 * approvable -- and the seller stayed `unverified`, because nothing in the required list is spelled that way. With
 * `require_kyc_for_payout` on, their payout stayed blocked with every document approved and nothing saying why.
 *
 * The vendor's own form already knew the answer and could not enforce it: `<input list="required-doc-list">` is a
 * datalist, which SUGGESTS -- the browser still submits whatever is typed.
 *
 * So the bound is the required list itself, read by both surfaces from the one place that defines it
 * ({@see SellerVerificationService::documentTypeRule()}), and the form offers that list rather than suggesting it.
 * Where the operator requires nothing the list is empty, `overallStatus()` answers `not_required`, and the word is
 * the seller's own: a `Rule::in([])` there would refuse every submission instead.
 *
 * Both surfaces are driven here because they are one screen in two clients, and only one of them had a form at all.
 */
class AKycDocumentIsFiledUnderATypeTheGateCanReadTest extends VendorPanelTestCase
{
    private const API_TOKEN = 'kyc-seller-token-that-is-longer-than-thirty-characters';

    private SellerVerificationService $verification;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('sellers', static function (Blueprint $table): void {
            $table->text('auth_token')->nullable();
        });
        DB::table('sellers')->where('id', self::SELLER)->update(['auth_token' => self::API_TOKEN]);

        // No migration in this repository: the table comes from the installation dump, and
        // SellerVerificationService guards every read on Schema::hasTable(). The columns are the model's own
        // fillable list and its casts (App\Models\SellerVerificationDocument).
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

        $this->verification = app(SellerVerificationService::class);
    }

    // ---- what the gate can read, and what it cannot ----

    public function test_a_document_filed_under_a_word_the_required_list_does_not_name_can_never_make_a_seller_verified(): void
    {
        $this->approveDocument(type: 'Identity');
        $this->approveDocument(type: 'Business License');

        $this->assertSame(SellerVerificationService::STATUS_UNVERIFIED, $this->verification->overallStatus(self::SELLER));
        $this->assertFalse($this->verification->isVerified(self::SELLER));
    }

    public function test_the_same_two_documents_filed_under_the_required_words_make_the_seller_verified(): void
    {
        $this->approveDocument(type: 'identity');
        $this->approveDocument(type: 'business_license');

        $this->assertSame(SellerVerificationService::STATUS_VERIFIED, $this->verification->overallStatus(self::SELLER));
        $this->assertTrue($this->verification->isVerified(self::SELLER));
    }

    // ---- the rule both surfaces ask ----

    public function test_the_rule_bounds_the_type_by_the_required_list(): void
    {
        $this->assertSame(
            ['required', 'string', 'max:60', 'in:"identity","business_license"'],
            $this->ruleAsStrings(),
        );
    }

    public function test_the_rule_follows_the_list_the_operator_configured(): void
    {
        $this->requireDocuments('national_id, commercial_register');

        $this->assertSame(
            ['required', 'string', 'max:60', 'in:"national_id","commercial_register"'],
            $this->ruleAsStrings(),
        );
    }

    public function test_where_the_operator_requires_nothing_the_rule_is_the_columns_width_alone(): void
    {
        $this->requireDocuments('');

        $this->assertSame(['required', 'string', 'max:60'], $this->ruleAsStrings());
    }

    // ---- the vendor panel ----

    public function test_the_vendor_panel_refuses_a_type_the_gate_cannot_read(): void
    {
        $response = $this->signInAs(self::SELLER)->from($this->screen())->post($this->screen(), ['document_type' => 'Identity']);

        $response->assertRedirect($this->screen());
        $response->assertSessionHasErrors('document_type');
        $this->assertSame(0, DB::table('seller_verification_documents')->count());
    }

    public function test_the_vendor_panel_still_files_a_required_type(): void
    {
        $response = $this->signInAs(self::SELLER)->from($this->screen())->post($this->screen(), [
            'document_type' => 'business_license',
            'document_number' => 'CR-1010101010',
        ]);

        $response->assertRedirect($this->screen());
        $response->assertSessionHasNoErrors();
        $this->assertSame(
            ['seller_id' => self::SELLER, 'document_type' => 'business_license', 'document_number' => 'CR-1010101010', 'status' => 'pending'],
            $this->storedDocument(),
        );
    }

    public function test_the_vendor_panel_takes_the_sellers_own_word_where_nothing_is_required(): void
    {
        $this->requireDocuments('');

        $response = $this->signInAs(self::SELLER)->from($this->screen())->post($this->screen(), ['document_type' => 'whatever_this_market_calls_it']);

        $response->assertSessionHasNoErrors();
        $this->assertSame('whatever_this_market_calls_it', DB::table('seller_verification_documents')->value('document_type'));
    }

    public function test_the_vendor_panel_still_bounds_the_length_where_nothing_is_required(): void
    {
        $this->requireDocuments('');

        $response = $this->signInAs(self::SELLER)->from($this->screen())->post($this->screen(), ['document_type' => str_repeat('a', 61)]);

        $response->assertSessionHasErrors('document_type');
        $this->assertSame(0, DB::table('seller_verification_documents')->count());
    }

    // ---- the form the seller is shown ----

    public function test_the_form_offers_the_required_list_rather_than_suggesting_it(): void
    {
        $response = $this->signInAs(self::SELLER)->get($this->screen());

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('<select class="form-control" id="doc-type" name="document_type" required>', $html);
        $this->assertStringContainsString('<option value="identity">', $html);
        $this->assertStringContainsString('<option value="business_license">', $html);
        $this->assertStringNotContainsString('<datalist', $html);
    }

    public function test_the_form_keeps_the_free_text_box_where_nothing_is_required(): void
    {
        $this->requireDocuments('');

        $response = $this->signInAs(self::SELLER)->get($this->screen());

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringNotContainsString('<select class="form-control" id="doc-type"', $html);
        $this->assertStringContainsString('name="document_type" required maxlength="60"', $html);
    }

    // ---- the seller app ----

    public function test_the_seller_app_refuses_a_type_the_gate_cannot_read(): void
    {
        $response = $this->submitThroughTheApp(['document_type' => 'Identity']);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['document_type'], array_column($response->json('errors'), 'code'));
        $this->assertSame(0, DB::table('seller_verification_documents')->count());
    }

    public function test_the_seller_app_still_files_a_required_type(): void
    {
        $response = $this->submitThroughTheApp(['document_type' => 'identity', 'document_number' => 'ID-2020202020']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            ['seller_id' => self::SELLER, 'document_type' => 'identity', 'document_number' => 'ID-2020202020', 'status' => 'pending'],
            $this->storedDocument(),
        );
    }

    public function test_the_seller_app_takes_the_sellers_own_word_where_nothing_is_required(): void
    {
        $this->requireDocuments('');

        $response = $this->submitThroughTheApp(['document_type' => 'whatever_this_market_calls_it']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('whatever_this_market_calls_it', DB::table('seller_verification_documents')->value('document_type'));
    }

    public function test_the_seller_app_follows_the_list_the_operator_configured(): void
    {
        $this->requireDocuments('national_id, commercial_register');

        $this->assertSame(403, $this->submitThroughTheApp(['document_type' => 'identity'])->getStatusCode());
        $this->assertSame(200, $this->submitThroughTheApp(['document_type' => 'commercial_register'])->getStatusCode());
        $this->assertSame('commercial_register', DB::table('seller_verification_documents')->value('document_type'));
    }

    // ---- helpers ----

    private function screen(): string
    {
        return route('vendor.business-settings.seller-verification.index');
    }

    /** @param array<string, mixed> $data */
    private function submitThroughTheApp(array $data): TestResponse
    {
        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer ' . self::API_TOKEN])
            ->json('POST', '/api/v3/seller/seller-center/verification/submit', $data);
    }

    /** @return list<string> the rule as a reader of either validator would see it */
    private function ruleAsStrings(): array
    {
        return array_map(
            static fn (mixed $rule): string => (string) $rule,
            app(SellerVerificationService::class)->documentTypeRule(),
        );
    }

    private function requireDocuments(string $list): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'kyc_required_documents'], ['value' => $list, 'created_at' => now(), 'updated_at' => now()]);
        clearWebConfigCacheKeys();
    }

    private function approveDocument(string $type): void
    {
        DB::table('seller_verification_documents')->insert([
            'seller_id' => self::SELLER, 'document_type' => $type, 'status' => SellerVerificationDocument::STATUS_APPROVED,
            'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{seller_id: int, document_type: string, document_number: string|null, status: string} */
    private function storedDocument(): array
    {
        $row = DB::table('seller_verification_documents')->orderByDesc('id')->first();

        return [
            'seller_id' => (int) $row->seller_id, 'document_type' => $row->document_type,
            'document_number' => $row->document_number, 'status' => $row->status,
        ];
    }
}
