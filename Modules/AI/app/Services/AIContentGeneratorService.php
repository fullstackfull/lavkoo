<?php

namespace Modules\AI\app\Services;

use Illuminate\Http\UploadedFile;
use Modules\AI\AIProviders\AIProviderManager;
use Modules\AI\AIProviders\ClaudeProvider;
use Modules\AI\AIProviders\OpenAIProvider;
use Modules\AI\app\Exceptions\AIProviderException;
use Modules\AI\app\Exceptions\ImageValidationException;
use Modules\AI\app\Exceptions\UsageLimitException;
use Modules\AI\app\Exceptions\ValidationException;
use Modules\AI\app\PromptTemplates\Auction\AuctionDescriptionTemplate;
use Modules\AI\app\PromptTemplates\Auction\AuctionGeneralSetupTemplate;
use Modules\AI\app\PromptTemplates\Auction\AuctionInfoTemplate;
use Modules\AI\app\PromptTemplates\Auction\AuctionSeoSectionTemplate;
use Modules\AI\app\PromptTemplates\Auction\AuctionShippingPolicyTemplate;
use Modules\AI\app\PromptTemplates\Auction\AuctionSetupTemplate;
use Modules\AI\app\PromptTemplates\Auction\AuctionTitleTemplate;
use Modules\AI\app\PromptTemplates\Blog\BlogSeoSectionTemplate;
use Modules\AI\app\PromptTemplates\Blog\DescriptionTemplate;
use Modules\AI\app\PromptTemplates\Blog\GenerateBlogTitleFromImageTemplate;
use Modules\AI\app\PromptTemplates\Blog\TitleSuggestionTemplate;
use Modules\AI\app\PromptTemplates\Blog\TitleTemplate;
use Modules\AI\app\PromptTemplates\GeneralSetupTemplates;
use Modules\AI\app\PromptTemplates\GenerateProductTitleSuggestionTemplate;
use Modules\AI\app\PromptTemplates\GenerateTitleFromImageTemplate;
use Modules\AI\app\PromptTemplates\PricingTemplate;
use Modules\AI\app\PromptTemplates\ProductDescriptionTemplate;
use Modules\AI\app\PromptTemplates\ProductNameTemplate;
use Modules\AI\app\PromptTemplates\ProductVariationSetup;
use Modules\AI\app\PromptTemplates\Profiles\CreatorAdviceTemplate;
use Modules\AI\app\PromptTemplates\SeoSectionTemplate;

class AIContentGeneratorService
{
    protected array $templates = [];
    protected array $providers;

    public function __construct()
    {
        $this->loadTemplates();
        $this->providers = [app(OpenAIProvider::class), new ClaudeProvider()];
    }

    protected function loadTemplates(): void
    {
        $templateClasses = [
            'product_name' => ProductNameTemplate::class,
            'product_description' => ProductDescriptionTemplate::class,
            'general_setup' => GeneralSetupTemplates::class,
            'pricing_and_others' => PricingTemplate::class,
            'variation_setup' => ProductVariationSetup::class,
            'seo_section' => SeoSectionTemplate::class,
            'generate_product_title_suggestion' => GenerateProductTitleSuggestionTemplate::class,
            'generate_title_from_image' => GenerateTitleFromImageTemplate::class,
            'blog_title' => TitleTemplate::class,
            'blog_description' => DescriptionTemplate::class,
            'blog_title_suggestion' => TitleSuggestionTemplate::class,
            'blog_seo_section' => BlogSeoSectionTemplate::class,
            'generate_blog_title_from_image' => GenerateBlogTitleFromImageTemplate::class
            ,
            'auction_title' => AuctionTitleTemplate::class,
            'auction_description' => AuctionDescriptionTemplate::class,
            'auction_general_setup' => AuctionGeneralSetupTemplate::class,
            'auction_shipping_policy' => AuctionShippingPolicyTemplate::class,
            'auction_info' => AuctionInfoTemplate::class,
            'auction_seo_section' => AuctionSeoSectionTemplate::class,
            'auction_setup' => AuctionSetupTemplate::class,
            'creator_advice' => CreatorAdviceTemplate::class,
        ];
        foreach ($templateClasses as $type => $class) {
            if (class_exists($class)) {
                $this->templates[$type] = new $class();
            }
        }
    }

    /**
     * @throws ImageValidationException
     * @throws AIProviderException
     * @throws ValidationException
     * @throws UsageLimitException
     */
    public function generateContent(string $contentType, mixed $context = null, string $langCode = 'en', ?string $description = null, ?string $imageUrl = null): string
    {
        $template = $this->templates[$contentType];
        $prompt = $template->build(
            context: WordsForTheProvider::marked($context),
            langCode: WordsForTheProvider::language($langCode),
            description: WordsForTheProvider::marked($description),
        );

        return (new AIProviderManager($this->providers))->generate(prompt: WordsForTheProvider::task($prompt), imageUrl: $imageUrl, options: ['section' => $contentType, 'context' => $context, 'description' => $description]);
    }

    public function getAnalyizeImagePath($image): array
    {
        return $this->getAiImagePath($image);
    }

    public function getAuctionImagePath($image): array
    {
        return $this->getAiImagePath($image);
    }

    public function getBlogImagePath($image): array
    {
        return $this->getAiImagePath($image);
    }

    /**
     * The picture itself, for the provider alone: nothing of it is kept by the shop or can be opened by its address.
     *
     * @return array{imageFullPath: string}
     */
    public function getAiImagePath(UploadedFile $image): array
    {
        return ['imageFullPath' => 'data:' . $image->getMimeType() . ';base64,' . base64_encode($image->getContent())];
    }
}
