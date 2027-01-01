<?php

namespace App\Services\Payments\Kashier;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentState;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Support\Carbon;

/**
 * One payment on the page of Kashier, where the card is written and the bank asks who it is. The page is made for this order, account, amount and time and
 * shows what was chosen and nothing else. No card is saved and nobody's name, address or number is sent.
 */
final class OpensAKashierPage
{
    public function __construct(private readonly KashierClient $kashier)
    {
    }

    public function open(AccountInUse $account, Attempt $attempt, ExactAmount $amount, KashierWay $way, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $isALink = $attempt->route->channel === PaymentChannel::PAY_LINK->value;
        $endsAt = Carbon::now('UTC')->addMinutes((int) config($isALink ? 'kashier.link_minutes' : 'kashier.page_minutes'))->format('Y-m-d\TH:i:s\Z');
        $reply = $this->kashier->makeSession(account: $account, session: [
            'merchantId' => KashierAccount::merchantOf(account: $account),
            'order' => $attempt->id,
            'amount' => KashierMoney::text(amount: $amount),
            'currency' => $amount->currency,
            'type' => 'one-time',
            'allowedMethods' => $way->onThePage,
            'expireAt' => $endsAt,
            'maxFailureAttempts' => (int) config('kashier.tries_on_one_page'),
            'failureRedirect' => false,
            'manualCapture' => false,
            'enable3DS' => true,
            'retrieveSavedCard' => false,
            'interactionSource' => 'ECOMMERCE',
            'display' => LanguageOfAFolder::of(app()->getLocale()) === 'ar' ? 'ar' : 'en',
            'customer' => ['reference' => $attempt->paymentRequestId],
            'merchantRedirect' => $returnTo,
            // Where the shop has no address for notifications none is named, and the one written in the dashboard of Kashier stands.
            ...($notifyAt === '' ? [] : ['serverWebhook' => $notifyAt]),
        ]);

        if (!$reply->isGood()) {
            return new ProviderAnswer(state: $reply->isTurnedDown() ? PaymentState::FAILED : PaymentState::UNKNOWN, said: $reply->said('page'));
        }

        $kept = [KashierFlow::KEPT => KashierFlow::PAGE->value, ReadsAKashierPayment::KEPT_SESSION => $reply->text('sessionId')];
        $difference = $this->differenceIn(said: $reply, account: $account, attempt: $attempt, amount: $amount);

        if ($difference !== null) {
            return new ProviderAnswer(state: PaymentState::IN_REVIEW, said: $difference, keep: $kept);
        }

        $page = $reply->text('sessionUrl');
        $shown = $isALink ? new ShownToPay(as: ShownToPay::LINK, text: $page, endsAt: $endsAt) : null;

        return new ProviderAnswer(
            state: PaymentState::WAITING,
            ourReference: $attempt->id,
            redirectTo: $page,
            said: 'page_open',
            keep: [...$kept, ...($shown === null ? [] : KashierShown::toKeep(shown: $shown))],
            environment: $account->environment,
            shown: $shown,
        );
    }

    /** Nobody is sent to a page that is for another merchant, payment or amount, of the other environment, or not at Kashier. */
    private function differenceIn(ProviderReply $said, AccountInUse $account, Attempt $attempt, ExactAmount $amount): ?string
    {
        $page = parse_url($said->text('sessionUrl')) ?: [];

        return match (true) {
            $said->text('merchantId') !== KashierAccount::merchantOf(account: $account) => 'page_of_another_merchant',
            $said->text('paymentParams.order') !== $attempt->id => 'page_of_another_payment',
            KashierMoney::unitsIn(said: $said, path: 'paymentParams.amount') !== $amount->units, $said->text('paymentParams.currency') !== $amount->currency => 'page_of_another_amount',
            !str_starts_with($said->text('clientSecret'), $account->isTest() ? 'kcs_test_' : 'kcs_live_') => 'page_of_another_environment',
            ($page['scheme'] ?? '') !== 'https' || ($page['host'] ?? '') !== config('kashier.page_host') || $said->text('sessionId') === '' => 'page_is_not_theirs',
            default => null,
        };
    }
}
