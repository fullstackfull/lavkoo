<?php

namespace Tests\Feature\AdminPanel;

use App\Http\Controllers\Admin\HelpAndSupport\HelpTopicController;
use App\Http\Controllers\Admin\Settings\SocialMediaSettingsController;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Requests\Admin\HelpTopicAddRequest;
use App\Http\Requests\Admin\SocialMediaRequest;
use App\Repositories\HelpTopicRepository;
use App\Services\FeaturesSectionService;
use App\Services\SocialMediaService;
use App\Services\Staff\AdminStepUp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsBusinessPages;
use Tests\TestCase;

/** The questions, the marks at the foot, the promises and the pages of the shop: what an operator writes there stays, and customers see what he was told they see. */
class ThePagesOfTheShopKeepWhatWasWrittenTest extends TestCase
{
    use BuildsBusinessPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBusinessPageTables();
        Schema::dropIfExists('help_topics');
        Schema::create('help_topics', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('default');
            $table->text('question')->nullable();
            $table->text('answer')->nullable();
            $table->integer('ranking')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::dropIfExists('social_medias');
        Schema::create('social_medias', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('link');
            $table->string('icon')->nullable();
            $table->integer('active_status')->nullable();
            $table->boolean('status')->nullable();
            $table->timestamps();
        });
        Cache::flush();
    }

    public function test_a_question_that_is_changed_stays_with_the_customers(): void
    {
        $question = DB::table('help_topics')->insertGetId(['question' => 'Where is my order?', 'answer' => 'On its way', 'status' => 1]);

        app(HelpTopicController::class)->update(HelpTopicAddRequest::create('/', 'POST', ['question' => 'Where is my parcel?', 'answer' => 'On its way', 'ranking' => 2]), $question);

        $this->assertSame(['Where is my parcel?', 1], [DB::table('help_topics')->value('question'), (int) DB::table('help_topics')->value('status')]);
    }

    public function test_a_question_that_was_changed_or_deleted_is_not_answered_from_the_store_of_before(): void
    {
        $questions = app(HelpTopicRepository::class);
        $question = DB::table('help_topics')->insertGetId(['question' => 'Before', 'answer' => 'A', 'status' => 1]);

        foreach (['update' => fn () => $questions->update(id: $question, data: ['question' => 'After']), 'delete' => fn () => $questions->delete(params: ['id' => $question])] as $act => $does) {
            Cache::put(CACHE_HELP_TOPICS_TABLE, 'of before');
            $does();
            $this->assertNull(Cache::get(CACHE_HELP_TOPICS_TABLE), $act);
        }
    }

    public function test_a_new_mark_is_shown_and_one_put_out_stays_in_the_list(): void
    {
        $controller = app(SocialMediaSettingsController::class);
        $controller->add(SocialMediaRequest::create('/', 'POST', ['name' => 'instagram', 'link' => 'https://example.test/lavkoo']), app(SocialMediaService::class));
        $this->assertSame([1, 1], [(int) DB::table('social_medias')->value('status'), (int) DB::table('social_medias')->value('active_status')]);

        $controller->updateStatus(Request::create('/', 'POST', ['id' => DB::table('social_medias')->value('id')]));
        $this->assertSame([1, 0], [(int) DB::table('social_medias')->value('status'), DB::table('social_medias')->value('active_status')]);
    }

    public function test_a_promise_nobody_reworded_keeps_its_key_and_one_card_alone_is_taken_away(): void
    {
        $service = app(FeaturesSectionService::class);
        $kept = (object) ['value' => json_encode([['item' => 'return_policy', 'title' => 'return_policy', 'image' => '', 'status' => 1]])];
        $titleAfter = fn (string $sent): string => $service->getReliabilityUpdateData(request: Request::create('/', 'POST', ['item_1' => 'return_policy', 'title_1' => $sent, 'status_1' => 1]), data: $kept)[0]['title'];

        $this->assertSame('return_policy', $titleAfter($service->saidOf(title: 'return_policy')));
        $this->assertSame('Thirty days to return', $titleAfter('Thirty days to return'));

        $cards = (object) ['value' => json_encode([['title' => 'Pick up', 'subtitle' => 'From the shop', 'icon' => null], ['title' => 'Pick up', 'subtitle' => 'From a locker', 'icon' => null]])];
        $left = $service->getDeleteData(request: Request::create('/', 'POST', ['title' => 'Pick up', 'subtitle' => 'From a locker']), data: $cards);
        $this->assertSame(['From the shop'], array_column($left, 'subtitle'));
    }

    public function test_a_forgotten_password_brings_the_written_page_back_and_nothing_else(): void
    {
        config(['gcc.staff.step_up.enabled' => true]);
        $request = Request::create('/', 'POST', ['title' => 'Our story', 'description' => 'It began in 2020', 'secret_key' => 'not to be kept', AdminStepUp::PASSWORD_FIELD => '']);
        $request->setLaravelSession(session()->driver());

        app(EnsureAdminStepUp::class)->handle($request, fn () => $this->fail('the act went through'));

        $this->assertSame(['title' => 'Our story', 'description' => 'It began in 2020'], session()->getOldInput());
    }
}
