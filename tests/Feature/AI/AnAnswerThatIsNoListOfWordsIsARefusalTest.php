<?php

namespace Tests\Feature\AI;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use JsonException;
use Mockery;
use Modules\AI\app\Http\Controllers\Admin\Blog\AIBlogController;
use Modules\AI\app\Http\Requests\Blog\BlogSeoSectionRequest;
use Modules\AI\app\Http\Requests\Blog\BlogTitleRequest;
use Modules\AI\app\Http\Requests\Blog\BlogTitleSuggestionRequest;
use Modules\AI\app\Services\AIContentGeneratorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** An answer the shop cannot read was passed on as "nothing" and a success, and the key that asked for it kept turning. */
class AnAnswerThatIsNoListOfWordsIsARefusalTest extends TestCase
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
    }

    /** @return array<string, array{0: string, 1: class-string}> */
    public static function everyKeyOfAnArticle(): array
    {
        return [
            'its title' => ['titleAutoFill', BlogTitleRequest::class],
            'its words for a search engine' => ['seoSectionAutoFill', BlogSeoSectionRequest::class],
            'titles to choose from' => ['generateBlogTitleSuggestion', BlogTitleSuggestionRequest::class],
        ];
    }

    #[DataProvider('everyKeyOfAnArticle')]
    public function test_it_is_told_that_something_went_wrong(string $key, string $request): void
    {
        Exceptions::fake();

        $answer = $this->controllerAnswered('Here is a title: Night care')->{$key}(new $request(query: ['title' => 'Night care', 'langCode' => 'en']));

        $this->assertSame(500, $answer->getStatusCode());
        $this->assertSame(translate('something_went_wrong'), $answer->getData(assoc: true)['message']);
        Exceptions::assertReported(JsonException::class);
    }

    #[DataProvider('everyKeyOfAnArticle')]
    public function test_what_can_be_read_is_passed_on(string $key, string $request): void
    {
        $answer = $this->controllerAnswered('{"title":"Night care"}')->{$key}(new $request(query: ['title' => 'Night care', 'langCode' => 'en']));

        $this->assertSame(200, $answer->getStatusCode());
        $this->assertSame('Night care', $answer->getData(assoc: true)['data']['title']);
    }

    private function controllerAnswered(string $words): AIBlogController
    {
        $provider = Mockery::mock(AIContentGeneratorService::class);
        $provider->shouldReceive('generateContent')->once()->andReturn($words);

        return new AIBlogController($provider);
    }
}
