<?php

namespace App\Services\Checkout;

use App\Models\ShippingAddress;
use App\Services\Identity\GuestIdentifier;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Services\ShippingAddressService;
use App\Utils\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The e-mail address of whoever is ordering: the one of the account, else of the address of the order, else of another address the customer saved.
 *
 * One that is typed at the checkout is kept with the address of the order and never written into the account, where it would be a way to sign in that nobody proved.
 */
final class EmailOfTheCustomer
{
    public const FIELD = 'customer_email';

    public function __construct(
        private readonly GuestIdentifier $guests,
        private readonly WhatAGuestReadsBack $readBack,
        private readonly ShippingAddressService $addresses,
    ) {
    }

    /** What is known of it without asking the customer, or null. */
    public function known(Request $request): ?string
    {
        $user = Helpers::getCustomerInformation($request);
        $ofTheAccount = $user === 'offline' ? null : self::wellFormed($user->getAttribute('email'));

        if ($ofTheAccount !== null) {
            return $ofTheAccount;
        }

        $saved = $this->addressesOfTheCaller(request: $request)?->whereNotNull('email')->latest('id')->get(['id', 'email'])
            ->filter(static fn (ShippingAddress $address): bool => self::wellFormed($address->email) !== null);
        $ofThisOrder = $this->addressIdsOf(request: $request);

        return self::wellFormed(($saved?->first(static fn (ShippingAddress $address): bool => in_array((int) $address->id, $ofThisOrder, true)) ?? $saved?->first())?->email);
    }

    /** What the customer typed beside the order, or null when it is no e-mail address. */
    public function typed(Request $request): ?string
    {
        return self::wellFormed($request->input(self::FIELD));
    }

    /** Keeps what was typed with the addresses of this order that have none, so the customer is not asked a second time. */
    public function keep(Request $request, string $email): void
    {
        $ids = $this->addressIdsOf(request: $request);
        $ofThisOrder = $ids === [] ? null : $this->addressesOfTheCaller(request: $request)?->whereKey($ids)->get();

        foreach ($ofThisOrder ?? [] as $address) {
            if (self::wellFormed($address->email) === null) {
                $this->addresses->amend(address: $address, attributes: ['email' => $email], structuredFor: static fn (): array => []);
            }
        }

        $request->attributes->set(self::FIELD, $email);
    }

    /** The address a gateway is told: the one it was told before, and where that is empty what the market's rule found. */
    public static function orWhatWasFound(Request $request, mixed $email): mixed
    {
        return empty($email) ? $request->attributes->get(self::FIELD, $email) : $email;
    }

    /** @return Builder<ShippingAddress>|null the saved addresses of the customer, or null for a guest who is not proven to be the caller */
    private function addressesOfTheCaller(Request $request): ?Builder
    {
        $user = Helpers::getCustomerInformation($request);

        if ($user !== 'offline') {
            return ShippingAddress::query()->where(['customer_id' => $user->getAttribute('id'), 'is_guest' => 0]);
        }

        $guestId = $this->isOfTheApp($request) ? $request->input('guest_id') : session('guest_id');

        return $guestId && $this->guests->belongsToTheCaller($guestId) ? $this->readBack->savedAddressesOf(query: ShippingAddress::query(), guestId: $guestId) : null;
    }

    /** @return list<int> */
    private function addressIdsOf(Request $request): array
    {
        $named = $this->isOfTheApp($request)
            ? [$request->input('address_id'), $request->input('billing_address_id')]
            : [session('address_id'), session('billing_address_id')];

        return array_values(array_filter(array_map(static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0, $named)));
    }

    private function isOfTheApp(Request $request): bool
    {
        return $request->is('api/*') || $request->input('payment_request_from') === 'app';
    }

    private static function wellFormed(mixed $email): ?string
    {
        $email = is_string($email) ? trim($email) : '';

        return strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }
}
