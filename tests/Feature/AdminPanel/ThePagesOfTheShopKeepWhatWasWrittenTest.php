<?php

namespace Tests\Feature\AdminPanel;

use App\Http\Controllers\Admin\HelpAndSupport\HelpTopicController;
use App\Http\Controllers\Admin\Settings\SocialMediaSettingsController;
use App\Http\Controllers\Admin\Settings\VendorRegistrationReasonController;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Requests\Admin\HelpTopicAddRequest;
use App\Http\Requests\Admin\SocialMediaRequest;
use App\Http\Requests\Admin\VendorRegistrationReasonRequest;
use App\Http\Requests\DownloadAppUpdateSectionRequest;
use App\Repositories\HelpTopicRepository;
use App\Repositories\VendorRegistrationReasonRepository;
use App\Services\FeaturesSectionService;
use App\Services\SocialMediaService;
use App\Services\Staff\AdminStepUp;
use App\Services\VendorRegistrationSettingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\BuildsBusinessPages;
use Tests\TestCase;

/** The questions, the marks at the foot, the promises, the pages of the shop and the one that invites sellers: what an operator writes there stays, and customers see what he was told they see. */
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

    public function test_a_reason_that_is_changed_stays_with_the_sellers_and_they_read_place_one_first(): void
    {
        Schema::create('vendor_registration_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->tinyInteger('priority')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('vendor_registration_reasons')->insert([['id' => 1, 'title' => 'Second', 'priority' => 2, 'status' => 1], ['id' => 2, 'title' => 'First', 'priority' => 1, 'status' => 1]]);

        app(VendorRegistrationReasonController::class)->update(VendorRegistrationReasonRequest::create('/', 'POST', ['id' => 1, 'title' => 'Still second', 'description' => 'Paid weekly', 'priority' => 2]));

        $read = app(VendorRegistrationReasonRepository::class)->getListWhere(orderBy: ['priority' => 'asc'], filters: ['status' => 1], dataLimit: 'all');
        $this->assertSame(['First', 'Still second'], $read->pluck('title')->all());
    }

    public function test_only_a_button_that_is_shown_needs_the_link_of_the_app_and_a_part_without_a_picture_keeps_none(): void
    {
        $refused = function (array $form): array {
            $request = DownloadAppUpdateSectionRequest::create('/', 'POST', ['section_type' => 'link_section', ...$form]);

            return Validator::make(data: $request->all(), rules: $request->rules())->errors()->keys();
        };
        $this->assertSame([], $refused(['download_google_app' => null, 'download_apple_app' => null]));
        $this->assertSame(['download_apple_app'], $refused(['download_google_app' => 'https://example.test/app', 'download_google_app_status' => 1, 'download_apple_app' => null, 'download_apple_app_status' => 1]));

        $service = app(VendorRegistrationSettingService::class);
        $kept = $service->getDownloadVendorAppUpdateData(request: Request::create('/', 'POST', ['section_type' => 'link_section', 'download_google_app' => null]), data: ['title' => 'In your pocket', 'download_google_app' => 'https://example.test/old', 'download_google_app_status' => 1]);
        $this->assertSame(['In your pocket', '', 0, null], [$kept['title'], $kept['download_google_app'], $kept['download_google_app_status'], $kept['image']]);
    }

    public function test_the_words_of_a_part_are_sent_under_the_names_the_server_reads(): void
    {
        $said = ['title' => 'Three steps', 'titleHelp' => '', 'titleMissing' => '', 'lines' => 'Ten minutes', 'linesMost' => 160, 'linesHelp' => '', 'linesMissing' => '', 'errors' => new ViewErrorBag()];
        $namesOn = function (array $of) use ($said): array {
            preg_match_all('/ name="([^"]+)"/', view('admin-views.business-settings.vendor-registration-setting.partial._words', [...$said, ...$of])->render(), $names);

            return $names[1];
        };

        $this->assertSame(['title', 'sub_title'], $namesOn([]));
        $this->assertSame(['section_2_title', 'section_2_description'], $namesOn(['titleField' => 'section_2_title', 'linesField' => 'section_2_description']));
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
