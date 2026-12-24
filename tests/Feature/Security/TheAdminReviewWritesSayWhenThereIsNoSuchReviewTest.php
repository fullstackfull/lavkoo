<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The two review writes of the admin panel (/admin/reviews/status and /admin/reviews/add-review-reply), through the real `admin` guard, the real
 * `module:people` permission and the real `ScopeMarketplaceToStaffCountries` the controller registers for itself.
 *
 * Both writes took the review id out of the form and used it without ever asking whether a review of that id is there:
 *
 *   updateStatus     called `update($id, $data)` and then answered `status` 1 with `review_status_updated.` whatever came of it. On `main` that
 *                    repository method was `find($id)->update($data)`, so an id with no row behind it was a fatal -- a warning on null raised as an
 *                    ErrorException, which is a 500; round 24's repository pass (c1ec3601) made it return false instead, which turned the 500 into
 *                    the quieter half of the same defect: the operator is told the review was published and nothing was.
 *   addReviewReply   called `updateOrInsert(params: ['review_id' => $request['review_id'], ...])`, and `ReviewReplyRepository::updateOrInsert()`
 *                    runs the statement and answers a hard-coded `true`. There is no foreign key on `review_replies.review_id`, so a posted id that
 *                    matches no review INSERTS a reply row keyed to nothing, and the operator is redirected with no word either way.
 *
 * The vendor twin (Vendor\ReviewController) reads the row first -- `getOwnReview()`, which is `getFirstWhereHas()` over the seller's own products --
 * and refuses with `review_not_found`, which has text in all seven locales. That is the word and the shape this fix takes.
 *
 * The switch's refusal is 200 with `status` 0 rather than the vendor's 404, because that is the contract the panel's `.no-reload-form` forms share:
 * when they were written, both shipped handlers of that class (public/assets/new/back-end/js/custom.js, public/assets/backend/admin/js/custom.js) had
 * a `success` callback and nothing else, so a non-2xx answer showed the operator nothing at all -- and `status` 0 was painted the same green as a
 * success. The 200 stays; the handler now reads `status` and has an `error` branch, and `tests/Unit/Ci/EveryPanelFormHandlerReadsTheAnswerItShowsTest`
 * keeps it that way. The vendor's form carries no JS handler in the tree, so the browser navigates to its answer and the 404 is read there.
 *
 * `$request->ajax()` is the `X-Requested-With` header, which is what jQuery sends and what a plain form submit does not, so both branches are driven.
 *
 * Measured and left alone: `review_status_updated.` has text in all seven locales and the vendor's `review_status_updated_successfully.` in none, so
 * the two sides of the success sentence differ and the ADMIN's is the one with text. That is a wording decision for the owner, not a free move, and
 * nothing here repoints either of them.
 */
class TheAdminReviewWritesSayWhenThereIsNoSuchReviewTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const HIDDEN_REVIEW = 100;
    private const PUBLISHED_REVIEW = 200;
    private const NO_SUCH_REVIEW = 987654;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();

        Schema::create('review_replies', static function (Blueprint $table): void {
            $table->id();
            $table->integer('review_id');
            $table->integer('added_by_id')->nullable();
            $table->string('added_by');
            $table->text('reply_text')->nullable();
            $table->timestamps();
        });

        DB::table('reviews')->insert([
            ['id' => self::HIDDEN_REVIEW, 'product_id' => 10, 'customer_id' => 7, 'status' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => self::PUBLISHED_REVIEW, 'product_id' => 10, 'customer_id' => 8, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // The request middleware of the shell needs the installation database, which this test does not build; the guards under test do not.
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class,
            MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class,
        ]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the publish switch ----

    public function test_the_switch_refuses_a_review_that_is_not_there_over_ajax(): void
    {
        $response = $this->withHeaders(self::AJAX)->postJson(route('admin.reviews.status'), ['id' => self::NO_SUCH_REVIEW, 'status' => 1]);

        $response->assertOk()->assertJson(['status' => 0, 'message' => translate('review_not_found')]);
        $this->assertSame(2, DB::table('reviews')->count());
        $this->assertSame([0, 1], [$this->statusOf(self::HIDDEN_REVIEW), $this->statusOf(self::PUBLISHED_REVIEW)]);
    }

    public function test_the_switch_refuses_a_review_that_is_not_there_on_a_plain_form_submit(): void
    {
        $response = $this->post(route('admin.reviews.status'), ['id' => self::NO_SUCH_REVIEW, 'status' => 1]);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
    }

    public function test_the_switch_still_publishes_and_hides_a_review_that_is_there(): void
    {
        $this->withHeaders(self::AJAX)->postJson(route('admin.reviews.status'), ['id' => self::HIDDEN_REVIEW, 'status' => 1])
            ->assertOk()->assertJson(['status' => 1]);
        $this->assertSame(1, $this->statusOf(self::HIDDEN_REVIEW));

        $this->withHeaders(self::AJAX)->postJson(route('admin.reviews.status'), ['id' => self::PUBLISHED_REVIEW])
            ->assertOk()->assertJson(['status' => 1]);
        $this->assertSame(0, $this->statusOf(self::PUBLISHED_REVIEW));
    }

    // ---- the reply ----

    public function test_the_reply_refuses_a_review_that_is_not_there(): void
    {
        $response = $this->post(route('admin.reviews.add-review-reply'), ['review_id' => self::NO_SUCH_REVIEW, 'reply_text' => 'Answering nothing']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    public function test_the_reply_refuses_a_form_that_names_no_review_at_all(): void
    {
        $response = $this->post(route('admin.reviews.add-review-reply'), ['reply_text' => 'Answering nothing']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    public function test_the_reply_is_still_refused_when_nothing_is_written_in_it(): void
    {
        $response = $this->post(route('admin.reviews.add-review-reply'), ['review_id' => self::HIDDEN_REVIEW, 'reply_text' => '']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    /** `attachments` is posted by no form, stored in no column and named nowhere else, so `required_without_all:attachments` was a rule anyone could switch off. */
    public function test_the_reply_cannot_be_emptied_by_naming_an_attachment_no_form_posts(): void
    {
        $response = $this->post(route('admin.reviews.add-review-reply'), ['review_id' => self::HIDDEN_REVIEW, 'reply_text' => '', 'attachments' => 'anything']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    public function test_the_reply_still_lands_on_a_review_that_is_there(): void
    {
        $this->post(route('admin.reviews.add-review-reply'), ['review_id' => self::HIDDEN_REVIEW, 'reply_text' => 'Thank you for telling us'])->assertRedirect();

        $replies = DB::table('review_replies')->get();
        $this->assertCount(1, $replies);
        $this->assertSame(
            ['review_id' => self::HIDDEN_REVIEW, 'added_by' => 'admin', 'added_by_id' => 1, 'reply_text' => 'Thank you for telling us'],
            ['review_id' => (int) $replies[0]->review_id, 'added_by' => $replies[0]->added_by, 'added_by_id' => (int) $replies[0]->added_by_id, 'reply_text' => $replies[0]->reply_text],
        );
    }

    public function test_a_second_reply_from_the_operator_replaces_the_first(): void
    {
        $this->post(route('admin.reviews.add-review-reply'), ['review_id' => self::HIDDEN_REVIEW, 'reply_text' => 'Thank you'])->assertRedirect();
        $this->post(route('admin.reviews.add-review-reply'), ['review_id' => self::HIDDEN_REVIEW, 'reply_text' => 'Thank you very much'])->assertRedirect();

        $this->assertSame(1, DB::table('review_replies')->count());
        $this->assertSame('Thank you very much', DB::table('review_replies')->where('review_id', self::HIDDEN_REVIEW)->value('reply_text'));
    }

    private function statusOf(int $reviewId): int
    {
        return (int) DB::table('reviews')->where('id', $reviewId)->value('status');
    }

    private function toastTypes(): array
    {
        return array_column(array: session(key: 'laravel-toaster-magic::messages', default: []), column_key: 'type');
    }
}
