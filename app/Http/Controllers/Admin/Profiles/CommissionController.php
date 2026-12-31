<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Models\ApprovalRequest;
use App\Services\Profiles\Commission\CommissionFigures;
use App\Services\Profiles\Commission\CommissionRound;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Commission\CommissionWords;
use App\Services\Profiles\Commission\SecondPerson;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** What the people of the shop earn: how far the shop has gone with it, what is owed, and what waits for a second person. */
class CommissionController extends CommissionPages
{
    protected const WHILE_IT_IS_OFF = ['index', 'turn', 'agree'];

    public function __construct(private readonly CommissionStage $stage, private readonly SecondPerson $second)
    {
    }

    public function index(CommissionFigures $figures, ProfileSettings $settings): View
    {
        $each = $this->stage->isOn() ? $figures->each() : collect();
        $asked = $this->stage->isOn() ? $this->second->waiting() : collect();

        return view('admin-views.creator-commissions.index', [
            'stage' => $this->stage->now(),
            'since' => $this->stage->since($this->stage->now()),
            'each' => $each,
            'sums' => CommissionFigures::byCurrency($each),
            'people' => CommissionWords::people($each->pluck('profile_id')),
            'asked' => $asked,
            'me' => $this->me(),
            'somebodyElse' => $this->second->isThere(auth('admin')->user()),
            'isTheMaster' => $this->isTheMaster(),
            'keys' => array_filter(ProfileSettingRegistry::ofTheCommission(), static fn (array $rule): bool => $rule['type'] !== 'moment'),
            'settings' => $settings,
            'round' => $this->stage->isOn() ? Cache::get(CommissionRound::LAST) : null,
        ]);
    }

    public function turn(Request $request): RedirectResponse
    {
        abort_unless($this->isTheMaster(), 403);
        $sent = $request->validate(['to' => ['required', Rule::in([CommissionStage::OFF, CommissionStage::TRIAL, CommissionStage::REAL])]]);

        return $this->done(fn () => $this->stage->turn($sent['to'], $this->me()), CommissionWords::whatItDoes($sent['to']));
    }

    public function agree(Request $request): RedirectResponse
    {
        abort_unless($this->isTheMaster(), 403);
        $sent = $request->validate(['settings' => ['required', 'array'], 'notes' => ['array'], 'notes.*.code' => ['nullable', 'string', 'size:3'], 'notes.*.note' => ['nullable', 'numeric', 'gt:0']]);
        $notes = collect($sent['notes'] ?? [])->filter(static fn (array $note): bool => filled($note['code'] ?? null) && filled($note['note'] ?? null))
            ->mapWithKeys(static fn (array $note): array => [strtoupper($note['code']) => (float) $note['note']])->all();

        return $this->done(fn () => $this->stage->agree($sent['settings'] + ['commission.notes' => $notes], $this->me()), translate('saved'));
    }

    public function answer(Request $request, ApprovalRequest $asked): RedirectResponse
    {
        $sent = $request->validate(['agrees' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);

        return $this->done(
            fn () => $this->second->answer($asked, (bool) $sent['agrees'], auth('admin')->user(), $sent['note'] ?? null),
            $sent['agrees'] ? translate('you_agreed_and_it_counts_now') : translate('you_refused_and_nothing_changes'),
        );
    }
}
