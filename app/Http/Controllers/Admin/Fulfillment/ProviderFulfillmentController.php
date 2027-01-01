<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Fulfillment\Support\SafeToast;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Controller;
use App\Models\ProviderApiLog;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Contracts\ProvidesShippingLabel;
use App\Services\Fulfillment\Data\CancelLease;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentCancellation;
use App\Services\Fulfillment\OperatorActions;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\ParcelsOnTheRoad;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\RoadOfAParcel;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\ShipmentTracker;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/** Every provider fulfillment in one place, with the recovery controls an operator needs. */
class ProviderFulfillmentController extends Controller
{
    public const ACTIONS = ['release', 'confirm-not-created', 'link', 'mark-delivered', 'mark-cancelled', 'cancel', 'redispatch', 'refresh'];

    /** Actions after which goods leave a warehouse: the route asks more of whoever takes them. */
    public const SENDS_GOODS = ['release', 'confirm-not-created', 'redispatch'];

    /** Actions that assert something a person checked: they must say what and why. */
    private const NEEDS_REASON = ['confirm-not-created', 'link', 'mark-delivered', 'mark-cancelled', 'redispatch'];

    /** Actions that tell the person what really happened, instead of the plain "Done". */
    private const ANNOUNCES_ITS_RESULT = ['release', 'confirm-not-created', 'cancel'];

    /** What the Release button said would happen, posted with it: a real send, or a rehearsal that sends nothing. */
    public const MODE_SEND = 'send';

    public const MODE_REHEARSE = 'rehearse';

    public function __construct(
        private readonly OperatorActions $actions,
        private readonly ProviderRegistry $registry,
        private readonly ShipmentTracker $tracker,
        private readonly ShipmentAccounts $accounts,
        private readonly ParcelsOnTheRoad $road,
        private readonly UnitsOfAnOrder $ownGoods,
    ) {
        // Slice 6 of the staff country scopes (GCC-14c): a provider shipment follows the order it carries. Inert while the switch is off.
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        // Named when the list is opened from an account's own page. Without one it is every shipment, whatever account each travels under.
        $account = $request->filled(AccountOfThePage::FIELD) ? (AccountOfThePage::in($request) ?? abort(404)) : null;
        $parcels = ProviderFulfillment::query()
            ->when($account !== null, static fn ($builder) => ShipmentAccounts::ofTheCountry($builder, $account->country))
            ->when($request->filled('provider'), static fn ($builder) => $builder->where('provider', $request->query('provider')));
        $stop = filter_var($request->query('stop'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => count(RoadOfAParcel::STOPS) - 1]]);
        $stop = $stop === false ? null : $stop;
        $query = (clone $parcels)->with('items.product')
            ->when($stop !== null, fn ($builder) => $this->road->standingAt(parcels: $builder, stop: $stop))
            ->when($request->filled('status'), static fn ($builder) => $builder->where('status', $request->query('status')))
            ->when($request->boolean('attention'), static fn ($builder) => $builder->where(static fn ($attention) => $attention
                ->whereIn('status', [
                    FulfillmentStatus::Held->value, FulfillmentStatus::Failed->value, FulfillmentStatus::ReconcilePending->value,
                    FulfillmentStatus::NeedsAttention->value, FulfillmentStatus::DeliveryFailed->value, FulfillmentStatus::DeliveryPostponed->value,
                ])
                ->orWhere(static fn ($blockedCancel) => $blockedCancel
                    ->whereNotNull('cancel_blocked_reason')
                    ->whereIn('status', FulfillmentStatus::activeValues()))))
            ->when($request->filled('q'), static fn ($builder) => $builder->where(static fn ($inner) => $inner
                ->where('reference', 'like', '%' . $request->query('q') . '%')->orWhere('order_id', $request->query('q'))->orWhere('tracking_number', 'like', '%' . $request->query('q') . '%')));

        return view('admin-views.fulfillment.fulfillments', [
            'fulfillments' => $query->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $request->only(['provider', 'status', 'q', 'attention', AccountOfThePage::FIELD]) + array_filter(['stop' => $stop], static fn (?int $asked): bool => $asked !== null),
            'counts' => $this->road->counts(parcels: $parcels),
            'statuses' => FulfillmentStatus::cases(),
            'providers' => ProviderCode::cases(),
        ]);
    }

    public function show(int $id): View
    {
        $fulfillment = ProviderFulfillment::with(['items.product', 'events' => static fn ($query) => $query->latest('id')->limit(50)])->findOrFail($id);

        return view('admin-views.fulfillment.fulfillment-show', [
            'fulfillment' => $fulfillment,
            'ownUnits' => $fulfillment->items->isEmpty() ? $this->ownGoods->of($fulfillment) : collect(),
            'logs' => ProviderApiLog::where('provider_fulfillment_id', $id)->latest('id')->limit(20)->get(),
            'canLabel' => $this->registry->isKnown($fulfillment->provider) && $this->registry->adapter($fulfillment->provider) instanceof ProvidesShippingLabel && $fulfillment->provider_secondary_reference !== null,
            'sendsForReal' => $this->accounts->settingsOf($fulfillment)?->bool('dry_run', true) === false,
        ]);
    }

    public function action(Request $request, int $id, string $action): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => [in_array($action, self::NEEDS_REASON, true) ? 'required' : 'nullable', 'string', 'max:255'],
            'reference' => [$action === 'link' ? 'required' : 'nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'mode' => ['nullable', 'in:' . self::MODE_SEND . ',' . self::MODE_REHEARSE],
        ]);
        $reason = (string) ($validated['reason'] ?? '');

        try {
            match ($action) {
                'release' => $this->announceSend($this->actions->release(fulfillmentId: $id, expectDryRun: isset($validated['mode']) ? $validated['mode'] === self::MODE_REHEARSE : null), $id),
                'confirm-not-created' => $this->announceSend($this->actions->confirmNotCreated($id, $reason), $id),
                'link' => $this->actions->linkReference($id, (string) $validated['reference'], $validated['tracking_number'] ?? null, $reason),
                'mark-delivered' => $this->actions->markDelivered($id, $reason),
                'mark-cancelled' => $this->actions->markCancelled($id, $reason),
                'cancel' => $this->announceCancellation($this->actions->requestCancel($id)),
                'redispatch' => $this->actions->redispatchAsNewGeneration($id, $reason),
                'refresh' => $this->refresh($id),
            };
            if (!in_array($action, self::ANNOUNCES_ITS_RESULT, true)) {
                ToastMagic::success(translate('action_done'));
            }
        } catch (InvalidArgumentException|ProviderUnavailableException $exception) {
            SafeToast::error('', $exception->getMessage());
        }

        return back();
    }

    /** Say what a send a person asked for really came to: "released" is not "accepted", and an unknown answer must not be sent again. */
    private function announceSend(string $outcome, int $id): void
    {
        [$tone, $key] = match ($outcome) {
            SubmissionResult::ACCEPTED => ['success', 'send_result_accepted'],
            SubmissionResult::DRY_RUN => ['info', 'send_result_dry_run'],
            SubmissionResult::REJECTED => ['error', 'send_result_rejected'],
            SubmissionResult::RETRYABLE => ['warning', $this->retriesByItself($id) ? 'send_result_retry' : 'send_result_retry_manual'],
            SubmissionResult::AMBIGUOUS => ['warning', 'send_result_unknown'],
            ProviderOrderDispatcher::UNAVAILABLE => ['warning', 'send_result_unavailable'],
            ProviderOrderDispatcher::MODE_CHANGED => ['warning', 'send_result_setting_changed'],
            default => $this->skippedSend($id),
        };

        ToastMagic::{$tone}(translate($key));
    }

    /**
     * The send was skipped. What the person is told follows from what the shipment is now: "already with the provider" only where the
     * provider gave it a reference, never for a shipment that was cancelled, and never for one whose send is still on the wire.
     *
     * @return array{0: string, 1: string} tone and translation key
     */
    private function skippedSend(int $id): array
    {
        $fulfillment = ProviderFulfillment::find($id);

        return match (true) {
            $fulfillment?->status === FulfillmentStatus::Cancelled => ['warning', 'send_result_cancelled'],
            $fulfillment?->status === FulfillmentStatus::Dispatching => ['info', 'send_result_in_progress'],
            $fulfillment?->status === FulfillmentStatus::ReconcilePending => ['warning', 'send_result_unknown'],
            $fulfillment?->status->isAcceptedByProvider() === true && ($fulfillment->provider_reference !== null || $fulfillment->provider_secondary_reference !== null) => ['info', 'send_result_already_sent'],
            default => ['warning', 'send_result_held'],
        };
    }

    /** A retryable answer is tried again by itself only where orders are sent automatically; otherwise it waits for a person to approve it again. */
    private function retriesByItself(int $id): bool
    {
        $fulfillment = ProviderFulfillment::find($id);

        return $fulfillment !== null && $this->accounts->settingsOf($fulfillment)?->bool('auto_dispatch', false) === true;
    }

    /** Say what a cancel request really did: "requested" is not "cancelled", and some providers cannot cancel at all. */
    private function announceCancellation(string $outcome): void
    {
        [$tone, $key] = match ($outcome) {
            FulfillmentCancellation::CANCELLED_LOCALLY => ['success', 'cancel_result_cancelled_locally'],
            CancellationResult::REQUESTED => ['success', 'cancel_result_requested'],
            FulfillmentCancellation::DEFERRED => ['info', 'cancel_result_deferred'],
            OperatorActions::CANCEL_QUEUED => ['info', 'cancel_result_queued'],
            CancelLease::ALREADY_REQUESTED => ['info', 'cancel_result_already_requested'],
            CancelLease::WAITING => ['info', 'cancel_result_waiting'],
            CancellationResult::FAILED, FulfillmentCancellation::UNAVAILABLE => ['warning', 'cancel_result_retry'],
            CancellationResult::UNSUPPORTED, CancellationResult::REFUSED, CancelLease::BLOCKED => ['warning', 'cancel_result_manual'],
            default => ['info', 'action_done'],
        };

        ToastMagic::{$tone}(translate($key));
    }

    /** Download the air waybill. The label URL is fetched from the provider on demand, never stored. */
    public function label(int $id): RedirectResponse
    {
        $fulfillment = ProviderFulfillment::findOrFail($id);

        try {
            $adapter = $this->accounts->adapterFor($fulfillment);
            $url = $adapter instanceof ProvidesShippingLabel ? $adapter->labelUrl($fulfillment) : null;
        } catch (ProviderUnavailableException $exception) {
            SafeToast::warning('', $exception->getMessage());

            return back();
        }

        if ($url === null) {
            ToastMagic::warning(translate('label_not_available_yet'));

            return back();
        }

        return redirect()->away($url);
    }

    public function logs(Request $request): View
    {
        $logs = ProviderApiLog::query()
            ->when($request->filled('provider'), static fn ($query) => $query->where('provider', $request->query('provider')))
            ->when($request->filled('operation'), static fn ($query) => $query->where('operation', 'like', $request->query('operation') . '%'))
            ->when($request->query('result') === 'failed', static fn ($query) => $query->where('success', false))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('admin-views.fulfillment.logs', ['logs' => $logs, 'filters' => $request->only(['provider', 'operation', 'result']), 'providers' => ProviderCode::cases()]);
    }

    private function refresh(int $id): void
    {
        $fulfillment = ProviderFulfillment::findOrFail($id);
        $adapter = $this->accounts->adapterFor($fulfillment);
        $snapshot = $adapter->fetchStatus($fulfillment);
        $status = $snapshot === null ? null : $adapter->mapStatus($snapshot->providerStatus);

        if ($snapshot === null || $status === null) {
            throw new InvalidArgumentException(translate('provider_status_not_available'));
        }

        $this->tracker->applyProviderStatus($id, $status, $snapshot->observedAt, 'poll', $snapshot->providerStatus);
    }
}
