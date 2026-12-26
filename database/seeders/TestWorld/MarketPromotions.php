<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Services\Commerce\CampaignRules;
use App\Services\Storefront\StorefrontVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The coupons, campaigns, deals, banners and reviews of a market, and what its customers wrote to it. */
final class MarketPromotions
{
    private const COUPON_KINDS = ['discount_on_purchase', 'discount_on_purchase', 'free_delivery', 'first_order'];

    private const OCCASIONS = ['Eid gifts' => 'هدايا العيد', 'Summer care' => 'عناية الصيف', 'Autumn evenings' => 'أمسيات الخريف', 'Winter comfort' => 'دفء الشتاء', 'National day' => 'اليوم الوطني'];

    private readonly Dice $dice;

    public function __construct(private readonly MarketStage $stage)
    {
        $this->dice = $stage->dice('promotions');
    }

    /** Before the sales, because they use them. One in four is over, one in eight is switched off, and one in eight has not begun. */
    public function coupons(): void
    {
        $market = $this->stage->market;

        for ($number = 1; $number <= $this->stage->size->coupons(); $number++) {
            $state = match (true) {
                $number % 4 === 0 => 'over',
                $number % 8 === 1 && $number > 1 => 'off',
                $number % 8 === 3 => 'coming',
                default => 'open',
            };
            [$from, $until] = match ($state) {
                'over' => [$this->stage->now->subDays(110), $this->stage->now->subDays(15)],
                'coming' => [$this->stage->now->addDays(10), $this->stage->now->addDays(60)],
                default => [$this->stage->now->subDays(130), $this->stage->now->addDays(60)],
            };
            $kind = $number % 5 === 2 ? 'first_order' : self::COUPON_KINDS[$number % count(self::COUPON_KINDS)];
            $isAPercentage = $kind !== 'free_delivery' && $number % 3 !== 0;
            $seller = $number % 5 === 0 ? $this->stage->sellers[$number % count($this->stage->sellers)]['id'] : null;
            $percent = $isAPercentage ? (float) $this->dice->oneOf([5, 10, 15]) : 0.0;
            $amount = $isAPercentage || $kind === 'free_delivery' ? 0 : $market->priceOf($this->dice->oneOf([10, 15, 25]));
            $least = $market->priceOf($this->dice->oneOf([50, 80, 120]));
            $most = $isAPercentage ? $market->priceOf(40) : 0;
            $code = sprintf('%s-TEST-%02d', $market->code, $number);
            $coupon = $this->stage->rows->add('coupons', [
                'added_by' => $seller === null ? 'admin' : 'seller', 'title' => "Test coupon {$number} of {$market->name}", 'code' => $code, 'coupon_type' => $kind, 'coupon_bearer' => $seller === null ? 'inhouse' : 'seller', 'seller_id' => $seller, 'customer_id' => 0,
                'start_date' => $from->toDateTimeString(), 'expire_date' => $until->toDateTimeString(), 'min_purchase' => $market->written($least), 'max_discount' => $market->written($most), 'discount' => $isAPercentage ? $percent : $market->written($amount), 'discount_type' => $isAPercentage ? 'percentage' : 'amount',
                'status' => (int) ($state !== 'off'), 'limit' => 1000, 'total_uses_limit' => null, 'budget' => null, 'storefront_country' => $market->code,
            ] + MarketStage::at(min($from, $this->stage->now)));
            $this->onlyHere(type: StorefrontVisibility::COUPON, id: $coupon);
            $this->stage->coupons[] = [
                'id' => $coupon, 'code' => $code, 'kind' => $kind, 'percent' => $percent, 'amount' => $amount, 'least' => $least, 'most' => $most, 'seller' => $seller, 'from' => $from, 'until' => $until, 'open' => $state !== 'off' && $kind === 'discount_on_purchase',
            ];
        }
    }

    public function build(): void
    {
        $this->campaigns();
        $this->deals();
        $this->banners();
        $this->reviews();
        $this->letters();
    }

    /** Each in a slot and a state of its own: some run now, some are over, planned, paused or still a draft. */
    private function campaigns(): void
    {
        $states = ['active', 'ended', 'scheduled', 'paused', 'draft'];
        $slots = CampaignRules::SLOTS;
        $rules = app(CampaignRules::class);

        for ($number = 1; $number <= $this->stage->size->campaigns(); $number++) {
            $state = $states[($number - 1) % count($states)];
            [$from, $until] = match ($state) {
                'ended' => [$this->stage->now->subDays(60), $this->stage->now->subDays(20)],
                'scheduled' => [$this->stage->now->addDays(5 + $number), $this->stage->now->addDays(20 + $number)],
                default => [$this->stage->now->subDays(3), $this->stage->now->addDays(30)],
            };
            $occasion = array_keys(self::OCCASIONS)[($number - 1) % count(self::OCCASIONS)];
            $campaign = $this->stage->rows->add('experience_campaigns', [
                'name' => "{$occasion} {$number} {$this->stage->market->name}", 'status' => $state, 'page' => 'home', 'priority' => $number, 'starts_at' => $from->toDateTimeString(), 'ends_at' => $until->toDateTimeString(),
                'overrides' => json_encode($rules->validateOverrides([['slot' => $slots[$number % count($slots)], 'section' => ['type' => 'promotional_banner', 'settings' => ['title' => self::OCCASIONS[$occasion] . " {$this->stage->market->arabicName}"]]]])['overrides'], JSON_UNESCAPED_UNICODE),
            ] + MarketStage::at(min($from, $this->stage->now)));
            $this->onlyHere(type: StorefrontVisibility::EXPERIENCE_CAMPAIGN, id: $campaign);
            $coupon = $this->stage->coupons[($number - 1) % count($this->stage->coupons)];
            $this->stage->rows->add('experience_campaign_coupons', ['experience_campaign_id' => $campaign, 'coupon_id' => $coupon['id']] + MarketStage::at($this->stage->now));
        }
    }

    private function deals(): void
    {
        $onSale = array_values(array_filter($this->stage->products, static fn (ProductOnSale $product): bool => $product->isOnSale));
        $deal = $this->stage->rows->add('flash_deals', [
            'title' => "Weekend deal {$this->stage->market->name}", 'status' => 1, 'start_date' => $this->stage->now->subDay()->toDateString(), 'end_date' => $this->stage->now->addDays(20)->toDateString(), 'slug' => 'weekend-deal-' . strtolower($this->stage->market->code), 'featured' => 0,
            'banner' => Pictures::nameOf(scene: 'premium', number: 1), 'background_color' => '#123524', 'text_color' => '#ffffff', 'deal_type' => 'flash_deal',
        ] + MarketStage::at($this->stage->now->subDay()));
        $this->onlyHere(type: StorefrontVisibility::FLASH_DEAL, id: $deal);

        foreach (array_slice($onSale, 0, 12) as $product) {
            $this->stage->rows->add('flash_deal_products', ['flash_deal_id' => $deal, 'product_id' => $product->id(), 'discount' => 15, 'discount_type' => 'percent'] + MarketStage::at($this->stage->now->subDay()));
        }
        $today = $this->stage->rows->add('deal_of_the_days', ['title' => "Deal of the day {$this->stage->market->name}", 'product_id' => $onSale[12 % count($onSale)]->id(), 'discount' => 20, 'discount_type' => 'percent', 'status' => 1] + MarketStage::at($this->stage->now->subDay()));
        $this->onlyHere(type: StorefrontVisibility::DEAL_OF_THE_DAY, id: $today);
    }

    private function banners(): void
    {
        $categories = DB::table('categories')->where('position', 0)->orderBy('id')->pluck('id')->all();
        $scenes = array_column(Goods::SHELVES, 'picture');

        foreach (['Main Banner', 'Main Banner', 'Footer Banner', 'Main Section Banner'] as $place => $kind) {
            $banner = $this->stage->rows->add('banners', [
                'photo' => Pictures::nameOf(scene: $scenes[($place + ord($this->stage->market->code[1])) % count($scenes)], number: $place), 'url' => '', 'banner_type' => $kind, 'theme' => 'default', 'published' => 1, 'resource_type' => 'category', 'resource_id' => $categories[$place % count($categories)],
                'title' => "{$this->stage->market->name} " . strtolower($kind), 'sub_title' => 'Test world', 'button_text' => 'Shop', 'background_color' => '#f3ece2',
            ] + MarketStage::at($this->stage->now->subDays(9)));
            $this->onlyHere(type: StorefrontVisibility::BANNER, id: $banner);
        }
    }

    private function reviews(): void
    {
        $said = ['Arrived on time.', 'الرائحة لطيفة.', 'The size is as written.', 'وصل الطلب كاملاً.', 'I ordered it again.', 'التغليف جيد.'];

        for ($number = 0; $number < intdiv($this->stage->size->orders(), 5); $number++) {
            $product = $this->dice->oneOf($this->stage->products);
            $this->stage->rows->add('reviews', [
                'product_id' => $product->id(), 'customer_id' => $this->dice->oneOf($this->stage->customers)['id'], 'delivery_man_id' => null, 'order_id' => null, 'comment' => $this->dice->oneOf($said), 'attachment' => '[]', 'rating' => $this->dice->oneOf([3, 4, 4, 5, 5, 5]), 'status' => (int) !$this->dice->happens(5), 'is_saved' => 0,
            ] + MarketStage::at($this->stage->daysAgo($this->dice->between(1, 40), $this->dice)));
        }
    }

    private function letters(): void
    {
        for ($number = 0; $number < max(3, intdiv($this->stage->size->customers(), 100)); $number++) {
            $at = $this->stage->daysAgo($this->dice->between(0, 25), $this->dice);
            $this->stage->rows->add('support_tickets', [
                'customer_id' => $this->dice->oneOf($this->stage->customers)['id'], 'subject' => "Test question {$number}", 'type' => $this->dice->oneOf(['Website problem', 'Complaint', 'Info inquiry']), 'priority' => $this->dice->oneOf(['Urgent', 'High', 'Medium', 'Low']), 'description' => 'Where is my test order?', 'attachment' => '[]',
                'status' => $this->dice->oneOf(['open', 'open', 'close']), 'storefront_country' => $this->stage->market->code,
            ] + MarketStage::at($at));
        }
        for ($number = 1; $number <= max(5, intdiv($this->stage->size->customers(), 20)); $number++) {
            $this->stage->rows->add('subscriptions', ['email' => $this->stage->mail("newsletter{$number}"), 'storefront_country' => $this->stage->market->code] + MarketStage::at($this->stage->daysAgo($this->dice->between(1, 60), $this->dice)));
        }
        $this->stage->rows->add('notifications', [
            'sent_by' => 'admin', 'sent_to' => 'customer', 'title' => "Welcome to the test shop of {$this->stage->market->name}", 'description' => 'A test message.', 'notification_count' => 1, 'image' => null, 'status' => 1, 'storefront_countries' => json_encode([$this->stage->market->code]),
        ] + MarketStage::at($this->stage->now->subDays(2)));
    }

    private function onlyHere(string $type, int $id): void
    {
        $this->stage->rows->add('storefront_entity_visibility', ['entity_type' => $type, 'entity_id' => $id, 'storefront_country' => $this->stage->market->code, 'mode' => StorefrontVisibility::MODE_ASSIGNED] + MarketStage::at(CarbonImmutable::instance($this->stage->now)));
    }
}
