<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\ChosenWay;

/** One way to pay as a customer may know it: no account, no owner, no reason and no settlement. */
final readonly class WayToPay
{
    /** The ways that are the shop's own, by the name its pages, its apps and its orders have always given them. */
    private const OWN = ['cash_on_delivery' => PaymentMethodKind::CASH_ON_DELIVERY, 'wallet' => PaymentMethodKind::SHOP_WALLET, 'offline_payment' => PaymentMethodKind::MANUAL_TRANSFER];

    /**
     * @param list<PaymentMethodKind> $kinds
     * @param string|null $gateway whose account it is, and with it `way`, where the list names a way and not a gateway; neither leaves the server
     * @param bool $mayHavePlans whether somebody can be asked for plans to choose between ({@see PlansToChoose})
     * @param bool $staysOpen whether the number it gives cannot be cancelled, which the customer is told before they choose it
     */
    public function __construct(
        public string $key,
        public string $title,
        public ?string $image,
        public ?string $logo,
        public array $kinds,
        public bool $isDefault,
        public ?string $gateway = null,
        public ?ChosenWay $way = null,
        public bool $staysOpen = false,
        public bool $mayHavePlans = false,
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

    /** Whether a customer who sends this back chose a way, such as `instapay` or `pay_later:valu`, and no gateway by its own name. */
    public static function isTheNameOfAWay(string $key): bool
    {
        return !self::isTheShopsOwn($key) && PaymentMethodKind::tryFrom(strstr($key, ':', before_needle: true) ?: $key) !== null;
    }

    public function isAWallet(): bool
    {
        return $this->kinds === [PaymentMethodKind::MOBILE_WALLET];
    }

    /** What choosing it means, in one sentence; null where the customer goes to the page of a provider and comes back. */
    public function meaning(): ?string
    {
        $meaning = match (count($this->kinds) === 1 ? $this->kinds[0] : null) {
            PaymentMethodKind::PAY_CODE => translate('you_get_a_number_and_pay_with_it_at_an_outlet_or_in_an_app'),
            PaymentMethodKind::INSTAPAY => translate('you_scan_a_code_or_agree_to_a_request_in_your_app'),
            PaymentMethodKind::MOBILE_WALLET => translate('you_agree_to_the_payment_in_your_wallet'),
            PaymentMethodKind::PAY_LATER, PaymentMethodKind::BANK_INSTALMENTS => translate('you_pay_in_parts_once_the_company_has_agreed'),
            default => null,
        };

        return implode(' ', array_filter([$meaning, $this->staysOpen ? translate('this_number_cannot_be_cancelled_so_you_cannot_pay_another_way_until_it_ends') : null])) ?: null;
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

    /** @return array{key_name: string, additional_datas: array{gateway_title: string, gateway_image: string}, logo_url: ?string, kinds: list<string>, text: ?string, is_default: bool, has_plans?: true} */
    public function toTheApp(): array
    {
        return [
            'key_name' => $this->key,
            'additional_datas' => ['gateway_title' => $this->title, 'gateway_image' => (string) $this->image],
            'logo_url' => $this->logo,
            'kinds' => array_map(static fn (PaymentMethodKind $kind): string => $kind->value, $this->kinds),
            'text' => $this->meaning(),
            'is_default' => $this->isDefault,
        ] + ($this->mayHavePlans ? ['has_plans' => true] : []);
    }
}
