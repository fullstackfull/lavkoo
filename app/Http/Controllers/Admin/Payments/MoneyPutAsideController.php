<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Enums\Payments\PaymentState;
use App\Http\Requests\Admin\Payments\MoneyPutAsideRequest;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptDecision;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\MoneyPutAside;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Money a gateway told of that did not fit its payment, and what two people decide about it. */
class MoneyPutAsideController extends PaymentPanelController
{
    private const PER_PAGE = 25;

    public function __construct(SettingsDesk $desk, MarketsOfTheShop $markets, WordsOfAChange $words, private readonly MoneyPutAside $money)
    {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function index(): View
    {
        $attempts = $this->money->inSight(perPage: self::PER_PAGE);

        return $this->page(view: 'put-aside', draft: $this->desk->draft(), data: [
            'attempts' => $attempts, 'money' => $this->money, 'waiting' => $this->money->waiting(attempts: $attempts->getCollection()), 'adminId' => (int) auth('admin')->id(),
        ]);
    }

    public function write(MoneyPutAsideRequest $request, string $attempt): RedirectResponse
    {
        $attempt = $this->money->find(id: $attempt) ?? abort(404);
        abort_unless($this->money->mayDecide(attempt: $attempt), 403);
        $said = $request->validated();
        $by = (int) auth('admin')->id();

        return $this->told(function () use ($request, $attempt, $said, $by): string {
            $request->boolean('is_its_money')
                ? $this->money->confirm(attempt: $attempt, reference: $said['reference'], amount: $said['amount'], currency: $said['currency'], evidence: $said['evidence'], adminId: $by)
                : $this->money->release(attempt: $attempt, because: $said['evidence'], adminId: $by);

            return 'it_is_written_and_nothing_changes_until_it_is_approved';
        });
    }

    public function agree(int $decision): RedirectResponse
    {
        $decision = $this->decision(id: $decision);

        return $this->told(fn (): string => self::whatCameOfIt(attempt: $this->money->agree(decision: $decision, adminId: (int) auth('admin')->id())));
    }

    public function drop(int $decision): RedirectResponse
    {
        $decision = $this->decision(id: $decision);

        return $this->told(function () use ($decision): string {
            $this->money->drop(decision: $decision, adminId: (int) auth('admin')->id());

            return 'it_was_dropped_and_nothing_changed';
        });
    }

    private static function whatCameOfIt(PaymentAttempt $attempt): string
    {
        return match (true) {
            $attempt->state !== PaymentState::COLLECTED => 'the_order_can_be_paid_again',
            $attempt->carried_out_at !== null => 'the_payment_is_confirmed_and_the_order_is_paid',
            default => 'the_payment_is_confirmed_and_stands_in_the_list_of_payments_to_look_at',
        };
    }

    private function decision(int $id): PaymentAttemptDecision
    {
        $decision = $this->money->decision(id: $id) ?? abort(404);
        abort_unless($this->money->mayDecide(attempt: $decision->attempt), 403);

        return $decision;
    }

    /** @param callable(): string $do what is said of it, as a key to translate */
    private function told(callable $do): RedirectResponse
    {
        try {
            ToastMagic::success(WordsOfPaying::named($do()));
        } catch (DomainException $refused) {
            ToastMagic::error(WordsOfPaying::named($refused->getMessage()));

            return back()->withInput();
        }

        return back();
    }
}
