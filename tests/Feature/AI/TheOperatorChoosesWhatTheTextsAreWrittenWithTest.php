<?php

namespace Tests\Feature\AI;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\AI\AIProviders\AIProviderManager;
use Modules\AI\AIProviders\OpenAIProvider;
use Modules\AI\app\Http\Controllers\Admin\AISettingController;
use Modules\AI\app\Http\Requests\AISettingRequest;
use Modules\AI\app\Models\AISetting;
use Tests\TestCase;

/** The model and the temperature a shop chose for its texts were fields of its settings; a shop that never chose keeps being written for as before. */
class TheOperatorChoosesWhatTheTextsAreWrittenWithTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('ai_settings');
        foreach (glob(base_path('Modules/AI/database/migrations/*ai_settings_table.php')) as $migration) {
            (require $migration)->up();
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ai_settings');

        parent::tearDown();
    }

    public function test_what_was_chosen_is_kept_and_sent(): void
    {
        $this->save(['model' => 'gpt-4o-mini', 'temperature' => '0.7']);

        $sent = $this->whatIsSent();

        $this->assertSame(['gpt-4o-mini', 0.7], [$sent['model'], $sent['temperature']]);
        $this->assertSame('a-key-of-nobody', AISetting::first()->api_key);
    }

    public function test_a_temperature_of_nought_is_a_choice(): void
    {
        $this->save(['model' => '', 'temperature' => '0']);

        $this->assertEquals([OpenAIProvider::DEFAULT_MODEL, 0], [$this->whatIsSent()['model'], $this->whatIsSent()['temperature']]);
    }

    public function test_a_shop_that_chose_nothing_is_written_for_as_before(): void
    {
        $this->save([]);

        $sent = $this->whatIsSent();

        $this->assertSame(['gpt-4o', 0.3], [$sent['model'], $sent['temperature']]);
    }

    private function save(array $chosen): void
    {
        app(AISettingController::class)->store(AISettingRequest::create('/', 'POST', $chosen + ['api_key' => 'a-key-of-nobody', 'organization_id' => 'org-of-nobody', 'status' => 1]));
    }

    /** @return array<string, mixed> the body of the request the provider is asked with */
    private function whatIsSent(): array
    {
        $asked = [];
        $answer = ['id' => 'x', 'object' => 'chat.completion', 'created' => 1, 'model' => 'x', 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Night care'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2]];
        $handlers = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode($answer))]));
        $handlers->push(Middleware::history($asked));
        $provider = (new AIProviderManager([new OpenAIProvider(new Client(['handler' => $handlers]))]))->getAvailableProviderObject();

        $this->assertSame('Night care', $provider->generate('Write a title'));

        return json_decode((string) $asked[0]['request']->getBody(), true);
    }
}
