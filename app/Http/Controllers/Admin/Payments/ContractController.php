<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Exceptions\GatewayAccountRefusedException;
use App\Http\Requests\Admin\Payments\ContractRequest;
use App\Http\Requests\Admin\Payments\PreviewRequest;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\SecondApprover;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\Data\AccountInAShop;
use App\Services\Payments\Panel\AccountsInSight;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\ContractFacts;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\TestOfAnAccount;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use App\Services\Storefront\StorefrontCountry;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The contract behind a merchant account, step by step: whose it is, its keys, what it allows, whether it fits, and how it stands in each shop. */
class ContractController extends PaymentPanelController
{
    public function __construct(
        SettingsDesk $desk,
        MarketsOfTheShop $markets,
        WordsOfAChange $words,
        private readonly MerchantAccounts $accounts,
        private readonly AccountsInSight $sight,
        private readonly GatewayOverview $overview,
        private readonly AuditLogger $audit,
        private readonly SecondApprover $approver,
    ) {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function create(Request $request, string $gateway): View
    {
        $description = $this->overview->describe(key: $gateway);
        abort_if($description === null || $description->fields === [], 404);
        $market = $this->markets->chosen(market: $request->string('market')->toString()) ?? abort(404);
        $country = StorefrontCountry::of($market->key);

        return $this->page(view: 'contract-new', draft: $this->desk->draft(), data: [
            'gateway' => $description,
            'market' => $market,
            'contract' => new ContractFacts(contractCountry: $country, merchantCountry: $country),
            'standingAlready' => array_filter($this->sight->all(content: $this->desk->inForce()->content), static fn (AccountCard $card): bool => $card->gateway === $description->key),
        ]);
    }

    public function show(PreviewRequest $request, int $account, TestOfAnAccount $test, SettlementsInSight $settlements): View
    {
        $card = $this->card(id: $account);
        $draft = $this->desk->draft();
        $seen = $this->markets->seen();
        $market = $request->market() ?? abort(404);

        return $this->page(view: 'contract', draft: $draft, data: [
            'account' => $card,
            'gateway' => $this->overview->describe(key: $card->gateway) ?? abort(404),
            'contract' => $card->contract,
            'mayWrite' => $this->mayWrite(card: $card),
            'standing' => array_filter($this->accounts->standing(id: $card->id), static fn (AccountInAShop $one): bool => $one->market === null || isset($seen[$one->market])),
            'seesSettlements' => $settlements->isOpen(),
            'market' => $market,
            'context' => $request->context(),
            'basket' => $request->basket(),
            'tested' => $request->has('channel') ? $test->of(account: $card, content: $draft->content, context: $request->context()) : null,
            'all' => $this->sight->all(content: $draft->content),
            'companies' => $this->markets->companies(),
            'currencies' => $this->markets->currencies(),
        ]);
    }

    public function update(ContractRequest $request, int $account): RedirectResponse
    {
        $card = $this->card(id: $account);
        abort_unless($this->mayWrite(card: $card), 403);

        try {
            $written = $this->accounts->writeContract(id: $card->id, contract: $request->contract());
        } catch (GatewayAccountRefusedException $refusal) {
            ToastMagic::error($refusal->shown);

            return back()->withInput($request->only('contract'));
        }
        $this->audit->record(
            action: 'payments.contract_written',
            subject: ['type' => 'merchant_account', 'id' => $card->id],
            before: $card->contract->toFacts(),
            after: $written->contract->toFacts() + ($this->approver->isOn(action: GuardedAction::CredentialChange) ? [] : ['approved_alone' => true]),
            country: $card->country,
        );
        ToastMagic::success(translate('Updated_successfully'));

        return back();
    }

    private function mayWrite(AccountCard $card): bool
    {
        return $card->isGoverned && $this->sight->mayWriteTheKeysOf(account: $card, content: $this->desk->inForce()->content);
    }

    /** One that the employee is not shown answers like one that is not there. */
    private function card(int $id): AccountCard
    {
        abort_unless(May::seesAccounts(), 403);

        return $this->sight->find(id: $id, content: $this->desk->inForce()->content) ?? abort(404);
    }
}
