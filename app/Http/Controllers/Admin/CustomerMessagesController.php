<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Approvals\SecondApproverSettings;
use App\Services\CustomerMessages\MessageFigures;
use App\Services\CustomerMessages\MessageKind;
use App\Services\CustomerMessages\MessagePreview;
use App\Services\CustomerMessages\MessageRules;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Platform\Policy;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\View\View;

/** Which messages the shop sends to single customers by itself: a switch and a highest number for each, and what became of them. */
class CustomerMessagesController extends Controller
{
    public function __construct(private readonly Policy $policy)
    {
    }

    public function index(MessageFigures $figures, MarketingConsentGate $consent): View
    {
        return view('admin-views.customer-messages.index', [
            'kinds' => MessageKind::sentByThemselves(),
            'rules' => $this->policy->shownIn(MessageRules::GROUP),
            'values' => $this->policy->all(MessageRules::GROUP),
            'figures' => $figures->byKind(),
            'offersCanLeave' => $consent->enabled(),
        ]);
    }

    public function update(Request $request, SecondApproverSettings $guardedSettings): RedirectResponse
    {
        $validated = $request->validate($this->policy->rules(MessageRules::GROUP));
        $waits = $guardedSettings->whyThePoliciesStay(request: $request, values: $validated);

        if ($waits !== null) {
            ToastMagic::warning($waits);

            return back()->withInput($validated);
        }
        $changes = $this->policy->save($validated);
        ToastMagic::success(translate($changes === [] ? 'nothing_changed' : 'settings_updated_successfully'));

        return back();
    }

    public function letter(MessageKind $kind, MessagePreview $preview): Mailable
    {
        abort_if($kind === MessageKind::Campaign, 404);

        return $preview->of(kind: $kind);
    }
}
