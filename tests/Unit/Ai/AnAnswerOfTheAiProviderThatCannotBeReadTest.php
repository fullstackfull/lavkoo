<?php

namespace Tests\Unit\Ai;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Modules\AI\AIProviders\OpenAIProvider;
use Modules\AI\app\Exceptions\AIProviderException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/** The office asks a provider for a text and waits: not for ever, and an answer of another shape is a refusal and no crash. */
class AnAnswerOfTheAiProviderThatCannotBeReadTest extends TestCase
{
    /** @return array<string, array{array<mixed>}> */
    public static function oddAnswers(): array
    {
        $answer = ['id' => 'c1', 'object' => 'chat.completion', 'created' => 1, 'model' => 'gpt-4o', 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => null], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2]];

        return ['no text in it' => [$answer], 'no list of choices' => [['choices' => 'none'] + $answer]];
    }

    #[DataProvider('oddAnswers')]
    public function test_it_is_a_refusal_the_pages_know(array $answer): void
    {
        $this->expectException(AIProviderException::class);

        $this->providerThatHears($answer)->generate('A name for a comb');
    }

    public function test_the_text_is_what_the_provider_wrote(): void
    {
        $answer = self::oddAnswers()['no text in it'][0];
        $answer['choices'][0]['message']['content'] = 'Wooden comb';

        $this->assertSame('Wooden comb', $this->providerThatHears($answer)->generate('A name for a comb'));
    }

    public function test_nobody_waits_for_it_without_an_end(): void
    {
        $settings = (new ReflectionProperty(Client::class, 'config'))->getValue(OpenAIProvider::clientWithALimit());

        $this->assertSame([10, 90], [$settings['connect_timeout'], $settings['timeout']]);
    }

    private function providerThatHears(array $answer): OpenAIProvider
    {
        $provider = new OpenAIProvider(new Client(['handler' => HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode($answer))]))]));
        $provider->setApiKey('sk-test');
        $provider->setOrganization(null);

        return $provider;
    }
}
