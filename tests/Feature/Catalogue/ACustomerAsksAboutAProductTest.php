<?php

namespace Tests\Feature\Catalogue;

use App\Events\ChattingEvent;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\ProductQuestion;
use App\Services\Catalogue\ProductQuestions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A customer asks about a product, whoever sells it answers, the shop approves, and only then somebody else reads it. */
class ACustomerAsksAboutAProductTest extends TestCase
{
    use OpensTheWholeShop;

    private const QUESTION = 'Is it for dry skin?';
    private const ANSWER = 'Yes, twice a day.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        DB::table('product_questions')->delete();
        DB::table('chattings')->delete();
        $this->turn(on: true);
        Event::fake([ChattingEvent::class]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function turn(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => ProductQuestions::SETTING], ['value' => $on ? '1' : '0']);
        Cache::flush();
    }

    private function asked(int $productId = WholeShop::PRODUCT, string $status = ProductQuestion::WAITING, ?string $answer = null): ProductQuestion
    {
        return ProductQuestion::query()->create([
            'product_id' => $productId, 'customer_id' => WholeShop::CUSTOMER_ID, 'question' => self::QUESTION, 'status' => $status, 'answer' => $answer,
            'answered_by' => $answer === null ? null : 'seller', 'answered_by_id' => $answer === null ? null : WholeShop::SHOP_ID, 'answered_at' => $answer === null ? null : now(),
        ]);
    }

    private function asAdmin(): self
    {
        return $this->flushHeaders()->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    private function listInTheApp(): array
    {
        return $this->flushHeaders()->getJson('/api/v1/products/questions/' . WholeShop::PRODUCT . '?guest_id=' . WholeShop::GUEST_ID)->assertOk()->json();
    }

    public function test_a_question_reaches_the_inbox_of_who_sells_it_and_nobody_else_reads_it_yet(): void
    {
        $this->signIn();
        $this->postJson('/api/v1/products/questions/' . WholeShop::PRODUCT, ['question' => self::QUESTION])->assertOk();
        $this->post('/product-questions/' . WholeShop::IN_HOUSE_PRODUCT, ['question' => self::QUESTION])->assertRedirect();

        $this->assertSame([ProductQuestion::WAITING, ProductQuestion::WAITING], ProductQuestion::query()->pluck('status')->all());
        $letters = DB::table('chattings')->orderBy('id')->get();
        $this->assertSame([WholeShop::SHOP_ID, null], $letters->pluck('seller_id')->all());
        $this->assertSame(['seller', 'admin'], $letters->pluck('notification_receiver')->all());
        $this->assertStringContainsString(self::QUESTION, $letters[0]->message);
        Event::assertDispatchedTimes(ChattingEvent::class, 1);
        $this->assertSame(0, $this->listInTheApp()['total_size']);
    }

    public function test_a_guest_does_not_ask_and_an_empty_question_is_refused(): void
    {
        $this->postJson('/api/v1/products/questions/' . WholeShop::PRODUCT, ['question' => self::QUESTION])->assertUnauthorized();
        $this->post('/product-questions/' . WholeShop::PRODUCT, ['question' => self::QUESTION])->assertRedirect(route('customer.auth.login'));
        $this->signIn();
        $this->postJson('/api/v1/products/questions/' . WholeShop::PRODUCT, ['question' => ' '])->assertForbidden()->assertJsonPath('errors.0.code', 'question');
        $this->assertSame(0, ProductQuestion::query()->count());
    }

    public function test_the_answer_of_a_seller_waits_until_the_shop_approved_it(): void
    {
        $question = $this->asked();
        $answers = '/api/v3/seller/product-questions';
        $this->withToken(WholeShop::OTHER_SHOP_TOKEN)->postJson("$answers/$question->id", ['answer' => self::ANSWER])->assertNotFound();
        $this->assertSame(0, $this->withToken(WholeShop::OTHER_SHOP_TOKEN)->getJson($answers)->assertOk()->json('total_size'));
        $this->withToken(WholeShop::SHOP_TOKEN)->postJson("$answers/$question->id", ['answer' => self::ANSWER])->assertOk()->assertJsonPath('question.status', ProductQuestion::ANSWERED);
        $this->assertSame(1, $this->withToken(WholeShop::SHOP_TOKEN)->getJson("$answers?status=answered")->assertOk()->json('counts.answered'));
        $this->assertSame([], $this->listInTheApp()['questions']);
        $this->assertSame(0, DB::table('chattings')->count());

        $this->asAdmin()->post("/admin/reviews/questions/$question->id/show", ['answer' => self::ANSWER])->assertRedirect();

        $this->assertSame([ProductQuestion::SHOWN, 'seller'], [$question->refresh()->status, $question->answered_by]);
        $told = DB::table('chattings')->sole();
        $this->assertSame([WholeShop::SHOP_ID, WholeShop::CUSTOMER_ID, 'customer'], [$told->seller_id, $told->user_id, $told->notification_receiver]);
        $this->assertStringContainsString(self::ANSWER, $told->message);

        $this->post("/admin/reviews/questions/$question->id/show", ['answer' => 'Once a day.'])->assertRedirect();
        $this->assertSame('admin', $question->refresh()->answered_by);
        $this->assertSame(1, DB::table('chattings')->count());
    }

    public function test_what_is_shown_is_read_in_the_app_and_on_the_page_without_who_asked(): void
    {
        $this->asked(status: ProductQuestion::SHOWN, answer: self::ANSWER);
        $this->asked(status: ProductQuestion::HIDDEN, answer: 'A hidden answer');

        $told = $this->listInTheApp();
        $this->assertSame([1, self::QUESTION, self::ANSWER], [$told['total_size'], $told['questions'][0]['question'], $told['questions'][0]['answer']]);
        $this->assertSame(['id', 'question', 'asked_at', 'answer', 'answered_by', 'answered_at'], array_keys($told['questions'][0]));
        $this->get('/product/lamp-' . WholeShop::PRODUCT)->assertOk()->assertSee('href="#questions"', false)->assertSee('"@type":"FAQPage"', false)->assertSee(self::ANSWER)->assertDontSee('A hidden answer');
    }

    public function test_off_nothing_is_asked_or_shown(): void
    {
        $this->asked(status: ProductQuestion::SHOWN, answer: self::ANSWER);
        $this->turn(on: false);
        $this->signIn();

        $this->getJson('/api/v1/products/questions/' . WholeShop::PRODUCT . '?guest_id=' . WholeShop::GUEST_ID)->assertNotFound();
        $this->postJson('/api/v1/products/questions/' . WholeShop::PRODUCT, ['question' => self::QUESTION])->assertNotFound();
        $this->post('/product-questions/' . WholeShop::PRODUCT, ['question' => self::QUESTION])->assertNotFound();
        $this->get('/product/lamp-' . WholeShop::PRODUCT)->assertOk()->assertDontSee('href="#questions"', false)->assertDontSee('FAQPage', false);
    }

    public function test_the_shop_reads_every_question_and_hides_one(): void
    {
        $question = $this->asked(status: ProductQuestion::ANSWERED, answer: self::ANSWER);

        $this->asAdmin()->get('/admin/reviews/questions?status=answered')->assertOk()->assertSee(self::QUESTION)->assertSee(self::ANSWER);
        $this->post("/admin/reviews/questions/$question->id/hide")->assertRedirect();
        $this->assertSame(ProductQuestion::HIDDEN, $question->refresh()->status);
    }
}
