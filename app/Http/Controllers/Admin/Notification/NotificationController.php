<?php

namespace App\Http\Controllers\Admin\Notification;

use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\NotificationRequest;
use App\Jobs\SendPushToDevices;
use App\Models\Notification;
use App\Services\Notification\BroadcastMarkets;
use App\Services\Notification\ReadersOfABroadcast;
use App\Services\NotificationService;
use App\Services\Notification\SellerPhones;
use App\Services\Notification\WhereABroadcastLeads;
use App\Traits\FileManagerTrait;
use App\Traits\PushNotificationTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationController extends BaseController
{
    use PushNotificationTrait, FileManagerTrait {
        delete as deleteFile;
    }

    /**
     * @param NotificationRepositoryInterface $notificationRepo
     * @param NotificationService $notificationService
     */
    public function __construct(
        private readonly NotificationRepositoryInterface $notificationRepo,
        private readonly NotificationService             $notificationService,
        private readonly BroadcastMarkets                $markets,
        private readonly SellerPhones                    $sellerPhones,
        private readonly WhereABroadcastLeads            $leads,
    )
    {

    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $searchValue = $request['searchValue'];
        $notifications = $this->notificationRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: $searchValue,
            filters: ['sent_to' => 'customer', 'of_the_operators_markets' => true],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        return view('admin-views.notification.index', [
            'searchValue' => $searchValue,
            'notifications' => $notifications,
            'marketChoices' => $this->markets->choices(),
            'mayChooseEveryMarket' => $this->markets->mayChooseEveryMarket(),
            'broadcastMarkets' => $this->markets,
            'leads' => $this->leads,
            'readers' => app(ReadersOfABroadcast::class)->countsOf(notificationIds: $notifications->pluck('id')->all()),
        ]);
    }

    /**
     * @param NotificationRequest $request
     * @return RedirectResponse
     */
    public function add(NotificationRequest $request): RedirectResponse
    {
        if (config('app.mode') === 'demo') {
            ToastMagic::info(translate('push_notification_is_disable_for_demo'));
            return back();
        }

        if (!$this->markets->mayBroadcast()) {
            ToastMagic::error(translate('your_country_scope_grants_you_no_market_to_broadcast_to'));

            return back()->withInput();
        }

        // The markets are accepted ONCE and the same list is both stored and published to: a broadcast stored for Kuwait and published
        // platform-wide would reach every device and then be listed only in Kuwait, which is the worst of both answers (I1-04).
        $markets = $this->markets->accepted(chosen: $request->input('storefront_countries'));
        $notification = $this->notificationRepo->add(data: $this->notificationService->getNotificationAddData(request: $request, markets: $markets));
        try {
            $notification['type'] = 'notification';
            // Publishable, not merely aimed at: a market that may not sell is not told about offers (I1-07). The broadcast is still STORED
            // for every market it names, so it stays in those customers' in-app list and is theirs to read once the market sells again --
            // only the push is withheld. An operator whose markets are all stopped is told the send failed rather than left to read
            // "sent successfully" about a message that reached nobody.
            $messages = $this->markets->messagesToPublish(markets: $markets);

            if ($messages === []) {
                ToastMagic::warning(translate('push_notification_failed'));
            }

            foreach ($messages as $audience) {
                $this->sendPushNotificationToTopic(...$audience, data: $notification);
            }
        } catch (\Exception $e) {
            ToastMagic::warning(translate('push_notification_failed'));
        }


 try {
            SendPushToDevices::tell(tokens: $this->sellerPhones->tokensOfEveryShop(markets: $markets), data: [
                'title'       => (string) $notification['title'],
                'description' => (string) $notification['description'],
                'image'       => is_string($notification['image'] ?? null) ? $notification['image'] : '',
                'type'        => 'notification',
                'page'        => route('vendor.dashboard.index'),
            ]);
        } catch (\Exception $e) {
            \Log::error('Seller push failed: ' . $e->getMessage());
        }

        ToastMagic::success(translate('notification_sent_successfully'));
        return redirect()->back();
    }

    /** The pages of a kind a message may lead to, by their name. */
    public function pages(Request $request): JsonResponse
    {
        return response()->json($this->leads->find(kind: (string) $request->query('kind'), words: trim((string) $request->query('q'))));
    }

    /**
     * @param string|int $id
     * @return View
     */
    public function getUpdateView(string|int $id): View
    {
        $notification = $this->theirBroadcast(id: $id);
        return view('admin-views.notification.update-view', ['notification' => $notification, 'leads' => $this->leads, 'sentTo' => $this->markets->named(markets: $this->markets->of(stored: $notification[BroadcastMarkets::COLUMN] ?? null))]);
    }

    /**
     * @param NotificationRequest $request
     * @param string|int $id
     * @return RedirectResponse
     */
    public function update(NotificationRequest $request, string|int $id): RedirectResponse
    {
        $notification = $this->theirBroadcast(id: $id);
        $this->notificationRepo->update(id: $notification['id'],
            data: $this->notificationService->getNotificationUpdateData(
                request: $request,
                notificationImage: $notification['image'],
                // Absent from the form means "leave the markets as they are"; present means change them to what was chosen.
                markets: $request->has('storefront_countries') ? $this->markets->accepted(chosen: $request->input('storefront_countries')) : null,
            )
        );
        ToastMagic::success(translate('notification_updated_successfully'));
        return redirect()->route('admin.notification.index');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function updateStatus(Request $request): JsonResponse
    {
        $notification = $this->theirBroadcast(id: $request['id']);
        $this->notificationRepo->update(id: $notification['id'], data: ['status' => $request->get('status', 0)]);
        return response()->json([
            'message' => translate('Status_updated_successfully')
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function delete(Request $request): JsonResponse
    {
        $notification = $this->theirBroadcast(id: $request['id']);
        $this->deleteFile('/notification/' . $notification['image']);
        $this->notificationRepo->delete(params: ['id' => $notification['id']]);
        return response()->json();
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function resendNotification(Request $request): JsonResponse
    {
        if (config('app.mode') === 'demo') {
            $data['success'] = false;
            $data['message'] = translate("push_notification_is_disabled_for_demo");
            return response()->json($data);
        }
        $data = [];
        try {
            $notification = $this->notificationRepo->getFirstWhere(params: ['id' => $request['id']])?->toArray();

            // The button waits for this answer and not for a page, so a broadcast that is not there, or not this employee's to send, is
            // answered in the words of a send that reached nobody.
            if ($notification === null || !$this->markets->mayChange(stored: $notification[BroadcastMarkets::COLUMN] ?? null)) {
                $data['success'] = false;
                $data['message'] = translate("push_notification_failed");

                return response()->json($data);
            }

            $notification['type'] = 'notification';
            // The markets the broadcast was SENT with, not the ones the person resending it happens to be able to choose: a resend repeats
            // a message, it does not re-target it. Publishability is asked afresh, because a market that was selling when the broadcast
            // first went out may be paused now (I1-07).
            $messages = $this->markets->messagesToPublish(markets: $this->markets->of(stored: $notification[BroadcastMarkets::COLUMN] ?? null));

            if ($messages === []) {
                // Nothing was published, so nothing is counted as a resend: the count is what a reader uses to tell how many times this
                // message actually went out.
                $data['success'] = false;
                $data['message'] = translate("push_notification_failed");

                return response()->json($data);
            }

            foreach ($messages as $audience) {
                $this->sendPushNotificationToTopic(...$audience, data: $notification);
            }
            $count = $notification['notification_count'] += 1;
            $this->notificationRepo->update(id: $notification['id'], data: ['notification_count' => $count]);
            $data['success'] = true;
            $data['message'] = translate("push_notification_sent_successfully");
        } catch (\Exception $e) {
            $data['success'] = false;
            $data['message'] = translate("push_notification_failed");
        }
        return response()->json($data);
    }

    /**
     * The stored broadcast a request names, which every action that opens or changes one goes through: one that is not there and one that
     * also goes to a market this employee does not work with are answered the same.
     */
    private function theirBroadcast(string|int|null $id): Notification
    {
        $notification = $this->notificationRepo->getFirstWhere(params: ['id' => $id]);
        abort_if($notification === null || !$this->markets->mayChange(stored: $notification[BroadcastMarkets::COLUMN]), 404);

        return $notification;
    }
}
