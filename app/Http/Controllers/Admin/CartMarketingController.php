<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\WhatsAppNotSentException;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\User;
use App\Models\NotificationTemplateMapping;
use App\Services\ChatwootService;
use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\Marketing\MarketingStorefront;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Notification\CartMarketingMarkets;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Notification\WhatsAppSenders;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketingStop;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
class CartMarketingController extends Controller
{
    public function __construct(
        private readonly StorefrontMarketingStop $marketingStop,
        private readonly StorefrontCurrency $storefrontCurrency,
        private readonly CartMarketingMarkets $markets,
        private readonly MarketingConsentGate $consentGate,
        private readonly WhatsAppSenders $senders,
    ) {
    }

    /**
     * Whoever left their basket last stands first.
     *
     * @param list<array<string, mixed>> $customers
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    private function byWhenTheyLeft(array $customers): Collection
    {
        return collect($customers)->sortByDesc('last_activity')->groupBy(fn (array $customer): string => match (true) {
            $customer['last_activity'] >= now()->subDay() => 'day',
            $customer['last_activity'] >= now()->subWeek() => 'week',
            $customer['last_activity'] >= now()->subDays(30) => 'month',
            default => 'longer',
        });
    }

    public function index(Request $request): View
    {
        // The market the screen is working on, decided once and used by both the list and the send: a list narrowed to Kuwait over a send
        // that is not narrowed is a screen that shows one thing and does another.
        $market = $this->markets->chosen($request->get('market'));
        $marketsInForce = $this->markets->inForce($request->get('market'));

        $carts = $this->markets->within(
            $this->withoutStoppedStorefronts(
                Cart::query()
                    ->where('is_guest', 0)
                    ->whereNotNull('customer_id')
                    ->get()
            ),
            $marketsInForce,
        )->groupBy('customer_id');

        $customers = [];
        $consentRequired = $this->consentGate->enabled();

        foreach ($carts as $customerId => $customerCarts) {

            $customer = User::find($customerId);

            if (!$customer || empty($customer->phone)) {
                continue;
            }

            if (!$this->holdsTheMoneyOfOneStorefront(carts: $customerCarts)) {
                continue;
            }

            $itemsCount = $customerCarts->sum('quantity');

            $cartTotal = $customerCarts->sum(function ($cart) {
                return (float) $cart->price * (int) $cart->quantity;
            });

            $lastActivity = $customerCarts->max('updated_at');

            $customers[] = [
                'customer_id' => $customer->id,
                'name' => trim(
                    ($customer->f_name ?? '') . ' ' .
                    ($customer->l_name ?? '')
                ),
                'f_name' => $customer->f_name,
                'l_name' => $customer->l_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'items_count' => $itemsCount,
                'cart_total' => $cartTotal,
                'currency_code' => $this->currencyOf(carts: $customerCarts),
                'last_activity' => $lastActivity,
                'agreed' => !$consentRequired || $this->theFirstShopThatMayWriteTo(customer: $customer, shops: MarketingStorefront::linesOfEachShop(cartLines: $customerCarts)) !== [],
            ];
        }

        $templates = NotificationTemplateMapping::query()
            ->where('provider', 'chatwoot')
            ->where('event', 'cart_marketing')
            ->where('enabled', true)
            ->get();

        return view(
            'admin-views.integrations.cart-marketing',
            compact('customers', 'templates') + [
                'groups' => $this->byWhenTheyLeft(customers: $customers),
                'senders' => $this->senders->of(markets: $market === null ? $this->markets->choices() : [$market]),
                'marketChoices' => $this->markets->choices(),
                'mayChooseEveryMarket' => $this->markets->mayChooseEveryMarket(),
                'market' => $market,
                'mayMarket' => $this->markets->mayMarket(),
            ]
        );
    }




    public function send(Request $request): RedirectResponse
{
    $validated = $request->validate([
        'mapping_id' => [
            'required',
            'integer',
            'exists:notification_template_mappings,id',
        ],

        'customer_ids' => [
            'required',
            'array',
            'min:1',
        ],

        'customer_ids.*' => [
            'integer',
            'exists:users,id',
        ],
    ]);

    $mapping = NotificationTemplateMapping::query()
        ->where('id', $validated['mapping_id'])
        ->where('provider', 'chatwoot')
        ->where('event', 'cart_marketing')
        ->where('enabled', true)
        ->first();

if (!$mapping) {
    return redirect()
        ->route('admin.integrations.cart-marketing.index')
        ->with(
            'error',
            translate('the_chosen_template_is_not_there_or_is_switched_off')
        );
}

    if (!$this->markets->mayMarket()) {
        return redirect()
            ->route('admin.integrations.cart-marketing.index')
            ->with('error', translate('your_countries_grant_no_market_to_send_cart_marketing_in') . '.');
    }

    // The same market the list was narrowed by, so a customer id that the list never showed cannot be sent to by
    // posting the form by hand. The chooser's value travels with the form for exactly this.
    $marketsInForce = $this->markets->inForce($request->get('market'));

    // Asked once: with the gate off no consent row is read and this send is what it has always been.
    $consentRequired = $this->consentGate->enabled();

    if ($consentRequired && !MarketingUnsubscribeLink::hasAPlaceIn(variableMapping: $mapping->variable_mapping)) {
        return redirect()
            ->route('admin.integrations.cart-marketing.index')
            ->with('error', translate('this_whatsapp_template_has_no_unsubscribe_link'));
    }

    // The platform's one account. Where a cart can be placed in a market, the account is the one of the shop each message speaks for instead.
    $chatwoot = $this->markets->applies() ? null : app(ChatwootService::class);

    $sent = 0;
    $failed = 0;
    $skipped = 0;
    $errors = [];

    foreach ($validated['customer_ids'] as $customerId) {

        try {

            $customer = User::find($customerId);

            if (!$customer || empty($customer->phone)) {
                throw new WhatsAppNotSentException(
                    'Customer or phone number not found.'
                );
            }

            $carts = Cart::query()
                ->where('customer_id', $customerId)
                ->where('is_guest', 0)
                ->get();

            if ($carts->isEmpty()) {
                throw new WhatsAppNotSentException(
                    'Customer cart is empty.'
                );
            }

            $carts = $this->withoutStoppedStorefronts($carts);

            if ($carts->isEmpty()) {
                throw new WhatsAppNotSentException(
                    'Customer cart is in a storefront that may not sell.'
                );
            }

            $carts = $this->markets->within($carts, $marketsInForce);

            if ($carts->isEmpty()) {
                throw new WhatsAppNotSentException(
                    'Customer cart is not in the market this send is for.'
                );
            }

            $shops = MarketingStorefront::linesOfEachShop(cartLines: $carts);

            if ($consentRequired) {
                $shops = $this->theFirstShopThatMayWriteTo(customer: $customer, shops: $shops);
            }

            if ($shops === []) {
                // Not an error: an administrator picking a customer who has not agreed is told, and nothing is sent.
                $skipped++;
                continue;
            }

            // A message about the carts of one shop is that shop's. One about several, or about products of none, is the platform's own.
            $shop = count($shops) === 1 ? (array_key_first($shops) ?: null) : null;
            $carts = $shop === null ? $carts : $shops[$shop];

            if ($shop === null && !$this->holdsTheMoneyOfOneStorefront(carts: $carts)) {
                throw new WhatsAppNotSentException(
                    'Customer carts are in two storefronts, each with its own money.'
                );
            }

            MarketingStorefront::speakingFor(country: $shop, callback: fn () => $this->sendTemplate(
                chatwoot: $chatwoot ?? app(ChatwootService::class),
                mapping: $mapping,
                customer: $customer,
                carts: $carts,
                shop: $shop,
            ));

            $sent++;

        } catch (WhatsAppNotSentException $refusal) {

            $failed++;

            $errors[] = translate('customer') . ' #' . $customerId . ': ' . RefusalInWords::of($refusal->getMessage());

        } catch (\Throwable $e) {

            $failed++;

            $errors[] = translate('customer') . ' #' . $customerId . ': ' . translate('something_went_wrong');

            \Illuminate\Support\Facades\Log::error(
                'Cart marketing send failed',
                [
                    'customer_id' => $customerId,
                    'template' => $mapping->template_name,
                    'error' => $e->getMessage(),
                ]
            );
        }
    }

  if ($failed > 0) {
    return redirect()
        ->route('admin.integrations.cart-marketing.index')
        ->with(
            'error',
            strtr(translate('messages_sent_and_failed'), [':sent' => $sent, ':failed' => $failed]) . '. ' .
            implode(' | ', $errors)
        );
}

// Nothing is appended while the consent gate is off, where $skipped can only be 0: the message an administrator
// reads today stays the message they read.
$skippedNote = $skipped > 0
    ? ' ' . translate('skipped_for_lack_of_whatsapp_marketing_consent') . ": {$skipped}."
    : '';

if ($sent === 0) {
    return redirect()
        ->route('admin.integrations.cart-marketing.index')
        ->with('error', translate('nothing_was_sent') . '.' . $skippedNote);
}

return redirect()
    ->route('admin.integrations.cart-marketing.index')
    ->with(
        'success',
        translate('the_message_was_handed_over_for_this_many_customers') . ": {$sent}." . $skippedNote
    );
}



/** Sends one customer the approved template, filled in about these carts, through this account. */
private function sendTemplate(ChatwootService $chatwoot, NotificationTemplateMapping $mapping, User $customer, Collection $carts, ?string $shop): void
{
    $template = $chatwoot->getWhatsAppTemplate($mapping->template_name, $mapping->template_language);

    if (!$template) {
        throw new WhatsAppNotSentException('WhatsApp template not found in Chatwoot.');
    }

    // The readable text of the message, which is what the conversation shows.
    $content = '';

    foreach ($template['components'] ?? [] as $component) {
        if (($component['type'] ?? null) === 'BODY') {
            $content = $component['text'] ?? '';
            break;
        }
    }

    if ($this->consentGate->enabled() && !MarketingUnsubscribeLink::hasAPlaceIn(variableMapping: $mapping->variable_mapping, templateText: $content)) {
        throw new WhatsAppNotSentException(translate('this_whatsapp_template_has_no_unsubscribe_link'));
    }

    $bodyParams = [];

    foreach ($mapping->variable_mapping ?? [] as $variable => $field) {
        $bodyParams[(string) $variable] = (string) ($this->resolveMarketingField(field: $field, customer: $customer, carts: $carts, shop: $shop) ?? '');
    }

    foreach ($bodyParams as $variable => $value) {
        $content = str_replace('{{' . $variable . '}}', $value, $content);
    }

    $chatwoot->sendWhatsAppTemplate(
        phone: $customer->phone,
        templateName: $mapping->template_name,
        content: $content,
        bodyParams: $bodyParams,
        language: $mapping->template_language,
        category: $mapping->template_category ?? 'MARKETING',
        name: trim(($customer->f_name ?? '') . ' ' . ($customer->l_name ?? '')) ?: null,
    );
}

/**
 * The first of these shops, in the order the customer filled their carts, that this customer agreed to hear from on WhatsApp, or none.
 *
 * A message speaks for one shop (MarketingStorefront). A customer whose carts are in two of them is written to about the carts of the one they
 * agreed to, and is not written to by either when they agreed to neither.
 *
 * @param array<string, Collection<int, Cart>> $shops
 * @return array<string, Collection<int, Cart>>
 */
private function theFirstShopThatMayWriteTo(User $customer, array $shops): array
{
    foreach ($shops as $country => $carts) {
        if ($this->consentGate->allowsPerson(
            customerId: (int) $customer->id,
            email: $customer->email,
            market: MarketingMarket::ofTheShop(country: $country, customerId: (int) $customer->id),
            channel: MarketingConsent::CHANNEL_WHATSAPP,
            purpose: MarketingConsent::PURPOSE_CART_MARKETING,
        )) {
            return [$country => $carts];
        }
    }

    return [];
}

/**
 * The carts a template may be sent about: a message that invites a purchase does not go about a storefront that may not sell.
 */
private function withoutStoppedStorefronts(Collection $carts): Collection
{
    $stopped = $this->marketingStop->stoppedCartGroups(
        channel: NotificationTypeRegistry::WHATSAPP,
        type: NotificationTypeRegistry::CART_MARKETING,
        cartGroupIds: $carts->pluck('cart_group_id')->unique()->values()->all(),
    );

    return $carts->reject(fn (Cart $cart): bool => in_array((string) $cart->cart_group_id, $stopped, true))->values();
}

/**
 * Whether one figure can be written for these carts. The message and the list carry the money of the whole cart, and while each storefront
 * trades in its own currency the amounts of two of them are in two currencies that nothing converts between (gcc.storefronts.currency), so
 * there is no such figure: a customer whose carts span two storefronts is left out rather than sent a number in no currency. Nothing is
 * asked while that switch is off, where every storefront reads the platform's own currency settings and the amounts can be added.
 */
/** The code of the money some carts of one customer are priced in: that of the storefront their goods are in. */
private function currencyOf(Collection $carts): string
{
    return withinTheMarketOf(
        market: $this->countriesOf(carts: $carts)[0] ?? null,
        callback: static fn (): string => getCurrencyCode(),
    );
}

/** @return list<string> the countries the goods of some carts are sold in, a country named once for each cart group that holds some of its goods */
private function countriesOf(Collection $carts): array
{
    $countries = StorefrontCatalog::countriesOfCartGroups(
        cartGroupIds: $carts->pluck('cart_group_id')->unique()->values()->all(),
    );

    return array_values(array_filter(array_merge(...array_values($countries)), static fn (string $country): bool => $country !== ''));
}

private function holdsTheMoneyOfOneStorefront(Collection $carts): bool
{
    if (!$this->storefrontCurrency->isEnabled()) {
        return true;
    }

    return count(array_unique($this->countriesOf(carts: $carts))) <= 1;
}

protected function resolveMarketingField(
    string $field,
    $customer,
    $carts,
    ?string $shop
): mixed {
    if ($field === MarketingUnsubscribeLink::TEMPLATE_FIELD) {
        return MarketingUnsubscribeLink::forCustomer(
            customerId: (int) $customer->id,
            market: MarketingMarket::ofTheShop(country: $shop, customerId: (int) $customer->id),
            channel: MarketingConsent::CHANNEL_WHATSAPP,
            purpose: MarketingConsent::PURPOSE_CART_MARKETING,
        );
    }

    if (str_starts_with($field, 'customer.')) {

        $key = substr(
            $field,
            strlen('customer.')
        );

        if ($key === 'full_name') {
            return trim(
                ($customer->f_name ?? '') . ' ' .
                ($customer->l_name ?? '')
            );
        }

        return data_get($customer, $key);
    }

    if (str_starts_with($field, 'cart.')) {

        $key = substr(
            $field,
            strlen('cart.')
        );

        if ($key === 'items_count') {
            return $carts->sum('quantity');
        }

        if ($key === 'total') {
            return amountWithoutCode(
                amount: $carts->sum(static fn ($cart): float => (float) $cart->price * (int) $cart->quantity),
                currencyCode: $this->currencyOf(carts: $carts),
            );
        }

        return data_get(
            $carts->first(),
            $key
        );
    }

    return null;
}
}