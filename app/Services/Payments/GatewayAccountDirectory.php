<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Container\Attributes\Singleton;

/**
 * What an operator may be shown about each company's gateway account (D2-08, D2-09): which market and company it belongs to, which environment it is,
 * its own webhook address, and WHETHER it holds each credential.
 *
 * Never what a credential is. A row of this directory carries the NAMES of the secrets an account holds and nothing else, so a screen, a log line or a
 * console table built from it cannot print one — the same treatment App\Services\MyFatoorah\GatewayConfig gives the platform row's display shape.
 *
 * Empty while payment accounts are off or before the migration has run, so every screen that reads it is exactly what it is today.
 */
#[Singleton]
final class GatewayAccountDirectory
{
    /**
     * The one gateway whose notifications the per-account address reads.
     *
     * POST /api/payments/account/{account}/webhook hands a delivery to ONE gateway's processor (App\Http\Controllers\Api\PaymentAccountWebhookController),
     * and refuses an account of any other gateway before the body is read at all. So that address is an address for an account of this gateway, and an
     * account of any other gateway is notified at no address of its own.
     */
    private const GATEWAY_SERVED_AT_THAT_ADDRESS = GatewayConfigRepository::KEY;

    public function __construct(
        private readonly GatewayAccountRegistry $registry,
        private readonly GatewayAccountSecrets $secrets,
        private readonly LegalEntityRegistry $companies,
    ) {
    }

    /**
     * One row per configured account, ordered so the same list reads the same way twice.
     *
     * `replaced` is an account whose place another merchant has taken: it is off for new payments and finishes the ones it took.
     *
     * `company_to_file_under` is the company registered for the account's market, and is given only where the account is filed under another one.
     *
     * `agreed` is what its provider confirmed for it, by currency, and `takes_agreements` whether anything may be recorded there ({@see GatewayAgreements}).
     *
     * @return list<array{id: int, market: string, gateway: string, environment: string, company: ?string, company_id: ?int, company_to_file_under: ?int, label: ?string, active: bool, replaced: bool, webhook_url: ?string, secrets_held: list<string>, has_webhook_secret: bool, takes_agreements: bool, agreed: array<string, array<string, ?string>>}>
     */
    public function rows(?string $gateway = null): array
    {
        if (!$this->registry->isEnabled() || !$this->registry->isMigrated()) {
            return [];
        }

        $accounts = PaymentGatewayAccount::query()
            ->when($gateway !== null, static fn ($query) => $query->where('gateway', $gateway))
            ->orderBy('storefront_country')
            ->orderBy('gateway')
            ->orderBy('environment')
            ->orderBy('id')
            ->get();

        return $accounts->reject(static fn (PaymentGatewayAccount $account): bool => $account->isGovernedByAssignments())
            ->map(fn (PaymentGatewayAccount $account): array => $this->rowOf(account: $account))->values()->all();
    }

    /**
     * The address this account's notifications are delivered to, or null for an account that is notified at no address of its own.
     *
     * The same FOUR conditions the address itself applies, so the definition and the route agree rather than nearly agreeing
     * (App\Http\Controllers\Api\PaymentAccountWebhookController::readsNotificationsOf, App\Services\Payments\GatewayAccountRegistry::byWebhookToken,
     * and the token in the path):
     *
     *   THE OWNER'S LIST — a gateway the owner has not listed is read from the one platform row everywhere, notification address included. The route
     *   refuses an account of such a gateway before the body is read; without this condition here, the directory named an address at which the account
     *   is told nothing, and GCC-21 would record that address onto a payment as the address its confirmation is expected at.
     *
     *   THE GATEWAY ON THE ACCOUNT — this address hands a delivery to ONE gateway's processor and refuses an account of any other outright.
     *
     *   A TOKEN — an account without one is named by no address, so it receives nothing.
     *
     *   THE ACCOUNT ACTIVE, OR ITS MERCHANT REPLACED — `byWebhookToken()` resolves these and no other. A merchant that was replaced goes on saying what
     *   became of the payments it took, and a deactivated account is told nothing at the address its token spells. The earlier version of this method
     *   listed three conditions and applied three; the route applied four. An operator who deactivated an account was still
     *   shown its address, which is the one state where the screen said a delivery would be read and the route refused it. Found by reviewer B of the
     *   stage-C round.
     *
     * Of the two gateways the owner's shipped list holds, MyFatoorah's accounts are named their own address here and Paymob's are not: Paymob sends no
     * server-to-server notification at all -- its confirmation is the customer's return to a platform-wide address -- so a payment taken through a
     * Paymob account records no address and expects the platform one (GCC-21). On a shipped installation nothing of this is observable, because
     * per-company accounts are off and `rows()` is then empty.
     */
    public function webhookUrlOf(PaymentGatewayAccount $account): ?string
    {
        $gateway = (string) $account->gateway;

        if (!$this->registry->covers(gateway: $gateway) || $gateway !== self::GATEWAY_SERVED_AT_THAT_ADDRESS || !($account->status || !$account->isTheOneOfItsCountry())) {
            return null;
        }

        $token = (string) $account->webhook_path_token;

        return $token === '' ? null : route('payments.account.webhook', ['account' => $token]);
    }

    /** @return array{id: int, market: string, gateway: string, environment: string, company: ?string, company_id: ?int, company_to_file_under: ?int, label: ?string, active: bool, replaced: bool, webhook_url: ?string, secrets_held: list<string>, has_webhook_secret: bool, takes_agreements: bool, agreed: array<string, array<string, ?string>>} */
    private function rowOf(PaymentGatewayAccount $account): array
    {
        $held = $this->secrets->namesHeld(account: $account);

        return [
            'id' => (int) $account->id,
            'market' => (string) $account->storefront_country,
            'gateway' => (string) $account->gateway,
            'environment' => (string) $account->environment,
            'company' => $this->companyNameOf(account: $account),
            'company_id' => $account->legal_entity_id,
            'company_to_file_under' => $this->companyToFileUnder(account: $account),
            'label' => $account->label,
            'active' => (bool) $account->status,
            'replaced' => $account->isReplaced(),
            'webhook_url' => $this->webhookUrlOf(account: $account),
            'secrets_held' => array_values(array_diff($held, [GatewayAccountSecrets::WEBHOOK_SECRET])),
            'has_webhook_secret' => in_array(GatewayAccountSecrets::WEBHOOK_SECRET, $held, true),
            'takes_agreements' => $account->canHoldAnAgreement() && !$account->isReplaced(),
            'agreed' => $account->agreed_currencies ?? [],
        ];
    }

    private function companyNameOf(PaymentGatewayAccount $account): ?string
    {
        $entity = $account->legal_entity_id === null
            ? $this->companies->forCountry((string) $account->storefront_country)
            : $this->companies->byId($account->legal_entity_id);

        return $entity?->legal_name;
    }

    private function companyToFileUnder(PaymentGatewayAccount $account): ?int
    {
        $own = $this->companies->forCountry((string) $account->storefront_country)?->id;

        return in_array($account->legal_entity_id, [null, $own], true) ? null : $own;
    }
}
