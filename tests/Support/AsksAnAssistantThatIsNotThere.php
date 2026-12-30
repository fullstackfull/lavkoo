<?php

namespace Tests\Support;

use App\Models\Admin;
use App\Models\Seller;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AI\AIProviders\OpenAIProvider;
use Modules\AI\app\Models\AISetting;

/** The tables of the writing assistant and a provider that answers what a test tells it to. Nothing is asked of a real one. */
trait AsksAnAssistantThatIsNotThere
{
    /** @var array<int, array{request: \Psr\Http\Message\RequestInterface}> */
    protected array $asked = [];

    /** @param array<string, mixed> $limits */
    protected function anAssistant(array $limits = []): void
    {
        foreach (['ai_settings', 'ai_setting_logs'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (glob(base_path('Modules/AI/database/migrations/*.php')) as $migration) {
            (require $migration)->up();
        }
        AISetting::create($limits + [
            'ai_name' => 'OpenAI', 'api_key' => 'a-key-of-nobody', 'organization_id' => 'nobody', 'status' => 1,
            'generate_limit' => 100, 'image_upload_limit' => 100, 'customer_generate_limit' => 100, 'customer_image_upload_limit' => 100,
        ]);
        Cache::flush();
    }

    /** @param string|int ...$answers the text of each answer in turn, or the status of a failure */
    protected function theAssistantAnswers(string|int ...$answers): void
    {
        $this->asked = [];
        $handlers = HandlerStack::create(new MockHandler(array_map(static fn (string|int $answer): Response => is_int($answer)
            ? new Response($answer, ['Content-Type' => 'application/json'], json_encode(['error' => ['message' => 'no', 'type' => 'server_error', 'code' => null]]))
            : new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'x', 'object' => 'chat.completion', 'created' => 1, 'model' => 'x', 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $answer], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2]])), $answers)));
        $handlers->push(Middleware::history($this->asked));
        $this->app->instance(OpenAIProvider::class, new OpenAIProvider(new Client(['handler' => $handlers])));
    }

    /** @return array<int, array<string, mixed>> what the provider was handed, the words first */
    protected function whatWasAsked(): array
    {
        return json_decode((string) end($this->asked)['request']->getBody(), true)['messages'][0]['content'];
    }

    protected function signedIn(string $as, int $id): void
    {
        Auth::forgetGuards();
        $model = ['admin' => Admin::class, 'seller' => Seller::class, 'customer' => User::class][$as];
        Auth::guard($as)->setUser((new $model())->forceFill(['id' => $id]));
    }

    protected function counted(string $kind, int $id): int
    {
        return (int) DB::table('ai_setting_logs')->where(['actor_type' => $kind, 'seller_id' => $id, 'month' => now()->format('Y-m')])->value('total_generated_count');
    }
}
