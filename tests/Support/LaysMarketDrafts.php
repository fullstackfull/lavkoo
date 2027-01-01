<?php

namespace Tests\Support;

use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Markets\NewMarketReadiness;
use Illuminate\Support\Facades\File;

/** A folder of drafts that exists in a test only, so that what is proven of the drafts holds in a shop that prepares no market of its own. */
trait LaysMarketDrafts
{
    use BuildsTheRegisterOfMarkets;

    private const PERSON = 'Owner of the test world';

    /** @param list<array<string, mixed>> $markets */
    protected function thisShopPrepares(array $markets): void
    {
        $folder = sys_get_temp_dir() . '/market-drafts-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$folder}/places");
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($folder));
        File::put("{$folder}/markets.json", json_encode(['markets' => $markets], JSON_THROW_ON_ERROR));
        File::put("{$folder}/places/regions.json", json_encode(['_meta' => ['source' => 'test', 'country' => 'EG'], 'regions' => [
            ['ref' => 'T.1', 'code' => 'EG-C', 'name_ar' => 'القاهرة', 'name_en' => 'Cairo', 'sort' => 1],
            ['ref' => 'T.2', 'code' => 'EG-ALX', 'name_ar' => 'الإسكندرية', 'name_en' => 'Alexandria', 'sort' => 2],
        ]], JSON_THROW_ON_ERROR));
        File::put("{$folder}/places/cities.json", json_encode(['_meta' => ['source' => 'test', 'country' => 'EG'], 'cities' => [
            ['ref' => 'T.1.1', 'region' => 'T.1', 'ar' => 'مدينة نصر', 'en' => 'Nasr City', 'rank' => 1],
        ]], JSON_THROW_ON_ERROR));
        $this->app->instance(MarketDraftFile::class, new MarketDraftFile(folder: $folder));
        // Whoever asked before this holds the file of the shop the test runs in.
        $this->app->forgetInstance(NewMarketReadiness::class);
    }

    protected function thisShopPreparesNothing(): void
    {
        $this->app->instance(MarketDraftFile::class, new MarketDraftFile(folder: sys_get_temp_dir() . '/no-such-folder'));
    }

    /** @return array<string, mixed> */
    protected function draftOfEgypt(): array
    {
        return [...$this->egypt(), 'address_places' => 'from_the_list', 'places' => ['regions' => 'places/regions.json', 'cities' => 'places/cities.json'], 'notes' => [['en' => 'A note', 'sa' => 'ملاحظة']]];
    }

    protected function drafts(): MarketDrafts
    {
        return app(MarketDrafts::class);
    }

    /** @return array<string, string> what happens to each market */
    protected function whatWouldHappen(): array
    {
        return array_column($this->drafts()->plan(), 'what', 'code');
    }
}
