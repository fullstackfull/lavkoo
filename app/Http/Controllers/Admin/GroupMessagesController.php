<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GroupMessageRequest;
use App\Models\GroupMessage;
use App\Services\Audience\Audiences;
use App\Services\Commerce\SegmentSizes;
use App\Services\CustomerMessages\GroupMessageResults;
use App\Services\CustomerMessages\GroupMessages;
use App\Services\Notification\OperatorMarkets;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Messages the administration writes to a group, the newsletter among them: written, counted, tried out on the writer, sent at an hour, and what became of them. */
class GroupMessagesController extends Controller
{
    public function __construct(
        private readonly GroupMessages $messages,
        private readonly OperatorMarkets $markets,
        private readonly Audiences $audiences,
    ) {
    }

    public function index(GroupMessageResults $results): View
    {
        $written = GroupMessage::query()
            ->when(!$this->markets->mayActForThePlatform(), fn ($query) => $query->whereIn('market', $this->markets->choices()))
            ->latest('id')
            ->paginate(PagedList::sizeOrTheShopsDefault());

        return view('admin-views.customer-messages.groups.index', [
            'written' => $written,
            'results' => $results->of(ids: $written->pluck('id')->all()),
            'audiences' => $this->audiences->choices(),
            'markets' => $this->markets->choices(),
            'channels' => GroupMessages::CHANNELS,
            'missing' => $this->messages->whatIsMissing(),
        ]);
    }

    public function store(GroupMessageRequest $request): RedirectResponse
    {
        $message = GroupMessage::query()->create($request->written() + ['admin_id' => auth('admin')->id()]);

        return redirect()->route('admin.customer-messages.groups.show', ['message' => $message->id]);
    }

    public function show(int $message, GroupMessageResults $results, SegmentSizes $sizes): View
    {
        $found = $this->oneOfTheirs(id: $message);

        return view('admin-views.customer-messages.groups.show', [
            'message' => $found,
            'audience' => $this->audiences->nameOf(audience: $found->audience),
            'preview' => $found->isStillWritten() && $sizes->mayBeReadBy(auth('admin')->user())
                ? $this->audiences->preview(audience: $found->audience, market: $found->market, channels: $found->channels)
                : null,
            'result' => $results->of(ids: [$found->id])[$found->id] ?? null,
            'missing' => $this->messages->whatIsMissing(),
        ]);
    }

    public function tryOut(int $message): RedirectResponse
    {
        $taken = array_filter($this->messages->tryOut(message: $this->oneOfTheirs(id: $message), employee: auth('admin')->user()));

        $taken === []
            ? ToastMagic::error(translate('the_test_reached_you_on_no_channel'))
            : ToastMagic::success(translate('the_test_was_sent_to_you') . ': ' . implode(', ', array_map(translate(...), array_keys($taken))));

        return back();
    }

    public function schedule(Request $request, int $message): RedirectResponse
    {
        $found = $this->oneOfTheirs(id: $message);
        $validated = $request->validate(['leaves_at' => ['nullable', 'date', 'after:now']]);
        $missing = $this->messages->whatIsMissing();

        if ($missing !== null) {
            ToastMagic::error($missing);

            return back()->withInput();
        }
        $at = $validated['leaves_at'] ?? null;
        $this->messages->schedule(message: $found, at: $at === null ? null : Carbon::parse($at));
        ToastMagic::success(translate('it_leaves_at_the_hour_you_chose'));

        return back();
    }

    public function stop(int $message): RedirectResponse
    {
        $this->messages->stop(message: $this->oneOfTheirs(id: $message));
        ToastMagic::success(translate('whoever_did_not_get_it_yet_will_not'));

        return back();
    }

    public function destroy(int $message): RedirectResponse
    {
        $found = $this->oneOfTheirs(id: $message);
        abort_unless($found->isStillWritten(), 404);
        $found->delete();

        return redirect()->route('admin.customer-messages.groups.index');
    }

    private function oneOfTheirs(int $id): GroupMessage
    {
        $found = GroupMessage::query()->findOrFail($id);
        abort_unless($this->markets->mayActForThePlatform() || in_array($found->market, $this->markets->choices(), true), 404);

        return $found;
    }
}
