<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Models\ApprovalRequest;
use App\Services\ApprovalEngine;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\ApprovalInbox;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The approvals inbox (Phase 3 — spec item 82).
 *
 * The operable surface of the reusable approval engine: every pending request from any workflow in
 * one queue, actioned in one place. An administrator is shown, and may decide, what belongs to a
 * module and a country of theirs (`ApprovalAccess`). The engine enforces that the approver is not
 * the maker, that one person cannot approve twice and that a request is decided once; this
 * controller only carries the admin's identity into it.
 */
class ApprovalController extends BaseController
{
    public function __construct(
        private readonly ApprovalEngine $engine,
        private readonly ApprovalInbox $inbox,
        private readonly ApprovalAccess $access,
    ) {
    }

    public function index(Request|null $request, ?string $type = null): View|RedirectResponse
    {
        $admin = auth('admin')->user();

        if (!$this->inbox->isOpenTo(admin: $admin)) {
            ToastMagic::error(translate('access_Denied') . '!');

            return redirect()->route('admin.dashboard.index');
        }

        $filters = ['workflow' => $request?->get('workflow'), 'status' => $request?->get('status')];
        $requests = $this->inbox->requests(admin: $admin, workflow: $filters['workflow'], status: $filters['status']);

        return view('admin-views.marketplace.approvals', [
            'requests' => method_exists($requests, 'appends') ? $requests->appends($request?->all() ?? []) : $requests,
            'workflows' => $this->inbox->workflows(admin: $admin),
            'filters' => $filters,
            'inbox' => $this->inbox,
            'askers' => $this->inbox->namesOfTheAskers(requests: $requests),
            'signatures' => $this->inbox->signaturesOn(requests: $requests),
            'signedIn' => $admin,
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        return $this->decide($id, approve: true, note: $request->get('note'));
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        return $this->decide($id, approve: false, note: $request->get('note'));
    }

    private function decide(int $id, bool $approve, ?string $note): RedirectResponse
    {
        $approval = ApprovalRequest::find($id);
        if (!$approval) {
            ToastMagic::error(translate('approval_request_not_found'));

            return back();
        }

        $admin = auth('admin')->user();
        $refusal = $this->access->refusal(request: $approval, admin: $admin) ?? $this->answerOfTheEngine(approval: $approval, approve: $approve, note: $note);

        if ($refusal !== null) {
            // The reasons are translation keys — "the person who requested cannot approve", "this
            // request belongs to a module you do not manage" — so the admin sees exactly why.
            ToastMagic::error(translate($refusal));

            return back();
        }

        ToastMagic::success(translate($approve ? 'approval_recorded' : 'request_rejected'));

        return back();
    }

    /** Hands the decision over, and says why it was not taken, or null when it was. */
    private function answerOfTheEngine(ApprovalRequest $approval, bool $approve, ?string $note): ?string
    {
        $admin = auth('admin')->user();
        $decision = $approve ? $this->engine->approve(...) : $this->engine->reject(...);
        $result = $decision($approval, actorId: $admin->getKey(), actorType: 'admin', actorName: $admin->name ?? $admin->f_name ?? null, note: $note);

        return $result['ok'] ? null : $result['reason'];
    }
}
