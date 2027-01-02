<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Contracts\AsksAboutPlans;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use Closure;

/** The invented connector with what one of many ways adds: plans that come and go, something shown to pay with, and taking that back. */
class FakeConnectorOfManyWays extends FakeConnector implements AsksAboutPlans, EndsWhatWaits
{
    /** @var list<string> by the provider's own numbers */
    public array $plans = [];

    public ?ShownToPay $shows = null;

    /** What the provider says when what it showed is taken back. */
    public PaymentState $endsAs = PaymentState::CANCELLED;

    /** What the test looks at in the moment the provider is asked. */
    public ?Closure $whenStarted = null;

    /** @var list<Attempt> as they were handed over, in order */
    public array $started = [];

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $this->started[] = $attempt;
        ($this->whenStarted ?? static fn (): null => null)();
        $answer = parent::start(account: $account, attempt: $attempt, returnTo: $returnTo, notifyAt: $notifyAt);

        return new ProviderAnswer(...[...get_object_vars($answer), 'shown' => $this->shows, 'redirectTo' => $this->shows === null ? $answer->redirectTo : null]);
    }

    public function stillOffers(AccountInUse $account, Attempt $attempt): bool
    {
        $this->provider->answer('plan');

        return in_array($attempt->route->way?->plan, $this->plans, true);
    }

    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $this->provider->answer('end');
        if ($this->provider->payments[$attempt->providerReference]['state'] === PaymentState::WAITING) {
            $this->provider->become($attempt->id, $this->endsAs);
        }

        return $this->read(account: $account, attempt: $attempt);
    }
}
