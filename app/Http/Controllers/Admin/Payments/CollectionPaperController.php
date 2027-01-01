<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Payments\CollectionPaperRequest;
use App\Models\PaymentCollectionMandate;
use App\Services\Payments\Panel\AccountsInSight;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PapersOfAnAccount;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Http\RedirectResponse;

/** The papers that let an account take the payments of another company: written by one person, approved by another where there is one, and taken back at once by either. */
class CollectionPaperController extends Controller
{
    public function __construct(
        private readonly PapersOfAnAccount $papers,
        private readonly AccountsInSight $sight,
        private readonly SettingsDesk $desk,
        private readonly MarketsOfTheShop $markets,
    ) {
    }

    public function store(CollectionPaperRequest $request, int $account): RedirectResponse
    {
        $said = $request->validated();
        $market = $this->markets->find(market: $said['market']);
        $card = $this->cardFor(account: $account, market: $market->key);

        return $this->told(said: translate('the_paper_is_written_and_waits_for_approval'), do: fn () => $this->papers->write(
            account: $card, market: $market, document: $said['document'], providerSaid: $said['provider_said'], from: $said['from'], until: $said['until'] ?? null, adminId: auth('admin')->id(),
        ));
    }

    public function approve(int $paper): RedirectResponse
    {
        $paper = PaymentCollectionMandate::query()->findOrFail($paper);
        $card = $this->cardFor(account: $paper->account_id, market: $paper->market);

        return $this->told(said: translate('the_paper_is_approved'), do: fn () => $this->papers->approve(
            paper: $paper, account: $card, content: $this->desk->inForce()->content, adminId: auth('admin')->id(),
        ));
    }

    public function revoke(int $paper): RedirectResponse
    {
        $paper = PaymentCollectionMandate::query()->findOrFail($paper);
        $this->cardFor(account: $paper->account_id, market: $paper->market);

        return $this->told(said: translate('the_paper_is_taken_back'), do: fn () => $this->papers->revoke(paper: $paper, adminId: auth('admin')->id()));
    }

    private function cardFor(int $account, string $market): AccountCard
    {
        $content = $this->desk->inForce()->content;
        $card = May::seesAccounts() ? $this->sight->find(id: $account, content: $content) : null;
        abort_if($card === null, 404);
        abort_unless($this->papers->mayDecide(account: $card, market: $market, content: $content), 403);

        return $card;
    }

    /** @param callable(): void $do */
    private function told(string $said, callable $do): RedirectResponse
    {
        try {
            $do();
            ToastMagic::success($said);
        } catch (DomainException $refused) {
            ToastMagic::error(WordsOfPaying::named($refused->getMessage()));
        }

        return back();
    }
}
