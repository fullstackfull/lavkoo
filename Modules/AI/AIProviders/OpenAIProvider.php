<?php

namespace Modules\AI\AIProviders;

use GuzzleHttp\Client;
use Modules\AI\app\Contracts\AIProviderInterface;
use Modules\AI\app\Exceptions\AIProviderException;
use OpenAI;
use Psr\Http\Client\ClientInterface;
use TypeError;

class OpenAIProvider implements AIProviderInterface
{
    /** What a text is written with while the operator has chosen nothing. */
    public const DEFAULT_MODEL = 'gpt-4o';

    public const DEFAULT_TEMPERATURE = 0.3;

    /** A long text with a picture takes the model most of a minute; the client on its own waits for ever, and a person of the office with it. */
    private const SECONDS_TO_ANSWER = 90;

    private const SECONDS_TO_REACH = 10;

    protected string $apiKey;
    protected ?string $organization;

    private string $model = self::DEFAULT_MODEL;

    private float $temperature = self::DEFAULT_TEMPERATURE;

    public function __construct(private readonly ?ClientInterface $httpClient = null)
    {
    }

    public function getName(): string
    {
        return 'OpenAI';
    }

    public function setApiKey($apikey): void
    {
        $this->apiKey = $apikey;
    }

    public function setOrganization($organization): void
    {
        $this->organization = $organization;
    }

    /** The model and the temperature the operator chose; what was left empty keeps the shipped one. */
    public function writeWith(?string $model, float|string|null $temperature): void
    {
        $this->model = $model ?: self::DEFAULT_MODEL;
        $this->temperature = $temperature !== null ? (float) $temperature : self::DEFAULT_TEMPERATURE;
    }

    public function generate(string $prompt, ?string $imageUrl = null, array $options = []): string
    {
        $client = OpenAI::factory()->withApiKey($this->apiKey)->withOrganization($this->organization)
            ->withHttpClient($this->httpClient ?? self::clientWithALimit())->make();
        $content = [['type' => 'text', 'text' => $prompt]];
        if (!empty($imageUrl)) {
            $content[] = [
                'type' => 'image_url',
                'image_url' => ['url' => $imageUrl],
            ];
        }
        try {
            $response = $client->chat()->create([
                'model' => $this->model,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $content,
                    ],
                ],
                'temperature' => $this->temperature,
            ]);

            return $response->choices[0]->message->content;
        } catch (TypeError) {
            // The library builds its objects from the answer without looking at it, and an answer of another shape stops it with an error no caller catches.
            throw new AIProviderException('The AI provider gave an answer that cannot be read.');
        }
    }

    public static function clientWithALimit(): Client
    {
        return new Client(['connect_timeout' => self::SECONDS_TO_REACH, 'timeout' => self::SECONDS_TO_ANSWER]);
    }
}
