<?php

namespace App\Services\Payments\Kashier;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use Illuminate\Contracts\Container\Container;

/**
 * Ends the collections still open for the same thing before another is begun, so that a customer who goes from the QR to the request and back never has two
 * that take money. The register sends one attempt for one thing at a time, so two presses at once meet here one after the other.
 */
final class EndsTheEarlierOne
{
    /** The register and the accounts of the engine know the connectors, so they are asked for when they are needed and not before. */
    public function __construct(private readonly Container $app)
    {
    }

    /** Null where the way is free, otherwise one word for what still stands in it. */
    public function before(Attempt $attempt, KashierFlow $next, KashierConnector $connector): ?string
    {
        $subject = PaymentAttempt::query()->whereKey($attempt->id)->value('subject');

        if ($subject === null) {
            return null;
        }

        $earlier = PaymentAttempt::query()
            ->where(['subject' => $subject, 'gateway' => KashierConnector::KEY, 'state' => PaymentState::WAITING])
            ->whereKeyNot($attempt->id)->orderBy('created_at')->get()
            ->map(static fn (PaymentAttempt $row): Attempt => $row->toAttempt())
            ->filter(static fn (Attempt $one): bool => ReadsAKashierPayment::flowOf(attempt: $one)->mustEndBefore(next: $next));

        foreach ($earlier as $one) {
            $account = $this->app->make(OpensAccounts::class)->ofAttempt(attempt: $one);

            if ($account === null) {
                return 'an_earlier_one_is_open';
            }

            $state = $this->app->make(PaymentAttempts::class)->hear(attempt: $one, answer: $connector->end(account: $account, attempt: $one))->state;

            if (!in_array($state, [PaymentState::CANCELLED, PaymentState::EXPIRED, PaymentState::FAILED], true)) {
                return $state->isMoneyTaken() ? 'an_earlier_one_was_paid' : 'an_earlier_one_is_open';
            }
        }

        return null;
    }
}
