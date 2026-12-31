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
    use SettlesOrdersFromAPhone;

    /** @var array<string, string> what a phone read before it asks for a change, by the row */
    private array $stampsRead = [];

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
            'own_products.details' => ['own-products/' . self::OWN_PRODUCT . '/details', ['minimum_order_qty' => 2], null],
            'own_products.price' => ['own-products/' . self::OWN_PRODUCT . '/price', ['price' => '4.250', 'discount' => '10', 'discount_type' => 'percent', 'seen' => $this->priceThatStands()], null],
            'own_products.stock' => ['own-products/' . self::OWN_PRODUCT . '/stock', ['stock' => 15, 'seen' => self::STOCK, 'reason' => 'count_correction', 'note' => 'Counted twice'], null],
            'offers.draft' => ['offers', $this->offerOfTheForm(), $market],
            'offers.change' => ['offers/' . self::OFFER, ['stamp' => $this->stampOf('offers', self::OFFER), 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(9)->toDateString(), 'words' => ['en' => 'Longer offer']], $market],
            'offers.products' => ['offers/' . self::OFFER . '/products', ['remove' => [self::OWN_PRODUCT]], $market],
            'offers.switch' => ['offers/' . self::OFFER . '/state', ['stamp' => $this->stampOf('offers', self::OFFER), 'state' => 'active'], $market],
            'coupons.change' => ['coupons/' . self::COUPON, ['stamp' => $this->stampOf('coupons', self::COUPON)] + $this->couponOfTheForm(), $market],
            'coupons.switch' => ['coupons/' . self::COUPON . '/state', ['stamp' => $this->stampOf('coupons', self::COUPON), 'state' => 'active'], $market],
            'product_sets.draft' => ['product-sets', ['name' => 'Under three', 'rules' => [['field' => 'price', 'operator' => 'less_than', 'value' => 3]], 'sort_by' => 'price_low'], $market],
            'product_sets.change' => ['product-sets/' . self::PRODUCT_SET, ['stamp' => $this->stampOf('product-sets', self::PRODUCT_SET), 'name' => 'Gentle care', 'rules' => [], 'sort_by' => 'newest'], $market],
            'product_sets.switch' => ['product-sets/' . self::PRODUCT_SET . '/state', ['stamp' => $this->stampOf('product-sets', self::PRODUCT_SET), 'state' => 'active'], $market],
            'theme_versions.keep' => ['theme-versions', ['draft_id' => $this->draft->id, 'stamp' => $this->stamp(), 'name' => 'Before the feast'], $market],
            'theme_publication.publish' => ['theme-publication', $this->publicationOfTheDraft(), $market],
            'theme_versions.restore' => ['theme-versions/' . $this->publishedVersion() . '/restoration', ['draft_id' => $this->draft->id], $market],
            'order_delivery.record' => ['orders/' . self::ORDER . '/delivery', ['from' => 'pending'], null],
            'order_cancellation.record' => ['orders/' . self::ORDER . '/cancellation', ['from' => 'pending'], null],
            'order_rider.appoint' => ['orders/' . self::ORDER . '/rider', ['rider_id' => self::RIDER, 'seen' => 0], null],
            'offline_payment.confirm' => ['orders/' . self::ORDER . '/offline-payment', ['stamp' => $this->stampsRead['offline_payment'] ??= $this->stampOfThePayment()], null],
            'customer_answers.write' => ["support-issues/{$this->issue}/answers", ['text' => 'It is on its way', 'seen' => 0], null],
        };

        return ['path' => $path, 'body' => $body, 'market' => $market];
    }

    /** What has to stand before an act can be done, for the ones that are not done on the world as it is built, and what a phone read before it asks. */
    protected function prepareFor(string $act): void
    {
        [$rows, $what] = explode('.', $act);
        $read = ['offers' => self::OFFER, 'coupons' => self::COUPON, 'product_sets' => self::PRODUCT_SET][$rows] ?? null;
        if ($read !== null && in_array($what, ['change', 'switch'], true)) {
            $this->stampOf(rows: str_replace('_', '-', $rows), id: $read);
        }

        if ($act === 'offline_payment.confirm') {
            $this->stampsRead['offline_payment'] = $this->stampOfThePayment();
        }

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

    /** @return array<string, mixed> the price of the product as the world has it, as a phone sends back what it read */
    protected function priceThatStands(): array
    {
        return ['price' => '5.000', 'discount' => '0.000', 'discount_type' => 'flat'];
    }

    /** The stamp a phone read a row with, as an operator of its own reads it, so that the one under test holds no more than what it is given. */
    protected function stampOf(string $rows, int $id): string
    {
        return $this->stampsRead["{$rows}/{$id}"] ?? $this->readAgain(rows: $rows, id: $id);
    }

    protected function readAgain(string $rows, int $id): string
    {
        $reader = $this->operator(countries: null, tokenOverrides: ['mfa_method' => 'totp']);

        return $this->stampsRead["{$rows}/{$id}"] = (string) collect($this->read(token: $reader['token'], path: $rows)->assertOk()->json('data'))->firstWhere('id', $id)['stamp'];
    }

    /** @return list<string>|null the markets an operator needs for an act: a set of products belongs to every market, so its writers see every one */
    protected static function marketsFor(string $act): ?array
    {
        return str_starts_with($act, 'product_sets.') ? null : [self::MANAGED_MARKET];
    }

    /** @return array<string, mixed> */
    protected function offerOfTheForm(): array
    {
        return [
            'kind' => 'flash_deal', 'words' => ['en' => 'Eid offer'], 'start_date' => now()->toDateString(), 'end_date' => now()->addWeek()->toDateString(),
            'picture' => UploadedFile::fake()->image('offer.jpg', 1500, 300),
        ];
    }

    protected function publishedVersion(): int
    {
        return (int) DB::table('theme_versions')->where(['theme_id' => $this->theme->id, 'status' => 'published'])->max('id');
    }

    /** @return array<string, mixed> */
    protected function publicationOfTheDraft(): array
    {
        return ['draft_id' => $this->draft->id, 'stamp' => $this->stamp(), 'seen' => ['web' => $this->publishedVersion(), 'app' => $this->publishedVersion()], 'note' => 'For the feast'];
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
