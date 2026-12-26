<?php

namespace Tests\Support;

use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * A published website theme whose home page holds sets of products, for a test case that also uses BuildsThemeWorld.
 */
trait SellsASetOfProducts
{
    protected ThemeVersion $websiteVersion;

    protected function openAWebsiteTheme(): void
    {
        $this->buildThemeWorld();
        $this->websiteVersion = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Website', active: true), revision: 1, spacerHeight: 40);
    }

    /** @param list<int> $productIds */
    protected function sellASet(array $productIds, int $percent, array $attributes = []): ThemeSection
    {
        $section = ThemeSection::query()->create($attributes + [
            'theme_version_id' => $this->websiteVersion->id, 'page' => 'home', 'type' => 'bundle', 'sort_order' => 5, 'is_visible' => true,
            'settings' => ['product_ids' => implode(',', $productIds), 'discount' => $percent],
        ]);
        $this->startANewRequest();

        return $section;
    }

    /** What a request learnt about the sets on sale is not known to the next one. */
    protected function startANewRequest(): void
    {
        Cache::flush();
        $this->app->instance('request', Request::create('/'));
        $this->forgetWhatTheThemeResolverLearnt();
    }
}
