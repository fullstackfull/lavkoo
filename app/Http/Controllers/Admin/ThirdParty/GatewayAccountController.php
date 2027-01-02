<?php

namespace App\Http\Controllers\Admin\ThirdParty;

use App\Exceptions\GatewayAccountRefusedException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Http\Requests\Admin\GatewayAccountRequest;
use App\Http\Requests\Admin\GatewayAgreementRequest;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplAccountCard;
use App\Services\Payments\GatewayAccountDirectory;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAccountWriter;
use App\Services\Payments\GatewayAgreements;
use App\Services\Staff\StaffCompanyScope;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The gateway accounts of the companies on a page of the panel (D2-08): the ones of the countries the employee holds, and no other.
 *
 * Whose an account is, is asked twice and by one rule. The list is filtered here, and every action is judged before it runs by
 * {@see ScopeGatewaySettingsToStaffCountries}, which reads the account or the country the request names. Another country's account answers like one
 * that does not exist.
 *
 * What may be written is decided by {@see GatewayAccountWriter} and by nothing here: the command at the server's prompt goes through the same one. The
 * page never receives a credential. {@see GatewayAccountDirectory} gives it the NAMES of the ones an account holds, and an empty field keeps the
 * stored one.
 *
 * While accounts per company are switched off there is no account to show or to change, and the page says that and nothing else.
 */
class GatewayAccountController extends Controller
{
    public function __construct(
        private readonly GatewayAccountRegistry $registry,
        private readonly GatewayAccountDirectory $directory,
        private readonly GatewayAccountWriter $writer,
        private readonly GatewayAgreements $agreements,
        private readonly BnplAccountCard $payLater,
        private readonly StaffCompanyScope $companies,
        private readonly StaffCountryScope $countries,
    ) {
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    public function index(): View
    {
        return view('admin-views.third-party.payment-method.company-accounts', [
            'whyThereAreNone' => $this->whyThereAreNone(),
            'accounts' => array_map($this->withWhatItAgreedTo(...), array_filter(
                $this->directory->rows(),
                fn (array $account): bool => $this->companies->coversTheGatewayAccount(country: $account['market'], companyId: $account['company_id']),
            )),
            'countries' => $this->countries->narrow(countries: StorefrontResolver::fromConfig()->countriesOffered()),
            'gateways' => (array) config('gcc.storefronts.payment_accounts.gateways', []),
            'credentials' => $this->credentialNames(),
            'gatewaysOf' => $this->gatewaysOfEachCredential(),
        ]);
    }

    public function store(GatewayAccountRequest $request): RedirectResponse
    {
        $reason = $this->whyThereAreNone();

        if ($reason !== null) {
            ToastMagic::error($reason);

            return back();
        }

        return $this->written(
            write: fn (): PaymentGatewayAccount => $this->writer->open(
                country: $request->validated('country'),
                gateway: $request->validated('gateway'),
                environment: $request->validated('environment'),
                label: $request->label(),
                secrets: $request->secrets(),
            ),
            // What the new account was asked for goes back to the form when it is refused; a credential never does.
            typed: $request->only(['country', 'gateway', 'environment', 'label']),
        );
    }

    public function update(GatewayAccountRequest $request, int $account): RedirectResponse
    {
        $stored = $this->storedAccount(id: $account);

        return $this->written(write: fn (): PaymentGatewayAccount => $this->writer->write(
            account: $stored,
            company: $request->company(),
            label: $request->label(),
            secrets: $request->secrets(),
            merchant: $request->merchant(),
        ));
    }

    public function updateStatus(Request $request, int $account): RedirectResponse
    {
        $stored = $this->storedAccount(id: $account);

        return $this->written(write: fn (): PaymentGatewayAccount => $this->writer->write(
            account: $stored,
            active: $request->boolean('status'),
        ));
    }

    /** What the provider confirmed for this account in one currency, or that it is not taken any more. */
    public function updateAgreement(GatewayAgreementRequest $request, int $account): RedirectResponse
    {
        $stored = $this->storedAccount(id: $account);

        return $this->written(write: fn (): PaymentGatewayAccount => $this->writer->recordAgreement(
            account: $stored,
            currency: $request->currency(),
            agreed: $request->agreed(),
        ));
    }

    /**
     * @param callable(): PaymentGatewayAccount $write
     * @param array<string, mixed> $typed
     */
    private function written(callable $write, array $typed = []): RedirectResponse
    {
        if (config('app.mode') == 'demo') {
            ToastMagic::info(translate('this_option_is_disabled_for_demo'));

            return back();
        }

        try {
            $write();
        } catch (GatewayAccountRefusedException $refusal) {
            $missing = array_map(fn (string $name): string => $this->credentialNames()[$name], $refusal->missingCredentials);
            ToastMagic::error($refusal->shown . ($missing === [] ? '' : ': ' . implode(', ', $missing)));

            return back()->withInput($typed);
        }

        ToastMagic::success(translate('Updated_successfully'));

        return back();
    }

    /**
     * @param array<string, mixed> $account a row of the directory
     *
     * @return array<string, mixed> the same, with the currencies its form offers and, for one with a pay-later provider, what the page says of it
     */
    private function withWhatItAgreedTo(array $account): array
    {
        $currencies = $account['takes_agreements'] ? $this->agreements->currenciesToRecord(country: $account['market']) : [];

        return $account + [
            'currencies' => $currencies,
            'pay_later' => $currencies === []
                ? null
                : $this->payLater->of(gateway: $account['gateway'], country: $account['market'], environment: $account['environment']),
        ];
    }

    private function storedAccount(int $id): PaymentGatewayAccount
    {
        return $this->registry->byId(id: $id) ?? abort(404);
    }

    /** @return array<string, string> every name an account may hold a credential under, with the text the form shows for it */
    private function credentialNames(): array
    {
        return [
            'api_key' => translate('Api_Key'),
            'secret_key' => translate('secret_key'),
            'public_key' => translate('public_key'),
            'hmac' => translate('hmac'),
            'integration_id' => translate('integration_id'),
            'merchant_id' => translate('merchant_id'),
            'api_secret' => translate('api_secret'),
            'published_key' => translate('published_key'),
            'client_secret' => translate('client_secret'),
            'access_token' => translate('access_token'),
            'private_key' => translate('private_key'),
            'server_key' => translate('server_key'),
            'hash' => translate('hash'),
            'store_password' => translate('store_password'),
            'merchant_key' => translate('merchant_key'),
            'app_key' => translate('app_key'),
            'app_secret' => translate('app_secret'),
            'password' => translate('password'),
            'token' => translate('paymera_token'),
            'secure_key' => translate('fawry_secure_key'),
            'app_code' => translate('madfu_app_code'),
            'authorization' => translate('madfu_authorization'),
            'api_password' => translate('api_password'),
            'payment_api_key' => translate('kashier_payment_api_key'),
            'refund_secret_key' => translate('fastpay_refund_secret_key'),
            GatewayAccountSecrets::WEBHOOK_SECRET => translate('webhook_secret'),
            'client_id' => translate('client_id'),
            'store_id' => translate('store_id'),
            'username' => translate('username'),
            'profile_id' => translate('profile_id'),
            'base_url' => translate('base_url'),
            'supported_country' => translate('supported_country'),
            'merchant_website_link' => translate('merchant_website_link'),
            'merchant_email' => translate('merchant_email'),
        ];
    }

    /**
     * Which gateways a field is for, so that the form of an account asks for what its own provider gave and for nothing of another's. The secret a
     * notification is signed with is a field of every one of them.
     *
     * @return array<string, list<string>> the name of a credential => the gateways that have a use for it
     */
    private function gatewaysOfEachCredential(): array
    {
        $gatewaysOf = [];
        foreach ((array) config('gcc.storefronts.payment_accounts.gateways', []) as $gateway) {
            foreach ([...GatewayAccountSecrets::fieldsOf(gateway: $gateway), GatewayAccountSecrets::WEBHOOK_SECRET] as $name) {
                $gatewaysOf[$name][] = $gateway;
            }
        }

        return $gatewaysOf;
    }

    private function whyThereAreNone(): ?string
    {
        return match (true) {
            !$this->registry->isEnabled() => translate('gateway_accounts_of_the_companies_are_switched_off'),
            !$this->registry->isMigrated() => translate('the_gateway_accounts_of_the_companies_are_not_installed_yet'),
            default => null,
        };
    }
}
