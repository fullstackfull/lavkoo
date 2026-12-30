<?php

namespace App\Services\Notification;

use App\Enums\SellerPushSubject;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerDevice;
use App\Models\SellerInsight;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Marketplace\SellerDevices;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPermissionService;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\LocalisedSettings;
use Closure;
use Illuminate\Support\Collection;

/**
 * The phones and browsers a push to a shop goes to: the ONE reader every sender asks, for a subject and the markets it is about.
 *
 * While `gcc.seller.staff_phones` is off, or before the table of devices exists, the answer is the one phone the shop's own row names, in the
 * language that row names, and nothing is asked that the senders did not ask before. That is how the platform ships.
 *
 * With it on, the answer is each person's own devices ({@see SellerDevice}), and each person is asked NOW, as the push is being written, whether
 * they may still read what it is about: {@see SellerPermissionService} says who they are and what their role lets them do, and
 * {@see SellerMarketScope} says in which markets. So a shop that is no longer approved, a member who was switched off, a role that was narrowed and
 * a market that was taken away each silence a phone at once, with nothing to undo on the phone.
 *
 * One phone rings once. A device is one row whoever holds it, and the shop's own column still counts as its owner's phone, for an owner who has not
 * opened the app since the setting was turned on, until a row says the phone is somebody else's or nobody's.
 *
 * `tests/Unit/Architecture/OnlyOneReaderAnswersTheShopsPhonesTest` keeps every other sender from reading the column for itself.
 */
final class SellerPhones
{
    /** How many shops a broadcast reads at a time. */
    private const SHOPS_AT_A_TIME = 200;

    public function __construct(
        private readonly SellerDevices $devices,
        private readonly SellerPermissionService $permissions,
        private readonly SellerMarketScope $markets,
        private readonly SignInOfAnApp $signIns,
    ) {
    }

    /** Whether the people of a shop have phones of their own, or the shop's one phone is all there is. */
    public function areEachPersonsOwn(): bool
    {
        return $this->devices->isOn();
    }

    /**
     * @param list<string>|Closure(): list<string> $markets the markets the push is about, or none when it is about the shop as a whole; a closure
     *                                                      is asked only where people have phones of their own
     *
     * @return list<SellerPhone>
     */
    public function of(?object $seller, SellerPushSubject $subject, array|Closure $markets = []): array
    {
        if ($seller === null) {
            return [];
        }

        return $this->areEachPersonsOwn()
            ? $this->ofThePeople(sellerId: (int) $seller->id, subject: $subject, markets: value($markets))
            : $this->ofTheShopsRow(seller: $seller, tokens: [$seller->cm_firebase_token ?? null]);
    }

    /** @return list<SellerPhone> */
    public function ofOrder(object $order, SellerPushSubject $subject = SellerPushSubject::Orders): array
    {
        return $this->of(seller: $order->seller, subject: $subject, markets: fn (): array => [$this->marketOfOrder($order)]);
    }

    /** @return list<SellerPhone> */
    public function ofProduct(?object $seller, object $product, SellerPushSubject $subject = SellerPushSubject::Products): array
    {
        return $this->of(seller: $seller, subject: $subject, markets: fn (): array => [$this->marketOfProduct($product)]);
    }

    /**
     * The phones told what the platform noticed about a shop. This one has always gone to the owner's browser as well as their phone.
     *
     * @param Collection<int, SellerInsight>|null $insights what was noticed, all of one kind, or null when the notice is about nothing listed
     *
     * @return list<SellerPhone>
     */
    public function ofInsights(Seller $seller, ?Collection $insights): array
    {
        if (!$this->areEachPersonsOwn()) {
            return $this->ofTheShopsRow(seller: $seller, tokens: [$seller->cm_firebase_token, $seller->cm_firebase_token_web]);
        }

        return $this->ofThePeople(
            sellerId: (int) $seller->id,
            subject: SellerPushSubject::ofInsight($insights?->first()?->category),
            markets: $this->marketsOfInsights($insights ?? collect()),
        );
    }

    /**
     * Every phone a platform announcement to the shops goes to.
     *
     * @param list<string> $markets the markets it is for, or none when it is for all of them
     *
     * @return list<string>
     */
    public function tokensOfEveryShop(array $markets): array
    {
        if (!$this->areEachPersonsOwn()) {
            return Seller::where('status', 'approved')
                ->whereNotNull('cm_firebase_token')
                ->where('cm_firebase_token', '!=', '')
                ->pluck('cm_firebase_token')
                ->toArray();
        }

        $tokens = [];

        Seller::approved()->select('id')->chunkById(self::SHOPS_AT_A_TIME, function (Collection $sellers) use ($markets, &$tokens): void {
            foreach ($sellers as $seller) {
                array_push($tokens, ...array_column($this->of(seller: $seller, subject: SellerPushSubject::Announcements, markets: $markets), 'token'));
            }
        });

        return array_values(array_unique($tokens));
    }

    /**
     * Writes and sends one push in the language its holder reads. A language the store has no texts in is not used, and the one phone of the shop's
     * row is written to exactly as it always was: its senders choose the language themselves.
     */
    public function inTheLanguageOf(SellerPhone $phone, Closure $send): mixed
    {
        if (!$phone->isAPersonsOwn) {
            return $send();
        }

        $isWritten = $phone->language !== null && in_array($phone->language, LocalisedSettings::activeLocales(), true);

        return app(MessageLanguage::class)->write(language: $isWritten ? $phone->language : null, callback: $send);
    }

    /**
     * @param list<string|null> $tokens
     *
     * @return list<SellerPhone>
     */
    private function ofTheShopsRow(object $seller, array $tokens): array
    {
        return array_map(
            static fn (string $token): SellerPhone => new SellerPhone(token: $token, language: $seller->app_language ?? null, isAPersonsOwn: false),
            array_values(array_unique(array_filter($tokens))),
        );
    }

    /**
     * @param list<string> $markets
     *
     * @return list<SellerPhone>
     */
    private function ofThePeople(int $sellerId, SellerPushSubject $subject, array $markets): array
    {
        $owner = $this->permissions->principalForSeller(sellerId: $sellerId);

        if ($owner === null) {
            return [];
        }

        $phones = [];

        foreach (SellerDevice::query()->where('seller_id', $sellerId)->whereNull('ended_at')->orderBy('id')->get()->groupBy('staff_id') as $devices) {
            $staffId = $devices->first()->staff_id;
            $person = $staffId === null ? $owner : $this->permissions->principalForSeller(sellerId: $sellerId, staffId: $staffId);

            if ($person !== null && $this->mayHear(person: $person, subject: $subject, markets: $markets)) {
                $phones += $this->devicesOf(person: $person, devices: $devices);
            }
        }

        if ($this->mayHear(person: $owner, subject: $subject, markets: $markets)) {
            $phones += $this->namedByTheShopsRow(owner: $owner);
        }

        return array_values($phones);
    }

    /**
     * Whether this person may read, right now, what a push is about.
     *
     * A market narrows the owner too, because a shop's grant is its owner's. What is about the shop as a whole is told to a member who may read it
     * in EVERY market they hold, which is the rule the seller API answers a request that names no market by.
     *
     * @param list<string> $markets
     */
    private function mayHear(SellerPrincipal $person, SellerPushSubject $subject, array $markets): bool
    {
        $grant = $this->markets->grantInForce(principal: $person);

        if ($grant === null || ($markets === [] && $person->isOwner())) {
            return $this->holdsAnyOf(person: $person, subject: $subject);
        }

        if ($markets === []) {
            return $grant !== []
                && $this->holdsAnyOf($person->withPermissions($this->markets->permissionsAcross(principal: $person, grant: $grant)), subject: $subject);
        }

        foreach (array_intersect($grant, $markets) as $market) {
            if ($this->holdsAnyOf($person->withPermissions($this->markets->permissionsIn(principal: $person, market: $market)), subject: $subject)) {
                return true;
            }
        }

        return false;
    }

    private function holdsAnyOf(SellerPrincipal $person, SellerPushSubject $subject): bool
    {
        return $person->isOwner() || array_filter($subject->permissions(), $person->can(...)) !== [];
    }

    /**
     * @param Collection<int, SellerDevice> $devices
     *
     * @return array<string, SellerPhone> by the hash of the push token
     */
    private function devicesOf(SellerPrincipal $person, Collection $devices): array
    {
        $phones = [];

        foreach ($devices as $device) {
            $token = $device->pushToken();

            if ($token !== null && ($device->isBrowser() || $this->isSignedInToTheApp($person))) {
                $phones[$device->push_token_hash] = new SellerPhone(
                    token: $token,
                    language: $person->isOwner() ? ($person->seller->app_language ?? $device->language) : $device->language,
                    isAPersonsOwn: true,
                );
            }
        }

        return $phones;
    }

    /**
     * What the shop's own row names, for as long as no row of the devices says that phone is held by somebody else or by nobody.
     *
     * @return array<string, SellerPhone> by the hash of the push token
     */
    private function namedByTheShopsRow(SellerPrincipal $owner): array
    {
        $tokens = array_filter([
            $this->isSignedInToTheApp($owner) ? $owner->seller->cm_firebase_token : null,
            $owner->seller->cm_firebase_token_web,
        ]);
        $phones = [];

        foreach ($tokens as $token) {
            $phones[SellerDevice::hashOf($token)] = new SellerPhone(token: $token, language: $owner->seller->app_language, isAPersonsOwn: true);
        }

        $taken = SellerDevice::query()->whereIn('push_token_hash', array_keys($phones))->get()
            ->reject(static fn (SellerDevice $device): bool => $device->isHeldByTheOwnerOf($owner->sellerId()))
            ->pluck('push_token_hash')
            ->all();

        return array_diff_key($phones, array_flip($taken));
    }

    /** Nobody signed in to the seller app holds a phone of it: signing out empties the one session token a person has. */
    private function isSignedInToTheApp(SellerPrincipal $person): bool
    {
        return $this->signIns->isHeldBy($person->staff ?? $person->seller);
    }

    /** The market the order records, whether or not that market is open now. An order with no record is the default market's, as everywhere. */
    private function marketOfOrder(object $order): string
    {
        $recorded = strtoupper(trim((string) ($order->{OrderStorefrontSnapshot::COLUMN} ?? '')));

        return $recorded === '' ? StorefrontResolver::fromConfig()->defaultCountry() : $recorded;
    }

    /** The market a product is sold in. One that names none is in nobody's grant, as in the lists of the seller API. */
    private function marketOfProduct(object $product): string
    {
        return strtoupper(trim((string) ($product->{StorefrontCatalog::COLUMN} ?? '')));
    }

    /**
     * The markets of the orders or the products that were noticed, or none when what was noticed is about the shop as a whole.
     *
     * @param Collection<int, SellerInsight> $insights
     *
     * @return list<string>
     */
    private function marketsOfInsights(Collection $insights): array
    {
        $ids = static fn (string $type): array => $insights->where('entity_type', $type)->pluck('entity_id')->filter()->all();

        $markets = Order::query()->whereIn('id', $ids('order'))->get()->toBase()->map(fn (Order $order): string => $this->marketOfOrder($order))
            ->concat(Product::query()->whereIn('id', $ids('product'))->get()->toBase()->map(fn (Product $product): string => $this->marketOfProduct($product)));

        return $markets->unique()->values()->all();
    }
}
