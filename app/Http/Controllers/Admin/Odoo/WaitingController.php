<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Engine\Centre;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Engine\UnknownWrites;
use App\Services\Odoo\Engine\WaitingRoom;
use App\Services\Odoo\Engine\Words;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What only a person can end: approvals, writes whose end is unknown, values changed on both sides, and what found no place. */
class WaitingController extends Controller
{
    private const OF_A_PAGE = 20;

    public function __construct(private readonly WaitingRoom $room, private readonly UnknownWrites $unknown, private readonly Centre $centre)
    {
    }

    public function index(Request $request): View
    {
        $asked = $request->validate(['kind' => ['nullable', Rule::in(WaitingRoom::KINDS)], 'stream' => ['nullable', 'integer']]);
        $streamId = isset($asked['stream']) ? (int) $asked['stream'] : null;
        $counts = $this->room->counts($streamId);
        // Opened without a question, the page answers with what waits, the approvals first.
        $kind = $asked['kind'] ?? array_key_first(array_filter($counts)) ?? WaitingRoom::APPROVALS;

        return view('admin-views.odoo.engine.waiting', [
            'kind' => $kind, 'counts' => $counts, 'rows' => $this->room->waiting($kind, $streamId)->paginate(self::OF_A_PAGE)->withQueryString(),
            'streams' => collect($this->centre->streams())->keyBy(static fn (array $stream): int => $stream['row']->id), 'streamId' => $streamId,
        ]);
    }

    public function approval(Request $request, int $row): RedirectResponse
    {
        $asked = $request->validate(['is_given' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:190', 'required_if:is_given,0']]);

        return $this->said($this->room->answerApproval(approvalId: $row, isGiven: (bool) $asked['is_given'], adminId: $this->admin(), reason: $asked['reason'] ?? null));
    }

    public function conflict(Request $request, int $row): RedirectResponse
    {
        $asked = $request->validate(['wins' => ['required', Rule::in(['shop', 'odoo'])], 'shown' => ['required', 'string', 'size:64']]);

        return $this->said($this->room->answerConflict(conflictId: $row, wins: $asked['wins'], shown: $asked['shown'], adminId: $this->admin()));
    }

    public function unknown(Request $request, int $row): RedirectResponse
    {
        $asked = $request->validate(['is_there' => ['required', 'boolean'], 'remote_id' => ['nullable', 'integer', 'min:1', 'required_if:is_there,1'], 'reason' => ['required', 'string', 'max:190']]);
        try {
            return $this->said($asked['is_there']
                ? $this->unknown->isThisOne(writeId: $row, remoteId: (int) $asked['remote_id'], adminId: $this->admin(), reason: $asked['reason'])
                : $this->unknown->isNotThere(writeId: $row, adminId: $this->admin(), reason: $asked['reason']));
        } catch (OdooStoppedHere $stopped) {
            SafeToast::warning(translate('odoo_it_did_not_happen'), Words::reason($stopped->reason) ?? $stopped->reason);

            return back();
        }
    }

    public function event(Request $request, int $row): RedirectResponse
    {
        $asked = $request->validate(['do' => ['required', Rule::in(['again', 'leave', 'stream'])], 'stream' => ['nullable', 'integer', 'required_if:do,stream'], 'reason' => ['nullable', 'string', 'max:190', 'required_if:do,leave']]);

        return $this->said(match ($asked['do']) {
            'again' => $this->room->tellAgain(eventId: $row, adminId: $this->admin()),
            'leave' => $this->room->leaveOut(eventId: $row, adminId: $this->admin(), reason: $asked['reason']),
            'stream' => $this->room->putInScope(eventId: $row, scopeId: (int) $asked['stream'], adminId: $this->admin()),
        });
    }

    public function heard(int $row): RedirectResponse
    {
        return $this->said($this->room->hearAgain(heardId: $row, adminId: $this->admin()));
    }

    private function said(bool $isDone): RedirectResponse
    {
        $isDone ? SafeToast::success(translate('saved')) : SafeToast::warning(translate('odoo_it_stands_differently_now'));

        return back();
    }

    private function admin(): int
    {
        return (int) auth('admin')->id();
    }
}
