<?php

namespace App\Http\Controllers\Admin\Payments\Settlements;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Payments\SettlementProfileRequest;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementProfile;
use App\Services\Payments\Settlements\Enums\ProfileState;
use App\Services\Payments\Settlements\FiguresOfASource;
use App\Services\Payments\Settlements\NotSettled;
use App\Services\Payments\Settlements\Panel\ChoicesOfSettlements;
use App\Services\Payments\Settlements\Panel\SettlementQuestion;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use App\Services\Payments\Settlements\ProfileBook;
use Carbon\CarbonImmutable;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The merchant accounts: their rules from a day, and what the statements of each come to. */
class SettlementAccountController extends Controller
{
    public function __construct(private readonly SettlementsInSight $sight, private readonly ProfileBook $book, private readonly ChoicesOfSettlements $choices)
    {
    }

    public function index(): View
    {
        abort_unless($this->sight->isOpen(), 404);
        $accounts = $this->choices->accounts();

        return view('admin-views.payment-settlements.accounts', [
            'accounts' => $accounts,
            'profiles' => $this->profiles()->whereIn('merchant_account_id', $accounts->pluck('id'))->get()->groupBy('merchant_account_id'),
        ]);
    }

    public function show(Request $request, string $account, FiguresOfASource $figures): View
    {
        abort_unless($this->sight->isOpen(), 404);
        $account = $this->account($account);
        $asked = SettlementQuestion::of($request);
        $from = $asked->from ?? CarbonImmutable::today()->startOfMonth()->toDateString();
        $profiles = $this->profiles()->where('merchant_account_id', $account->id)->with('tariffs')->latest('starts_on')->latest('id')->get();
        // A statement speaks of every market the account takes money in.
        $sources = $this->sight->isEverywhere() ? $profiles->where('state', ProfileState::Approved)->pluck('statement_source_id')->filter()->unique() : collect();

        return view('admin-views.payment-settlements.account', [
            'account' => $account,
            'profiles' => $profiles,
            'from' => $from,
            'until' => $asked->until,
            'figures' => $sources->mapWithKeys(static fn (int $source): array => [$source => $figures->between(source: $source, from: $from, until: $asked->until)]),
            'sight' => $this->sight,
            'markets' => $this->sight->names(),
        ]);
    }

    public function create(string $account): View
    {
        abort_unless($this->sight->isOpen(), 404);

        return $this->form(new PaymentSettlementProfile(['merchant_account_id' => $this->account($account)->id, 'time_zone' => config('app.timezone'), 'starts_on' => CarbonImmutable::today(), 'days_of_grace' => 0]));
    }

    public function store(SettlementProfileRequest $request, string $account): RedirectResponse
    {
        $account = $this->account($account);
        $profile = $this->book->write(profile: null, says: ['merchant_account_id' => $account->id] + $request->says(), charges: $request->charges());
        ToastMagic::success(translate('the_rules_are_written_and_wait_to_be_proposed'));

        return redirect()->route('admin.payment-settlements.profiles.edit', $profile->id);
    }

    public function edit(string $profile): View
    {
        return $this->form($this->find($profile));
    }

    public function update(SettlementProfileRequest $request, string $profile): RedirectResponse
    {
        $row = $this->find($profile);

        return $this->answer(fn () => $this->book->write(profile: $row, says: $request->says(), charges: $request->charges()), translate('the_rules_are_written_and_wait_to_be_proposed'));
    }

    public function startFrom(string $profile): RedirectResponse
    {
        $new = $this->book->startFrom($this->decided($profile)->load('tariffs'));

        return redirect()->route('admin.payment-settlements.profiles.edit', $new->id);
    }

    public function propose(string $profile): RedirectResponse
    {
        $row = $this->decided($profile);

        return $this->answer(fn () => $this->book->propose(profile: $row, by: auth('admin')->id()), translate('another_person_looks_at_it_now'));
    }

    public function approve(string $profile): RedirectResponse
    {
        $row = $this->decided($profile);

        return $this->answer(fn () => $this->book->approve(profile: $row, by: auth('admin')->id()), translate('the_rules_hold_from_their_day'));
    }

    public function sendBack(string $profile): RedirectResponse
    {
        $row = $this->decided($profile);

        return $this->answer(fn () => $this->book->sendBack(profile: $row, by: auth('admin')->id()), translate('the_rules_are_a_draft_again'));
    }

    public function end(Request $request, string $profile): RedirectResponse
    {
        $row = $this->decided($profile);
        $day = $request->validate(['day' => ['required', 'date_format:Y-m-d']])['day'];

        return $this->answer(fn () => $this->book->end(profile: $row, on: $day), translate('no_payment_after_that_day_is_taken_under_these_rules'));
    }

    public function closeUntil(Request $request, string $profile): RedirectResponse
    {
        $row = $this->decided($profile);
        $day = $request->validate(['day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']])['day'];

        return $this->answer(fn () => $this->book->closeUntil(profile: $row, day: $day), translate('the_books_of_these_days_are_closed'));
    }

    private function form(PaymentSettlementProfile $profile): View
    {
        return view('admin-views.payment-settlements.profile', [
            'profile' => $profile->loadMissing(['account', 'tariffs']),
            'mayDecide' => $this->sight->mayDecide($profile->market) || (!$profile->exists && collect($this->sight->markets())->contains(fn (string $market): bool => $this->sight->mayDecide($market))),
            'isMine' => $profile->proposed_by === auth('admin')->id(),
            'markets' => $this->sight->names(),
            'companies' => $this->choices->companies(),
        ]);
    }

    private function account(string $account): PaymentGatewayAccount
    {
        return $this->choices->accounts()->firstWhere('id', (int) $account) ?? abort(404);
    }

    private function profiles()
    {
        return $this->sight->narrow(PaymentSettlementProfile::query());
    }

    private function find(string $profile): PaymentSettlementProfile
    {
        abort_unless($this->sight->isOpen(), 404);

        return $this->profiles()->findOrFail($profile);
    }

    private function decided(string $profile): PaymentSettlementProfile
    {
        $row = $this->find($profile);
        abort_unless($this->sight->mayDecide($row->market), 403);

        return $row;
    }

    private function answer(callable $step, string $done): RedirectResponse
    {
        try {
            $step();
            ToastMagic::success($done);
        } catch (NotSettled $refusal) {
            ToastMagic::warning($refusal->getMessage());

            return back()->withInput();
        }

        return back();
    }
}
