<?php

namespace App\Services\Audience;

use App\Models\CustomerSegment;
use App\Models\Order;
use App\Services\Commerce\SegmentResolver;
use App\Services\Commerce\SegmentSizes;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\Marketing\Newsletter;
use App\Services\Storefront\OrderStorefront;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who a message, a letter or a coupon is for. Every channel asks here, so a group is the same people whatever is sent to it, and the same people the shop shows its
 * own sections to.
 *
 * A group is named by one word: every customer, the list of the newsletter, or `segment:` and the key of a group of the page of the customer groups.
 */
final class Audiences
{
    public const CUSTOMERS = 'customers';
    public const NEWSLETTER = 'newsletter';
    public const SEGMENT = 'segment:';

    public function __construct(
        private readonly SegmentSizes $sizes,
        private readonly SegmentResolver $segments,
        private readonly MarketingConsentGate $consent,
        private readonly Newsletter $newsletter,
    ) {
    }

    public static function ofSegment(CustomerSegment $segment): string
    {
        return self::SEGMENT . $segment->key;
    }

    /** @return array<string, string> the word of each group => its name, for a list to choose from */
    public function choices(): array
    {
        return [self::CUSTOMERS => translate('every_customer'), self::NEWSLETTER => translate('the_list_of_the_newsletter')] + $this->segmentChoices();
    }

    /** @return array<string, string> */
    public function segmentChoices(): array
    {
        return Schema::hasTable('customer_segments')
            ? CustomerSegment::query()->live()->orderBy('name')->get()->mapWithKeys(static fn (CustomerSegment $segment): array => [self::ofSegment($segment) => $segment->name])->all()
            : [];
    }

    public function nameOf(string $audience): string
    {
        return $this->choices()[$audience] ?? CustomerSegment::query()->where('key', self::keyOf($audience))->value('name') ?? translate('a_group_that_no_longer_exists');
    }

    /** Whether this customer stands in the group now. A guest stands in none. */
    public function holds(string $audience, ?int $customerId): bool
    {
        return (int) $customerId > 0 && match ($audience) {
            self::CUSTOMERS => true,
            self::NEWSLETTER => false,
            default => in_array($audience, $this->segmentsOf(customerId: $customerId), true),
        };
    }

    /** @return list<string> the words of the groups this customer stands in now */
    public function segmentsOf(?int $customerId): array
    {
        return array_map(static fn (string $key): string => self::SEGMENT . $key, $this->segments->segmentsFor($customerId));
    }

    /** The accounts of a group, as a query of `users`; the list of the newsletter is no group of accounts. */
    public function customersOf(string $audience, ?string $market): Builder
    {
        $segment = self::keyOf($audience) === null ? null : CustomerSegment::query()->live()->where('key', self::keyOf($audience))->first();
        $customers = match (true) {
            $audience === self::CUSTOMERS => DB::table('users'),
            $segment !== null => $this->sizes->membersOf(segment: $segment),
            default => DB::table('users')->whereRaw('1 = 0'),
        };

        return $this->whoTheShopMayKnow(customers: $customers->where('users.is_active', 1), market: $market);
    }

    /**
     * How many a message would reach, before it is sent.
     *
     * @param list<string> $channels
     * @return array{people: int, agreed: int|null} those of the group, and those of them who can be reached and agreed; null where the group is too large to ask about
     *                                              everybody while a page is waited for
     */
    public function preview(string $audience, ?string $market, array $channels, int $askedAboutAtMost = 500): array
    {
        $home = $this->marketOfTheConsent($market);
        $isTheList = $audience === self::NEWSLETTER;
        $readers = $isTheList ? $this->newsletter->readersOf(market: $home) : null;
        $people = $isTheList ? $readers->count() : $this->customersOf(audience: $audience, market: $market)->count();

        if ($people > $askedAboutAtMost) {
            return ['people' => $people, 'agreed' => null];
        }
        if (!$this->consent->enabled()) {
            return ['people' => $people, 'agreed' => 0];
        }

        return ['people' => $people, 'agreed' => $isTheList
            ? $readers->filter(fn (array $reader): bool => $this->newsletter->mayBeSentTo(reader: $reader, market: $home))->count()
            : $this->agreedOf(customers: $this->customersOf(audience: $audience, market: $market), market: $home, channels: $channels)];
    }

    /** @param list<string> $channels */
    private function agreedOf(Builder $customers, string $market, array $channels): int
    {
        return $customers->get(['users.id', 'users.email', 'users.phone', 'users.cm_firebase_token'])->filter(
            fn (object $customer): bool => Collection::make($channels)->contains(fn (string $channel): bool => $this->isReached(customer: $customer, channel: $channel) && $this->consent->allowsPerson(
                customerId: (int) $customer->id,
                email: $customer->email,
                market: $market,
                channel: $channel,
                purpose: MarketingConsent::PURPOSE_BROADCAST,
            )),
        )->count();
    }

    private function isReached(object $customer, string $channel): bool
    {
        return trim((string) match ($channel) {
            MarketingConsent::CHANNEL_PUSH => $customer->cm_firebase_token,
            MarketingConsent::CHANNEL_EMAIL => $customer->email,
            MarketingConsent::CHANNEL_WHATSAPP => $customer->phone,
            default => null,
        }) !== '';
    }

    /**
     * Where a shop writes until somebody says no, it writes to those who bought there and not to the customers of the other shops. Where it asks first, the yes that
     * was given to it says whose shop it is.
     */
    private function whoTheShopMayKnow(Builder $customers, ?string $market): Builder
    {
        if ($market === null || $this->consent->policyFor(market: $market) === MarketingConsent::POLICY_OPT_IN) {
            return $customers;
        }
        $bought = Order::withoutGlobalScopes()->where('is_guest', 0)->select('customer_id');
        app(OrderStorefront::class)->narrow(orders: $bought, country: $market);

        return $customers->whereIn('users.id', $bought->toBase());
    }

    private function marketOfTheConsent(?string $market): string
    {
        return MarketingMarket::ofTheShop(country: $market);
    }

    private static function keyOf(string $audience): ?string
    {
        return str_starts_with($audience, self::SEGMENT) ? substr($audience, strlen(self::SEGMENT)) : null;
    }
}
