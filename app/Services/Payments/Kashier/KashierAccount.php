<?php

namespace App\Services\Payments\Kashier;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\CredentialField;

/** What one contract with Kashier is written down as, and what is missing or contradicts itself in it. */
final class KashierAccount
{
    public const MERCHANT = 'merchant_id';

    public const SECRET_KEY = 'secret_key';

    /** Kashier calls it the Payment API Key. It makes the hash of an order and proves a notification. */
    public const PAYMENT_KEY = 'payment_api_key';

    /** How long an InstaPay request lasts. The documentation gives no unit, so the value is the contract's. */
    public const INSTAPAY_VALIDITY = 'instapay_validity';

    /** Where the answer carries the text of the QR. The documentation does not say, so it is the contract's as well. */
    public const INSTAPAY_QR_AT = 'instapay_qr_at';

    public const LENDER_NAMES = 'lender_names';

    /** @return list<CredentialField> */
    public static function fields(): array
    {
        return [
            new CredentialField(name: self::MERCHANT, words: 'kashier_merchant_id', isSecret: false, help: 'kashier_merchant_id_stands_under_the_user_name_in_its_dashboard'),
            new CredentialField(name: self::SECRET_KEY, words: 'secret_key', help: 'kashier_secret_key_needs_sessions_write_and_transactions_read_and_write'),
            new CredentialField(name: self::PAYMENT_KEY, words: 'kashier_payment_api_key', help: 'kashier_payment_api_key_proves_that_a_notification_is_from_kashier'),
            new CredentialField(name: self::INSTAPAY_VALIDITY, words: 'kashier_instapay_validity', isSecret: false, isRequired: false, help: 'kashier_instapay_validity_is_written_as_the_contract_says'),
            new CredentialField(name: self::INSTAPAY_QR_AT, words: 'kashier_instapay_qr_field', isSecret: false, isRequired: false, help: 'kashier_names_the_qr_field_without_it_no_qr_is_asked_for'),
            new CredentialField(name: self::LENDER_NAMES, words: 'kashier_lender_names', isSecret: false, isRequired: false, help: 'kashier_lender_names_are_written_as_in_this_example'),
        ];
    }

    public static function merchantOf(AccountInUse $account): string
    {
        return trim((string) $account->secret(self::MERCHANT));
    }

    /** One word for what keeps this account from being asked anything, null where nothing does. */
    public static function gapIn(AccountInUse $account): ?string
    {
        $secretKey = (string) $account->secret(self::SECRET_KEY);

        return match (true) {
            self::merchantOf(account: $account) === '' => 'merchant_missing',
            self::isNoKey($secretKey) || self::isNoKey((string) $account->secret(self::PAYMENT_KEY)) => 'keys_missing',
            $account->externalMerchant !== null && $account->externalMerchant !== self::merchantOf(account: $account) => 'another_merchant',
            // Older keys carry no mark, and nothing is said of those.
            str_starts_with($secretKey, $account->isTest() ? 'ksk_live_' : 'ksk_test_') => 'keys_of_another_environment',
            default => null,
        };
    }

    /** The name the page of Kashier is given for a lender, null where neither the documentation nor the contract says it. */
    public static function lenderOnThePage(AccountInUse $account, string $programme): ?string
    {
        preg_match_all('/([a-z_]+)\s*=\s*([A-Za-z0-9_\-]+)/', (string) $account->secret(self::LENDER_NAMES), $written, PREG_SET_ORDER);

        return array_column($written, 2, 1)[$programme] ?? config('kashier.lenders.' . $programme);
    }

    private static function isNoKey(string $key): bool
    {
        return $key === '' || preg_match('/\s/', $key) === 1;
    }
}
