<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\SettingsHistory;
use App\Services\Payments\Panel\SettingsNotAllowed;
use App\Services\Payments\Panel\WordsOfAChange;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** What was in force before, who published it, and the way back to it. */
class SettingsHistoryController extends PaymentPanelController
{
    public function __construct(SettingsDesk $desk, MarketsOfTheShop $markets, WordsOfAChange $words, private readonly SettingsHistory $history)
    {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function index(?int $version = null): View
    {
        $versions = $this->history->versions();
        $open = $this->history->version(version: $version ?? $versions[0]->version ?? 0);
        abort_if($version !== null && $open === null, 404);

        return $this->page(view: 'history', draft: $this->desk->draft(), data: [
            'versions' => $versions,
            'open' => $open,
            'changes' => $open === null ? [] : $this->history->changesOfVersion(version: $open),
            'words' => $this->words,
        ]);
    }

    /** Writes the old version into the draft; it is published like every other change. */
    public function back(int $version): RedirectResponse
    {
        try {
            $draft = $this->desk->backTo(version: $version) ?? abort(404);
        } catch (SettingsNotAllowed $refusal) {
            $this->tellWhatIsNotAllowed(refusal: $refusal);

            return back();
        }

        ToastMagic::success(translate($draft->isBegun ? 'the_old_version_is_in_your_draft_look_at_it_and_publish_it' : 'nothing_is_different_from_what_is_in_force'));

        return redirect()->route('admin.payments.gateways.draft');
    }
}
