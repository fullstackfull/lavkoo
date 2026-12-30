<?php

namespace Modules\AI\AIProviders;

use Illuminate\Support\Facades\Cache;
use Modules\AI\app\Exceptions\AIProviderException;
use Modules\AI\app\Exceptions\ImageValidationException;
use Modules\AI\app\Exceptions\UsageLimitException;
use Modules\AI\app\Exceptions\ValidationException;
use Modules\AI\app\Models\AISetting;
use Modules\AI\app\Services\AIResponseValidatorService;
use Modules\AI\app\Services\AIUsageManagerService;
use Modules\AI\app\Services\AnswerCleaner;
use Modules\AI\app\Traits\AIModuleManager;
use Throwable;

class AIProviderManager
{
    use AIModuleManager;
    protected array $providers;

    public function __construct(array $providers = [])
    {
        $this->providers = $providers;
    }

    /**
     * @throws AIProviderException
     */
    public function getAvailableProviderObject()
    {
        $activeAiProvider = $this->getActiveAIProvider();
        foreach ($this->providers as $provider) {
            if ($activeAiProvider->ai_name === $provider->getName()) {
                $provider->setApiKey($activeAiProvider->api_key);
                $provider->setOrganization($activeAiProvider->organization_id);
                $provider->writeWith(model: $activeAiProvider->model, temperature: $activeAiProvider->temperature);
                return $provider;
            }
        }

        throw new AIProviderException('No matching AI provider found.');
    }

    /**
     * @throws AIProviderException
     */
    public function getActiveAIProvider(): AISetting
    {
        $provider = $this->getActiveAIProviderConfig();
        if (!$provider) {
            throw new AIProviderException('No active AI provider available at this moment.');
        }
        return $provider;
    }

    /**
     * @throws ImageValidationException
     * @throws AIProviderException
     * @throws ValidationException
     * @throws UsageLimitException
     */
    public function generate(string $prompt, ?string $imageUrl = null, array $options = []): string
    {
        $providerObject = $this->getAvailableProviderObject();
        $activeProvider = $this->getActiveAIProvider();
        $aiUsage = app(AIUsageManagerService::class);
        $aiValidator = new AIResponseValidatorService();
        $appMode = config('app.mode');
        $section = $options['section'] ?? '';

        if ($appMode === 'demo') {
            $ip = request()->header('x-forwarded-for');
            $cacheKey = 'demo_ip_usage_' . $ip;
            $count = Cache::get($cacheKey, 0);
            if ($count >= 10) {
                throw new ValidationException("Demo limit reached: You can only generate 10 times.");
            }
            Cache::forever($cacheKey, $count + 1);
        }

        // Counted before it is asked for: requests sent at once cannot pass a limit together.
        $use = $aiUsage->reserve(provider: $activeProvider, withPicture: !empty($imageUrl), section: $section);
        try {
            $response = $providerObject->generate($prompt, $imageUrl);
        } catch (Throwable $failure) {
            $aiUsage->giveBack(use: $use);
            throw $failure;
        }

        $validatorMap = [
            'product_name' => 'validateProductTitle',
            'product_description' => 'validateProductDescription',
            'generate_product_title_suggestion' => 'validateProductKeyword',
            'general_setup' => 'validateProductGeneralSetup',
            'pricing_and_others' => 'validateProductPricingAndOthers',
            'variation_setup' => 'validateProductVariationSetup',
            'seo_section' => 'validateProductSeoContent',
            'generate_title_from_image' => 'validateImageResponse',
            'blog_title' => 'validateBlogTitle',
            'blog_description' => 'validateBlogDescription',
            'blog_seo_section' => 'validateBlogSeoContent',
            'blog_title_suggestion' => 'validateBlogKeyword',
            'generate_blog_title_from_image' => 'validateBlogImageResponse',
            'auction_title' => 'validateAuctionTitle',
            'auction_description' => 'validateAuctionDescription',
            'auction_general_setup' => 'validateAuctionGeneralSetup',
            'auction_shipping_policy' => 'validateAuctionShippingPolicy',
            'auction_info' => 'validateAuctionInfo',
            'auction_seo_section' => 'validateAuctionSeoContent',
            'auction_setup' => 'validateAuctionSetup',
        ];

        if ($section && isset($validatorMap[$section])) {
            $aiValidator->{$validatorMap[$section]}($response, $options['context'] ?? null);
        }

        return (new AnswerCleaner())->clean(section: $section, answer: $response);
    }

}
