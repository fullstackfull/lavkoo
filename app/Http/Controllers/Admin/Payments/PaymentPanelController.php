<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\Panel\Data\DraftOnTheDesk;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\SettingsNotAllowed;
use App\Services\Payments\Panel\WordsOfAChange;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** What the pages of the gateways share: the draft at their head, and one way to write into it. */
abstract class PaymentPanelController extends Controller
{
    public function __construct(
        protected readonly SettingsDesk $desk,
        protected readonly MarketsOfTheShop $markets,
        protected readonly WordsOfAChange $words,
    ) {
    }

    /** @param array<string, mixed> $data */
    protected function page(string $view, DraftOnTheDesk $draft, array $data = []): View
    {
        return view("admin-views.payments.gateways.$view", $data + ['draft' => $draft, 'markets' => $this->markets->seen(), 'isOneMarket' => $this->markets->isOnlyOne()]);
    }

    /** @param callable(SettingsContent): SettingsContent $edit */
    protected function kept(callable $edit): RedirectResponse
    {
        try {
            $draft = $this->desk->write(edit: $edit);
            ToastMagic::success($draft->isBegun ? translate('kept_in_your_draft_nothing_is_in_force_yet') : translate('nothing_is_different_from_what_is_in_force'));
        } catch (SettingsNotAllowed $refusal) {
            $this->tellWhatIsNotAllowed(refusal: $refusal);
        }

        return back();
    }

    protected function tellWhatIsNotAllowed(SettingsNotAllowed $refusal): void
    {
        $said = array_unique(array_map(fn ($change): string => $this->words->of(change: $change)['what'], array_slice($refusal->changes, 0, 3)));
        ToastMagic::error(translate('you_may_not_change_this_in_every_market_it_is_felt_in') . ': ' . sideBySide($said));
    }
}
