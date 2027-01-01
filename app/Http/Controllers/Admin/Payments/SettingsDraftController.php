<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Services\Payments\Panel\Data\DraftOnTheDesk;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\SettingsMovedOn;
use App\Services\Payments\Panel\SettingsNeedAYes;
use App\Services\Payments\Panel\SettingsNotAllowed;
use App\Services\Payments\Panel\SettingsRefused;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The draft of whoever is signed in: what is different, and putting it in force, bringing it over or throwing it away. */
class SettingsDraftController extends PaymentPanelController
{
    public function show(GatewayOverview $overview): View
    {
        $draft = $this->desk->draft();

        return $this->page(view: 'draft', draft: $draft, data: [
            'words' => $this->words,
            'refusals' => $draft->isBegun ? $this->desk->refusalsOf(content: $draft->content) : [],
            'withoutAWay' => $this->withoutAWay(draft: $draft),
            'waiting' => $draft->isBegun ? $overview->waitToBeMoved(content: $draft->content) : [],
            'conflicts' => session('payment_settings_conflicts', []),
        ]);
    }

    public function publish(Request $request): RedirectResponse
    {
        $said = $request->validate(['seen' => ['required', 'string', 'size:64'], 'words' => ['nullable', 'string', 'max:190']]);

        try {
            $published = $this->desk->publish(seen: $said['seen'], evenWithoutAWay: $request->boolean('even_without_a_way'), words: $said['words'] ?? null);
        } catch (SettingsNotAllowed $refusal) {
            $this->tellWhatIsNotAllowed(refusal: $refusal);

            return back();
        } catch (SettingsMovedOn) {
            ToastMagic::warning(translate('somebody_else_published_since_you_began'));

            return back();
        } catch (SettingsNeedAYes $unanswered) {
            ToastMagic::warning(translate($unanswered->withoutAWay === [] ? 'the_draft_changed_since_you_looked_at_it' : 'this_takes_the_last_way_to_pay_away'));

            return back();
        } catch (SettingsRefused) {
            ToastMagic::error(translate('some_rows_cannot_be_put_in_force'));

            return back();
        }

        ToastMagic::success(translate('version_in_force') . ' ' . $published->version);

        return redirect()->route('admin.payments.gateways.index');
    }

    public function discard(): RedirectResponse
    {
        $this->desk->discard();
        ToastMagic::success(translate('the_draft_is_thrown_away'));

        return redirect()->route('admin.payments.gateways.index');
    }

    public function bringOver(): RedirectResponse
    {
        try {
            $conflicts = $this->desk->bringOver();
        } catch (SettingsNotAllowed $refusal) {
            $this->tellWhatIsNotAllowed(refusal: $refusal);

            return back();
        }

        return redirect()->route('admin.payments.gateways.draft')->with('payment_settings_conflicts', $conflicts);
    }

    /** @return list<array{market: string, channel: string}> */
    private function withoutAWay(DraftOnTheDesk $draft): array
    {
        return $draft->isBegun && !$draft->isOvertaken() ? $this->desk->takesTheLastWayFrom(before: $draft->inForce->content, after: $draft->content) : [];
    }
}
