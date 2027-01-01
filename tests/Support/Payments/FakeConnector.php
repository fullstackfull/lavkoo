<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A connector of a provider that does not exist, for the tests of every part. It can do everything, unless a test describes it otherwise, and it asks
 * {@see FakeProvider} the way a real one asks over the network.
 *
 * Register it with `$this->connectors(new FakeConnector())` of {@see BuildsPaymentEngineWorld}.
 */
final class FakeConnector implements PaymentConnector
{
    public const KEY = 'fake_pay';

    public const SECRET = 'api_key';

    private const PLACES = ['KWD' => 3, 'BHD' => 3, 'OMR' => 3, 'JOD' => 3];

    public readonly FakeProvider $provider;

    private readonly GatewayDescription $description;

    /** @param array<string, mixed> $described what this one says of itself otherwise, by the names of {@see GatewayDescription} */
    public function __construct(array $described = [], ?FakeProvider $provider = null)
    {
        $this->provider = $provider ?? new FakeProvider();
        $this->description = new GatewayDescription(...[
            'key' => self::KEY,
            'words' => 'digital_payment',
            'standing' => GatewayStanding::CONNECTED,
            'capabilities' => PaymentCapability::cases(),
            'methods' => [PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY],
            'fields' => [new CredentialField(name: self::SECRET, words: 'api_key')],
            'tellsOurReference' => true,
            ...$described,
        ]);
    }

    public function describe(): GatewayDescription
    {
        return $this->description;
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        $unit = $this->description->currencies[$currency] ?? ['places' => self::PLACES[$currency] ?? 2, 'step' => 1];

        return ExactAmount::of(amount: $amount, currency: $currency, places: $unit['places'], step: $unit['step']);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $this->provider->answer('start');
        $number = $this->provider->make([
            'our_reference' => $attempt->id,
            'merchant' => (string) $account->externalMerchant,
            'environment' => $account->environment,
            'units' => $attempt->route->units,
            'currency' => $attempt->route->currency,
            'paid_with' => $account->secret(self::SECRET),
            'return_to' => $returnTo,
            'notify_at' => $notifyAt,
        ]);
        if ($this->provider->losesTheNextAnswer) {
            $this->provider->losesTheNextAnswer = false;

            throw new RuntimeException('The answer was lost.');
        }

        return $this->answerOf(number: $number, redirectTo: 'https://pay.example.invalid/' . $attempt->id);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $this->provider->answer('read');

        return $this->answerOf(number: $this->numberIn(account: $account, reference: (string) $attempt->providerReference));
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $this->provider->answer('find');
        foreach ($this->provider->payments as $number => $payment) {
            if ($payment['our_reference'] === $attempt->id && $payment['merchant'] === (string) $account->externalMerchant) {
                return $this->answerOf(number: $number);
            }
        }

        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_found');
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $this->provider->answer('refund');
        $this->provider->refunds[$idempotencyKey] ??= [
            'of' => $attempt->providerReference, 'units' => $amount->units, 'currency' => $amount->currency, 'state' => $this->provider->refundsAre,
            'merchant' => (string) $account->externalMerchant,
        ];
        if ($this->provider->losesTheNextAnswer) {
            $this->provider->losesTheNextAnswer = false;

            throw new RuntimeException('The answer was lost.');
        }

        return $this->refundOf(key: $idempotencyKey);
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $this->provider->answer('readRefund');

        return isset($this->provider->refunds[$refundReference]) ? $this->refundOf(key: $refundReference) : new RefundAnswer(state: RefundState::UNKNOWN);
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return hash_equals(self::signature(body: $notification->getContent(), secret: (string) $account->secret(self::SECRET)), (string) $notification->header('X-Fake-Signature'));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $body = json_decode($notification->getContent(), true);

        return isset($body['payment']) ? new Notice(event: 'payment', eventId: $body['event'] ?? null, providerReference: $body['payment'], ourReference: $body['order'] ?? null) : null;
    }

    public function check(AccountInUse $account): ConnectionCheck
    {
        $this->provider->answer('check');

        return new ConnectionCheck(asked: true, passed: $account->secret(self::SECRET) !== 'wrong', words: 'connected', externalMerchant: $account->externalMerchant);
    }

    public static function signature(string $body, string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    private function numberIn(AccountInUse $account, string $reference): string
    {
        return $this->provider->numbersPerMerchant ? $account->externalMerchant . '|' . $reference : $reference;
    }

    private function answerOf(string $number, ?string $redirectTo = null): ProviderAnswer
    {
        $payment = $this->provider->payments[$number] ?? null;

        return $payment === null ? new ProviderAnswer(state: PaymentState::UNKNOWN) : new ProviderAnswer(
            state: $payment['state'],
            reference: $payment['number'],
            units: $payment['units'],
            currency: $payment['currency'],
            externalMerchant: $payment['merchant'],
            ourReference: $payment['our_reference'],
            redirectTo: $redirectTo,
            environment: $payment['environment'],
        );
    }

    private function refundOf(string $key): RefundAnswer
    {
        $refund = $this->provider->refunds[$key];

        return new RefundAnswer(state: $refund['state'], reference: $key, units: $refund['units'], currency: $refund['currency']);
    }
}
