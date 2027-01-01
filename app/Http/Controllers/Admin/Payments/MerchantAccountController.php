<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Contracts\Repositories\PaymentAccountCheckRepositoryInterface;
use App\Exceptions\GatewayAccountRefusedException;
use App\Http\Requests\Admin\Payments\MerchantAccountRequest;
use App\Http\Requests\Admin\Payments\StopRequest;
use App\Services\AuditLogger;
use App\Services\Payments\Panel\AccountsInSight;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\GatewayEdits;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\SettingsMovedOn;
use App\Services\Payments\Panel\SettingsNeedAYes;
use App\Services\Payments\Panel\SettingsNotAllowed;
use App\Services\Payments\Panel\SettingsRefused;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** A merchant account: opened, given its keys, looked at, and stopped at once in one market or in all of them. */
class MerchantAccountController extends PaymentPanelController
{
    public function __construct(
        SettingsDesk $desk,
        MarketsOfTheShop $markets,
        WordsOfAChange $words,
        private readonly MerchantAccounts $accounts,
        private readonly AccountsInSight $sight,
        private readonly GatewayOverview $overview,
        private readonly GatewayEdits $edits,
        private readonly AuditLogger $audit,
    ) {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function store(MerchantAccountRequest $request): RedirectResponse
    {
        abort_unless(May::canIn(permission: May::CHANGE_KEYS, markets: [$request->market()->key]), 403);

        try {
            $account = $this->accounts->open(account: $request->account());
        } catch (GatewayAccountRefusedException $refusal) {
            return $this->refused(refusal: $refusal)->withInput($request->except(['keys', '_token', 'current_password']));
        }

        $this->audit->record(
            action: 'payments.account_opened',
            subject: ['type' => 'merchant_account', 'id' => $account->id],
            after: ['gateway' => $account->gateway, 'label' => $account->label, 'company' => $account->companyId, 'environment' => $account->environment, 'keys_held' => $account->keysHeld],
            country: $account->country,
        );
        ToastMagic::success(translate('the_account_is_there_switched_off_and_serves_no_market_yet'));

        return redirect()->route('admin.payments.gateways.accounts.contract', ['account' => $account->id]);
    }

    public function update(MerchantAccountRequest $request, int $account): RedirectResponse
    {
        $card = $this->card(id: $account);
        abort_unless($this->sight->mayWriteTheKeysOf(account: $card, content: $this->desk->inForce()->content), 403);

        try {
            $written = $this->accounts->write(id: $card->id, label: $request->label(), isSharedOutside: $request->boolean('is_shared_outside'), secrets: $request->keysTyped(), adminId: auth('admin')->id());
        } catch (GatewayAccountRefusedException $refusal) {
            return $this->refused(refusal: $refusal);
        }

        // Which keys were written, and never one of them.
        $this->audit->record(
            action: 'payments.account_written',
            subject: ['type' => 'merchant_account', 'id' => $card->id],
            before: ['label' => $card->label, 'shared_outside' => $card->isSharedOutside, 'keys_held' => $card->keysHeld],
            after: ['label' => $written->label, 'shared_outside' => $written->isSharedOutside, 'keys_held' => $written->keysHeld, 'keys_written' => array_keys(array_filter($request->keysTyped()))],
            country: $card->country,
        );
        ToastMagic::success(translate('Updated_successfully'));

        return back();
    }

    public function check(int $account, PaymentAccountCheckRepositoryInterface $checks): RedirectResponse
    {
        $card = $this->card(id: $account);
        abort_unless($this->sight->mayWriteTheKeysOf(account: $card, content: $this->desk->inForce()->content), 403);
        try {
            $check = $this->accounts->check(id: $card->id, adminId: auth('admin')->id());
        } catch (GatewayAccountRefusedException $refusal) {
            return $this->refused(refusal: $refusal);
        }
        $checks->keep(accountId: $card->id, check: $check, adminId: auth('admin')->id());
        $this->audit->record(action: 'payments.account_checked', subject: ['type' => 'merchant_account', 'id' => $card->id], after: ['asked' => $check->asked, 'passed' => $check->passed], country: $card->country);

        $said = WordsOfPaying::named($check->words) . ' — ' . translate($check->asked ? 'the_provider_was_asked' : 'the_provider_was_not_asked');
        $check->passed ? ToastMagic::success($said) : ToastMagic::error($said);

        return back();
    }

    /** For a provider that cannot be asked from here: a person looked there and says that these keys are of this merchant. */
    public function confirm(int $account): RedirectResponse
    {
        $card = $this->card(id: $account);
        abort_unless(May::canIn(permission: May::APPROVE_LINKS, markets: $this->sight->feltIn(account: $card, content: $this->desk->inForce()->content) ?: null), 403);
        try {
            $this->accounts->confirm(id: $card->id, adminId: auth('admin')->id());
        } catch (GatewayAccountRefusedException $refusal) {
            return $this->refused(refusal: $refusal);
        }
        $this->audit->record(action: 'payments.account_confirmed', subject: ['type' => 'merchant_account', 'id' => $card->id], before: ['confirmed' => $card->isVerified], after: ['confirmed' => true], country: $card->country);
        ToastMagic::success(translate('this_account_may_take_payments_where_it_is_on'));

        return back();
    }

    /** What stopping would do, before it is done. */
    public function stopping(StopRequest $request, int $account): View
    {
        $card = $this->card(id: $account);
        $inForce = $this->desk->inForce();
        $after = $this->stopped(content: $inForce->content, card: $card, market: $request->market());

        return $this->page(view: 'stop', draft: $this->desk->draft(), data: [
            'account' => $card,
            'gateway' => $this->overview->describe(key: $card->gateway),
            'market' => $request->market(),
            'served' => $inForce->content->marketsOf(account: $card->id),
            'withoutAWay' => $this->desk->takesTheLastWayFrom(before: $inForce->content, after: $after),
            'version' => $inForce->version,
        ]);
    }

    public function stop(StopRequest $request, int $account): RedirectResponse
    {
        $card = $this->card(id: $account);

        try {
            $this->desk->publishOnly(
                edit: fn (SettingsContent $content): SettingsContent => $this->stopped(content: $content, card: $card, market: $request->market()),
                seenVersion: $request->integer('version'),
                evenWithoutAWay: $request->boolean('even_without_a_way'),
                words: $request->validated('words'),
            );
        } catch (SettingsNotAllowed $refusal) {
            $this->tellWhatIsNotAllowed(refusal: $refusal);

            return back();
        } catch (SettingsMovedOn|SettingsNeedAYes|SettingsRefused) {
            ToastMagic::warning(translate('look_at_this_again_before_you_stop_it'));

            return back();
        }

        ToastMagic::success(translate('it_is_stopped'));

        return redirect()->route('admin.payments.gateways.show', ['gateway' => $card->gateway, 'section' => 'accounts']);
    }

    private function stopped(SettingsContent $content, AccountCard $card, ?string $market): SettingsContent
    {
        return $market === null
            ? $this->edits->stoppedEverywhere(content: $content, account: $card)
            : $this->edits->stoppedInMarket(content: $content, account: $card, market: $market);
    }

    /** One that the employee is not shown answers like one that is not there. */
    private function card(int $id): AccountCard
    {
        abort_unless(May::seesAccounts(), 403);

        return $this->sight->find(id: $id, content: $this->desk->inForce()->content) ?? abort(404);
    }

    private function refused(GatewayAccountRefusedException $refusal): RedirectResponse
    {
        ToastMagic::error($refusal->shown);

        return back();
    }
}
