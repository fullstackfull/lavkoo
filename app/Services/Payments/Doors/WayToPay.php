<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentMethodKind;

/** One way to pay as a customer may know it: no account, no owner, no reason and no settlement. */
final readonly class WayToPay
{
    /** The ways that are the shop's own, by the name its pages, its apps and its orders have always given them. */
    private const OWN = ['cash_on_delivery' => PaymentMethodKind::CASH_ON_DELIVERY, 'wallet' => PaymentMethodKind::SHOP_WALLET, 'offline_payment' => PaymentMethodKind::MANUAL_TRANSFER];

    /** @param list<PaymentMethodKind> $kinds */
    public function __construct(
        public string $key,
        public string $title,
        public ?string $image,
        public ?string $logo,
        public array $kinds,
        public bool $isDefault,
    ) {
    }

    /**
     * The shop's own way these kinds are, or null for a gateway a customer is sent to.
     *
     * @param list<PaymentMethodKind> $kinds
     */
    public static function ownWayOf(array $kinds): ?string
    {
        $own = array_search(count($kinds) === 1 ? $kinds[0] : null, self::OWN, true);

        return $own === false ? null : $own;
    }

    public static function isTheShopsOwn(string $key): bool
    {
        return array_key_exists($key, self::OWN);
    }

    public function isAWallet(): bool
    {
        return $this->kinds === [PaymentMethodKind::MOBILE_WALLET];
    }

    public function takesCardsAlone(): bool
    {
        return in_array(PaymentMethodKind::CARD, $this->kinds, true)
            && array_filter($this->kinds, static fn (PaymentMethodKind $kind): bool => !in_array($kind, [PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY, PaymentMethodKind::GOOGLE_PAY], true)) === [];
    }

    public function asTheDefault(): self
    {
        return new self(...[...get_object_vars($this), 'isDefault' => true]);
    }

    /** @return list<string> */
    public static function ownWays(): array
    {
        return array_keys(self::OWN);
    }

    /** @return array{key_name: string, additional_datas: array{gateway_title: string, gateway_image: string}, logo_url: ?string, kinds: list<string>, is_default: bool} */
    public function toTheApp(): array
    {
        return [
            'key_name' => $this->key,
            'additional_datas' => ['gateway_title' => $this->title, 'gateway_image' => (string) $this->image],
            'logo_url' => $this->logo,
            'kinds' => array_map(static fn (PaymentMethodKind $kind): string => $kind->value, $this->kinds),
            'is_default' => $this->isDefault,
        ];
    }
}
