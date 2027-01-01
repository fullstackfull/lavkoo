<?php

namespace App\Console\Commands;

use App\Enums\GatewayMerchant;
use App\Exceptions\GatewayAccountRefusedException;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAccountWriter;
use Illuminate\Console\Command;

/**
 * Registers or changes one company's account at one gateway, in one environment (D2-07, D2-08).
 *
 * The credentials are asked for at the prompt and HIDDEN as they are typed. They are deliberately not options: an option is written to the shell
 * history, to the process list of every user on the machine, and to whatever records the command line of a deploy. Nothing here prints a credential
 * back, and a value that is not typed keeps the one stored.
 *
 * It writes the registry only, through {@see GatewayAccountWriter}, which the panel's screen writes through as well: the account is the one of the
 * company registered for the country, and any other company is refused. A payment that was already stamped with an account keeps that stamp, so changing
 * or disabling an account never moves a payment already taken; and nothing is stamped at all until GCC_PAYMENT_ACCOUNTS is on.
 *
 * `--merchant` says whose the new credentials are. Those of the same merchant are written over the stored ones. Another merchant is given an account
 * of its own, and the one it replaces takes no new payment and finishes those it took. Without it, credentials that payments of the account still
 * need are not replaced.
 */
class PaymentGatewayAccountUpsertCommand extends Command
{
    protected $signature = 'gcc:payment-account:upsert
        {country : the storefront country whose company this account belongs to (for example KW)}
        {gateway : the gateway key (one of the keys listed in gcc.storefronts.payment_accounts.gateways)}
        {environment : test or live}
        {--label= : a name for the account, for the operator}
        {--company= : the id in legal_entities of the company registered for the country, which is the one taken when omitted; any other is refused}
        {--secrets= : which credentials to be prompted for, comma separated (for example secret_key,public_key,hmac,webhook_secret)}
        {--merchant= : same or another: whose the credentials that replace stored ones are. Needed while the account has payments to settle or refund}
        {--account= : the number of an account whose merchant was replaced, to change that one and not the account in use}
        {--new-webhook-token : issue a new unguessable token for this account\'s own webhook address}
        {--activate : make the account active, so new payments of the country are taken through it}
        {--deactivate : make the account inactive: new payments are taken through the platform settings row, payments already stamped keep this account}';

    protected $description = "Register or change one company's gateway account and its credentials";

    public function handle(GatewayAccountWriter $writer, GatewayAccountSecrets $secrets): int
    {
        $asked = $this->askedSecrets();
        $merchant = GatewayMerchant::tryFrom($this->typed(option: 'merchant'));

        if ($merchant === null && $this->typed(option: 'merchant') !== '') {
            $this->error('--merchant is same or another.');

            return self::FAILURE;
        }

        try {
            $account = $writer->accountOf(
                country: strtoupper(trim((string) $this->argument('country'))),
                gateway: trim((string) $this->argument('gateway')),
                environment: trim((string) $this->argument('environment')),
                number: $this->numberIn(option: 'account'),
            );
            $before = $account->id;

            if ($asked !== []) {
                $writer->refuseBeforeASecretIsTyped(
                    account: $account,
                    names: $asked,
                    company: $this->numberIn(option: 'company'),
                    merchant: $merchant,
                    active: $this->wantedStatus(),
                );
            }

            $account = $writer->write(
                account: $account,
                company: $this->numberIn(option: 'company'),
                label: $this->givenLabel(),
                secrets: $this->prompted(names: $asked),
                newWebhookToken: (bool) $this->option('new-webhook-token'),
                active: $this->wantedStatus(),
                merchant: $merchant,
            );
        } catch (GatewayAccountRefusedException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%s account %d for %s (%s), %s. Credentials held: %s.',
            $account->gateway,
            (int) $account->id,
            $account->storefront_country,
            $account->environment,
            $account->status ? 'active' : 'inactive',
            implode(', ', $secrets->namesHeld(account: $account->refresh())) ?: 'none',
        ));

        if ($before !== null && $before !== $account->id) {
            $this->info(sprintf('It replaces account %d, which takes no new payment and finishes the ones it took.', $before));
        }

        return self::SUCCESS;
    }

    private function typed(string $option): string
    {
        return trim((string) $this->option($option));
    }

    /** The number the operator typed, or null when none was. What is no number is 0, which names nothing of the registry and is refused like any other. */
    private function numberIn(string $option): ?int
    {
        $typed = $this->typed(option: $option);

        if ($typed === '') {
            return null;
        }

        return ctype_digit($typed) ? (int) $typed : 0;
    }

    private function givenLabel(): ?string
    {
        $label = $this->typed(option: 'label');

        return $label === '' ? null : $label;
    }

    private function wantedStatus(): ?bool
    {
        return match (true) {
            (bool) $this->option('deactivate') => false,
            (bool) $this->option('activate') => true,
            default => null,
        };
    }

    /** @return list<string> */
    private function askedSecrets(): array
    {
        $given = (string) ($this->option('secrets') ?? '');
        $allowed = array_merge(GatewayAccountSecrets::everyName(), [GatewayAccountSecrets::WEBHOOK_SECRET]);

        return array_values(array_intersect(array_map('trim', explode(',', $given)), $allowed));
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string|null>
     */
    private function prompted(array $names): array
    {
        $values = [];

        foreach ($names as $name) {
            // Hidden, and blank keeps what is stored: GatewayAccountSecrets ignores a blank value.
            $values[$name] = $this->secret(sprintf('%s (hidden; leave empty to keep the stored one)', $name));
        }

        return $values;
    }
}
