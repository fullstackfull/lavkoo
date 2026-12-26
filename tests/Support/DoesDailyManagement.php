<?php

namespace Tests\Support;

use App\Models\PlatformAdminGrant;
use App\Services\Theme\Studio\ThemeDraftHistory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** One request for each act of daily management, as a phone sends it, and the operator who sends it. For a case that built {@see BuildsDailyManagementWorld}. */
trait DoesDailyManagement
{
    /**
     * @param list<string>|null $countries null is every market
     * @param list<string>|null $capabilities null is every capability there is
     * @param array<string, mixed> $adminOverrides
     * @param array<string, mixed> $tokenOverrides
     *
     * @return array{admin: array<string, mixed>, token: string}
     */
    protected function operator(
        ?array $countries = [self::MANAGED_MARKET],
        ?array $capabilities = null,
        int $level = PlatformAdminGrant::LEVEL_DAILY_OPERATIONS,
        array $adminOverrides = [],
        array $tokenOverrides = [],
    ): array {
        $admin = $this->platformAdmin($countries, adminOverrides: $adminOverrides, grantOverrides: ['level' => $level, 'capabilities' => json_encode($capabilities ?? PlatformAdminGrant::CAPABILITIES)]);

        return ['admin' => $admin, 'token' => $this->mintToken($admin, $tokenOverrides)];
    }

    /** @param array<string, mixed> $body files included, which is why this is a form and not JSON whenever it holds one */
    protected function send(string $token, string $path, array $body = [], ?string $market = self::MANAGED_MARKET): TestResponse
    {
        return $this->post(self::PREFIX . '/' . $path . ($market === null ? '' : '?market=' . $market), $body, $this->bearer($token) + ['Accept' => 'application/json']);
    }

    /** @param array<string, string|int> $query */
    protected function read(string $token, string $path, array $query = ['market' => self::MANAGED_MARKET]): TestResponse
    {
        return $this->getJson(self::PREFIX . '/' . $path . ($query === [] ? '' : '?' . http_build_query($query)), $this->bearer($token));
    }

    protected function stamp(): string
    {
        return app(ThemeDraftHistory::class)->stampOf($this->draft->refresh());
    }

    protected static function picture(string $name = 'picture.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 600, 600);
    }

    /**
     * @return array{path: string, body: array<string, mixed>, market: ?string} what one act takes; `market` is null where the row has a market of its own
     */
    protected function requestOfTheAct(string $act): array
    {
        $market = self::MANAGED_MARKET;
        [$path, $body, $market] = match ($act) {
            'own_products.draft' => ['own-products', ['words' => ['en' => ['name' => 'Night cream', 'description' => 'Rich']], 'code' => 'NIGHT1', 'category_id' => 5, 'picture' => self::picture()], $market],
            'own_products.words' => ['own-products/' . self::OWN_PRODUCT . '/words', ['locale' => 'en', 'name' => 'Rose serum, new'], null],
            'own_products.picture' => ['own-products/' . self::OWN_PRODUCT . '/pictures', ['place' => 'gallery', 'picture' => self::picture()], null],
            'own_products.visibility' => ['own-products/' . self::OWN_PRODUCT . '/visibility', ['state' => 'visible'], null],
            'order_steps.move' => ['orders/' . self::ORDER . '/step', ['from' => 'pending', 'to' => 'confirmed'], null],
            'support_issues.status' => ["support-issues/{$this->issue}/status", ['status' => 'close'], null],
            'banners.draft' => ['banners', ['place' => 'Main Banner', 'url' => 'https://example.test/new', 'title' => 'New', 'picture' => self::picture()], $market],
            'banners.words' => ['banners/' . self::BANNER . '/words', ['title' => 'Better words'], $market],
            'banners.picture' => ['banners/' . self::BANNER . '/picture', ['picture' => self::picture()], $market],
            'banners.visibility' => ['banners/' . self::BANNER . '/visibility', ['state' => 'shown'], $market],
            'coupon_drafts.write' => ['coupon-drafts', $this->couponOfTheForm(), $market],
            'campaign_drafts.write' => ['campaign-drafts', ['name' => 'Spring', 'page' => 'home', 'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addWeek()->toIso8601String()], $market],
            'theme_draft.start' => ['theme-draft', [], $market],
            'theme_draft.step' => ['theme-draft/step', ['stamp' => $this->stamp(), 'direction' => 'undo'], $market],
            'theme_starts.begin' => ['theme-starts', ['starter' => 'beauty_house'], $market],
            'theme_parts.add' => ['theme-parts', ['stamp' => $this->stamp(), 'page' => 'home', 'part' => 'story'], $market],
            'theme_section.words' => ["theme-sections/{$this->hero->id}/words", ['stamp' => $this->stamp(), 'card' => $this->slide->id, 'fields' => ['title' => 'Glow more']], $market],
            'theme_pictures.keep' => ['theme-pictures', ['picture' => self::picture(), 'label' => 'Spring'], $market],
            'theme_draft.order' => ['theme-draft/order', ['stamp' => $this->stamp(), 'page' => 'home', 'sections' => array_reverse($this->sectionsOfTheDraft())], $market],
            'theme_section.visibility' => ["theme-sections/{$this->hero->id}/visibility", ['stamp' => $this->stamp(), 'state' => 'hidden'], $market],
            'theme_look.write' => ['theme-look', ['stamp' => $this->stamp(), 'look' => ['glass' => ['blur' => 9]]], $market],
        };

        return ['path' => $path, 'body' => $body, 'market' => $market];
    }

    /** What has to stand before an act can be done, for the three that are not done on the world as it is built. */
    protected function prepareFor(string $act): void
    {
        if ($act === 'theme_draft.start') {
            $this->hero->blocks()->delete();
            DB::table('theme_sections')->where('theme_version_id', $this->draft->id)->delete();
            $this->draft->delete();
        }

        if ($act === 'theme_starts.begin') {
            $this->takeTheManagedThemeAway();
        }

        if ($act === 'theme_draft.step') {
            $history = app(ThemeDraftHistory::class);
            $trail = $history->remember($this->draft);
            DB::table('theme_blocks')->where('id', $this->slide->id)->update(['settings' => json_encode(['title' => 'Changed on the web'])]);
            $history->settle($this->draft, $trail);
        }
    }

    /** @return array<string, mixed> */
    protected function couponOfTheForm(): array
    {
        return [
            'title' => 'Spring', 'code' => 'SPRING10', 'discount_type' => 'percentage', 'discount' => 10, 'min_purchase' => 5, 'max_discount' => 3, 'limit' => 1,
            'start_date' => now()->toDateString(), 'expire_date' => now()->addMonth()->toDateString(),
        ];
    }

    /** @return list<int> */
    protected function sectionsOfTheDraft(): array
    {
        return DB::table('theme_sections')->where('theme_version_id', $this->draft->id)->where('page', 'home')->orderBy('sort_order')->pluck('id')->map(intval(...))->all();
    }

    protected function perform(string $act, string $token): TestResponse
    {
        ['path' => $path, 'body' => $body, 'market' => $market] = $this->requestOfTheAct(act: $act);

        return $this->send(token: $token, path: $path, body: $body, market: $market);
    }
}
