<?php

namespace App\Services\Payments\Local\Paymob;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\ChosenWay;

/**
 * Each way to pay that has an integration number of its own at Paymob. The value is the field of the account the number is written in.
 *
 * Regions and refunds are those of the page of each way under "Payment methods" of https://developers.paymob.com/paymob-docs (cards, wallets, kiosk, bank
 * instalments 1 June 2026; BNPLs 16 June 2026; Apple Pay and Google Pay 10 December 2026; all read 1 January 2027). Tabby and Tamara, which Paymob carries
 * in the Gulf, are not here: this shop has accounts of its own with them.
 */
enum PaymobWay: string
{
    case CARD = 'integration_id';
    case WALLET = 'integration_id_wallet';
    case APPLE_PAY = 'integration_id_apple_pay';
    case GOOGLE_PAY = 'integration_id_google_pay';
    case KIOSK = 'integration_id_kiosk';
    case BANK_INSTALMENTS = 'integration_id_bank_instalments';
    case VALU = 'integration_id_valu';
    case SOUHOOLA = 'integration_id_souhoola';
    case FORSA = 'integration_id_forsa';
    case AMAN = 'integration_id_aman';
    case CONTACT = 'integration_id_contact';
    case MOGO = 'integration_id_mogo';
    case TRU = 'integration_id_tru';
    case SYMPL = 'integration_id_sympl';
    case SEVEN = 'integration_id_seven';
    case KLIVVR = 'integration_id_klivvr';
    case HALAN = 'integration_id_halan';
    case PREMIUM = 'integration_id_premium';
    case MYLO = 'integration_id_mylo';

    /** The programme of the kiosk. Paymob does not name the network behind it, so it bears no other name here. */
    public const KIOSK_NETWORK = 'paymob_kiosk';

    /**
     * Null where Paymob has no such way, or has it only together with others: its page shows all wallets under one number, so a single one cannot be
     * chosen or left out.
     */
    public static function of(ChosenWay $way): ?self
    {
        foreach (self::cases() as $one) {
            $isNamed = $one === self::BANK_INSTALMENTS || $way->programme === $one->programme();

            if ($way->kind === $one->kind() && $isNamed) {
                return $one;
            }
        }

        return null;
    }

    /** @return list<self> what a payment shows for which no way was chosen; what is paid later or elsewhere is shown only when it was asked for by name */
    public static function shownTogether(): array
    {
        return [self::CARD, self::WALLET, self::APPLE_PAY, self::GOOGLE_PAY];
    }

    public function kind(): PaymentMethodKind
    {
        return match ($this) {
            self::CARD => PaymentMethodKind::CARD,
            self::WALLET => PaymentMethodKind::MOBILE_WALLET,
            self::APPLE_PAY => PaymentMethodKind::APPLE_PAY,
            self::GOOGLE_PAY => PaymentMethodKind::GOOGLE_PAY,
            self::KIOSK => PaymentMethodKind::PAY_CODE,
            self::BANK_INSTALMENTS => PaymentMethodKind::BANK_INSTALMENTS,
            default => PaymentMethodKind::PAY_LATER,
        };
    }

    /** By the names of docs/payments/egypt.md. A bank is named by its plan and not here. */
    public function programme(): ?string
    {
        return match (true) {
            $this === self::KIOSK => self::KIOSK_NETWORK,
            $this->kind() === PaymentMethodKind::PAY_LATER => str_replace('integration_id_', '', $this->value),
            default => null,
        };
    }

    public function isOfferedIn(PaymobRegion $region): bool
    {
        return match ($this) {
            self::CARD, self::APPLE_PAY => true,
            self::WALLET => in_array($region, [PaymobRegion::EGYPT, PaymobRegion::SAUDI_ARABIA], true),
            self::GOOGLE_PAY => $region === PaymobRegion::UNITED_ARAB_EMIRATES,
            default => $region === PaymobRegion::EGYPT,
        };
    }

    /** @return list<string> the regions whose accounts have a number for it, empty for all of them */
    public function regions(): array
    {
        $regions = array_filter(PaymobRegion::cases(), fn (PaymobRegion $region): bool => $this->isOfferedIn(region: $region));

        return count($regions) === count(PaymobRegion::cases()) ? [] : array_column($regions, 'value');
    }

    public function givesBack(): bool
    {
        return $this !== self::KIOSK;
    }

    public function givesBackAPart(): bool
    {
        return !in_array($this, [self::KIOSK, self::SEVEN, self::PREMIUM], true);
    }

    /** The customer is given a number to pay with elsewhere, and no page of Paymob says how long it lives or how to end it. */
    public function staysOpen(): bool
    {
        return $this === self::KIOSK;
    }

    /** The key of the name of its field. */
    public function words(): string
    {
        return match ($this) {
            self::CARD => 'paymob_card_integration_number',
            self::WALLET => 'paymob_mobile_wallet_integration_number',
            default => 'paymob_' . str_replace('integration_id_', '', $this->value) . '_integration_number',
        };
    }

    public function help(): string
    {
        return in_array($this, self::shownTogether(), true)
            ? 'paymob_integration_numbers_are_in_settings_payment_integrations'
            : 'paymob_number_of_a_way_of_egypt_is_in_settings_payment_integrations';
    }
}
