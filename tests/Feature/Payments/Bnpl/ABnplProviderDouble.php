<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplNotice;
use App\Services\Payments\Bnpl\BnplPaymentIntent;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A buy-now-pay-later provider, as the platform half sees one.
 *
 * It exists because **no adapter exists**, deliberately (the owner's Q-09 and Q-33), and the whole point of
 * {@see BnplProvider} being an interface is that everything above it can be driven and proved before one does. This
 * double answers whatever a test tells it to, counts the calls it was given, and remembers the idempotency keys it
 * saw -- which is how "the provider was asked once" is asserted rather than assumed.
 *
 * It is not a model of Tabby or of Tamara and must never become one: the day an adapter is written, it is written
 * against the provider's own documentation, and this file does not change.
 */
final class ABnplProviderDouble implements BnplProvider
{
    /** What an HTTP client's exception carries: the request it was sending. No log line may repeat it. */
    public const A_PERSONS_DETAIL = 'buyer@example.test';

    /** @var list<array{operation: string, amount: ?string, key: string}> every call, in order */
    public array $calls = [];

    /** @var array<string, BnplProviderOutcome> what one method answers, where a test needs two methods to disagree */
    private array $answers = [];

    /** @var array<string, bool> the methods whose answer is lost on the way back */
    private array $unanswered = [];

    /** @var list<Closure> what happens while the provider is still holding a request, one per call */
    private array $meanwhile = [];

    /** What the last start was handed: the only place a test may look at a customer's details, since nothing stores them. */
    public ?BnplPaymentIntent $intent = null;

    /** Why the last refund was asked for, in the words the provider was given. */
    public ?string $reason = null;

    /** Whose merchant account the last question was asked through, null while none was named. */
    public ?PaymentGatewayAccount $account = null;

    /** @var Closure(Request): ?BnplNotice|null where this provider writes which payment a delivery is about; null for our identifier at the top */
    private ?Closure $names = null;

    /** Is every delivery this provider's own? Asked of the account it was bound to, so it is remembered by the credentials it was asked with. */
    public bool $vouches = true;

    /** @var list<string> the gateways' accounts, by country, this provider cannot be spoken through */
    public array $cannotSpeakThrough = [];

    public function __construct(
        private readonly string $gateway = 'tabby',
        private ?BnplProviderOutcome $next = null,
    ) {
    }

    public function willAnswer(BnplProviderOutcome $outcome): self
    {
        $this->next = $outcome;

        return $this;
    }

    /** One method answers this, whatever the others do. Also makes a method answer again that was losing its answers. */
    public function willAnswerTo(string $method, BnplProviderOutcome $outcome): self
    {
        $this->answers[$method] = $outcome;
        unset($this->unanswered[$method]);

        return $this;
    }

    /** The request arrives and no answer comes back, which is what a timeout looks like from here. */
    public function willNotAnswer(string $method): self
    {
        $this->unanswered[$method] = true;

        return $this;
    }

    /** @param Closure(Request): ?BnplNotice $names */
    public function writesItsDeliveriesAs(Closure $names): self
    {
        $this->names = $names;

        return $this;
    }

    /** Something else happens while the provider is holding the next request: the window every overlap lives in. */
    public function whileTheNextIsHeld(Closure $meanwhile): self
    {
        $this->meanwhile[] = $meanwhile;

        return $this;
    }

    /** How many times one operation was actually asked of the provider. */
    public function timesAsked(string $operation): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $operation));
    }

    public function gateway(): string
    {
        return $this->gateway;
    }

    public function through(PaymentGatewayAccount $account): self
    {
        if (in_array($account->storefront_country, $this->cannotSpeakThrough, true)) {
            throw new RuntimeException('This account has no key that can be read. It was: ' . self::A_PERSONS_DETAIL);
        }

        $this->account = $account;

        return $this;
    }

    public function paymentNamedIn(Request $notification): ?BnplNotice
    {
        $identifier = $notification->input('external_identifier');

        return $this->names !== null
            ? ($this->names)($notification)
            : (is_string($identifier) && $identifier !== '' ? new BnplNotice(externalIdentifier: $identifier) : null);
    }

    public function vouchesFor(Request $notification): bool
    {
        return $this->vouches;
    }

    public function start(BnplPaymentIntent $intent, string $externalIdentifier): BnplProviderOutcome
    {
        $this->intent = $intent;

        return $this->answer(method: 'start', amount: $intent->amount, key: $externalIdentifier);
    }

    public function read(string $providerReference): BnplProviderOutcome
    {
        return $this->answer(method: 'read', amount: null, key: $providerReference);
    }

    public function find(string $externalIdentifier): BnplProviderOutcome
    {
        return $this->answer(method: 'find', amount: null, key: $externalIdentifier);
    }

    public function capture(string $providerReference, string $amount, string $currency, string $idempotencyKey): BnplProviderOutcome
    {
        return $this->answer(method: 'capture', amount: $amount, key: $idempotencyKey);
    }

    public function cancel(string $providerReference, string $idempotencyKey): BnplProviderOutcome
    {
        return $this->answer(method: 'cancel', amount: null, key: $idempotencyKey);
    }

    public function refund(string $providerReference, string $amount, string $currency, string $idempotencyKey, ?string $reason = null): BnplProviderOutcome
    {
        $this->reason = $reason;

        return $this->answer(method: 'refund', amount: $amount, key: $idempotencyKey);
    }

    public function readOperation(string $providerReference, Operation $operation, string $idempotencyKey): BnplProviderOutcome
    {
        return $this->answer(method: 'readOperation', amount: null, key: $idempotencyKey);
    }

    private function answer(string $method, ?string $amount, string $key): BnplProviderOutcome
    {
        $this->calls[] = ['operation' => $method, 'amount' => $amount, 'key' => $key];

        $meanwhile = array_shift($this->meanwhile);
        if ($meanwhile !== null) {
            $meanwhile();
        }
        if ($this->unanswered[$method] ?? false) {
            throw new RuntimeException('The connection was lost. The request being sent was: ' . self::A_PERSONS_DETAIL);
        }

        return $this->answers[$method] ?? $this->next ?? new BnplProviderOutcome(status: AttemptStatus::Authorised);
    }
}
