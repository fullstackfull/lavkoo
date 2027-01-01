<?php

namespace App\Services\Payments\Doors;

use App\Enums\Markets\CustomerEmail;
use App\Services\Checkout\EmailOfTheCustomer;
use App\Services\Markets\CustomerEmailRule;
use Illuminate\Http\Request;

/** Whether the page one pays on asks for an e-mail address, by the rule of the market the request is served from. Null where the market decided nothing that asks. */
final readonly class EmailAtTheDoor
{
    public function __construct(private CustomerEmailRule $rule, private EmailOfTheCustomer $email)
    {
    }

    public function isAskedSomewhere(): bool
    {
        return in_array($this->rule->inForce(), [CustomerEmail::ALWAYS, CustomerEmail::WHEN_THE_WAY_TO_PAY_NEEDS_IT], true);
    }

    /** @param iterable<string> $gateways that are on the page */
    public function asks(Request $request, iterable $gateways): ?EmailAsked
    {
        if (!$this->isAskedSomewhere()) {
            return null;
        }
        $forEveryWay = $this->rule->asksForIt(gateway: null);
        $needIt = $forEveryWay ? [] : collect($gateways)->filter(fn (string $gateway): bool => $this->rule->asksForIt(gateway: $gateway))->unique()->values()->all();

        return $forEveryWay || $needIt !== []
            ? new EmailAsked(forEveryWay: $forEveryWay, gateways: $needIt, known: $this->email->known(request: $request))
            : null;
    }
}
