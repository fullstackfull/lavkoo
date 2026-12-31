<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Models\Profile\ProfileCommissionLine;
use App\Services\AuditLogger;
use App\Services\Profiles\Commission\CommissionFigures;
use App\Services\Profiles\Commission\CommissionLines;
use App\Services\Profiles\Commission\CommissionSheet;
use App\Services\Profiles\Commission\CommissionWords;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What each line of an order came to for somebody. */
class CommissionLineController extends CommissionPages
{
    private const ON_A_PAGE = 30;

    public function __construct(private readonly CommissionLines $lines, private readonly CommissionFigures $figures)
    {
    }

    public function index(): View
    {
        $lines = $this->asked()->with(['product', 'movements'])->latest('id')->paginate(self::ON_A_PAGE)->withQueryString();

        return view('admin-views.creator-commissions.lines', [
            'lines' => $lines,
            'counts' => $this->asked(withState: false)->toBase()->groupBy('status')->select('status', DB::raw('count(*) as lines_of_it'))->pluck('lines_of_it', 'status')->all(),
            'state' => $this->state(),
            'person' => (int) requestString('person'),
            'people' => CommissionWords::people(ProfileCommissionLine::query()->distinct()->pluck('profile_id')),
            'isTrial' => $this->showsATrial(),
            'mayApprove' => !$this->figures->speaksOfATrial() && !$this->showsATrial(),
        ]);
    }

    public function decide(Request $request): RedirectResponse
    {
        $sent = $request->validate(['lines' => ['required', 'array', 'max:200'], 'lines.*' => ['integer']]);
        $approved = 0;

        return $this->done(function () use ($sent, &$approved): void {
            $approved = $this->lines->approve(array_map(intval(...), $sent['lines']), $this->me());
        }, translate('what_was_ready_is_approved'));
    }

    public function one(Request $request, int $line): RedirectResponse
    {
        $sent = $request->validate(['do' => ['required', Rule::in(['hold', 'let_go', 'refuse'])], 'reason' => ['required_unless:do,let_go', 'nullable', 'string', 'max:300']]);

        return $this->done(fn () => match ($sent['do']) {
            'hold' => $this->lines->hold($line, $sent['reason'], $this->me()),
            'refuse' => $this->lines->refuse($line, $sent['reason'], $this->me()),
            'let_go' => $this->lines->letGo($line, $this->me()),
        }, translate('saved'));
    }

    public function export(CsvDownload $download, CommissionSheet $sheet, AuditLogger $audit): StreamedResponse
    {
        $audit->record(action: 'creator_commission.lines_exported', context: ['state' => $this->state(), 'person' => (int) requestString('person'), 'trial' => $this->showsATrial()]);

        return $download->stream('commission-' . now()->toDateString() . '.csv', $sheet->headingsOfTheLines(), $download->limited($sheet->rowsOf($this->asked()), translate('the_file_stops_here_choose_a_shorter_time')));
    }

    /** @return Builder<ProfileCommissionLine> what the address asks for */
    private function asked(bool $withState = true): Builder
    {
        $person = (int) requestString('person');

        return ProfileCommissionLine::query()->where('is_trial', $this->showsATrial())
            ->when($person > 0, static fn (Builder $lines): Builder => $lines->where('profile_id', $person))
            ->when($withState && $this->state() !== null, fn (Builder $lines): Builder => $lines->where('status', $this->state()));
    }

    private function state(): ?string
    {
        $state = requestString('state');

        return in_array($state, ProfileCommissionLine::STATES, true) ? $state : null;
    }

    private function showsATrial(): bool
    {
        return $this->figures->speaksOfATrial() || requestString('trial') === '1';
    }
}
