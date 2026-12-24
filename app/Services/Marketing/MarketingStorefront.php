<?php

namespace App\Services\Marketing;

use App\Models\Cart;
use App\Services\Notification\MailAccount;
use App\Services\Notification\MessageLanguage;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The shop a marketing message speaks for (I1-05, I1-01).
 *
 * The senders of marketing run in the console or in an administrator's request, where no storefront is served. So the shop is taken from what the
 * message is about, and is put in force around that one message: the account it leaves through, the language and the money it is written in, the
 * products it may show, and the name it signs with are all that shop's, and so is the consent it was sent with ({@see MarketingMarket}).
 *
 * ONE MESSAGE SPEAKS FOR ONE SHOP. A cart that holds the products of two of them is two shops' business: the customer agreed to hear from each
 * of them apart, and their prices are in two currencies that nothing adds up.
 *
 * A message that speaks for no shop, which is every message while storefronts are off, is written exactly as it always was.
 */
final class MarketingStorefront
{
    /**
     * The lines of each shop a cart holds, in the order the cart holds them, keyed by the shop's country. Lines whose product belongs to no
     * country are left out where another line names a shop, because no shop could show them, and are the whole answer, under the empty key,
     * where none does. That is every cart while storefronts are off.
     *
     * @param Collection<int, Cart> $cartLines
     * @param array<int, string>|null $countries the country of each product, from a caller that read them for many carts at once
     * @return array<string, Collection<int, Cart>>
     */
    public static function linesOfEachShop(Collection $cartLines, ?array $countries = null): array
    {
        $countries ??= StorefrontCatalog::countriesOfProducts(productIds: $cartLines->pluck('product_id')->all());

        $shops = $cartLines->sortBy('id')->groupBy(static fn (Cart $line): string => $countries[(int) $line->product_id] ?? '')->all();

        return count($shops) > 1 ? array_diff_key($shops, ['' => true]) : $shops;
    }

    /** Runs the callback with this shop in force, and puts back what was in force before. */
    public static function speakingFor(?string $country, Closure $callback): mixed
    {
        $context = $country === null ? null : StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $country);

        return $context === null ? $callback() : $context->serve(callback: $callback);
    }

    /** Sends one e-mail as this shop: through its own account, in the language its recipient reads. */
    public static function mail(?string $country, string $email, Closure $send): mixed
    {
        if ($country === null) {
            return $send();
        }

        return self::speakingFor(country: $country, callback: static fn (): mixed => app(MessageLanguage::class)->asTheRecipientReads(
            userType: 'customer',
            sentTo: $email,
            callback: static fn (): mixed => app(MailAccount::class)->forThisMessage(callback: $send),
        ));
    }

    /**
     * What this shop is called in its own messages: the brand its customers know, and the country, spelled as the website's store chooser spells
     * it. A brand that already names the country is not made to name it twice.
     */
    public static function nameOf(string $country): string
    {
        return self::speakingFor(country: $country, callback: static function () use ($country): string {
            $brand = trim((string) getWebConfig(name: 'company_name'));
            $store = StorefrontChoice::nameOf(country: $country);

            return Str::contains($brand, $store, ignoreCase: true) ? $brand : trim("{$brand} {$store}");
        });
    }
}
