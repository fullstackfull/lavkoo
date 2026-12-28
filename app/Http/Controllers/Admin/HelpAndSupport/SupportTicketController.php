<?php

namespace App\Http\Controllers\Admin\HelpAndSupport;

use App\Contracts\Repositories\SupportTicketConvRepositoryInterface;
use App\Contracts\Repositories\SupportTicketRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeSupportTicketsToStaffCountries;
use App\Http\Requests\Admin\SupportTicketRequest;
use App\Repositories\SupportTicketRepository;
use App\Services\Support\TicketsInNumbers;
use App\Services\Support\WhatIsKnownOfWhoWrites;
use App\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Devrabiul\ToastMagic\Facades\ToastMagic;

class SupportTicketController extends BaseController
{
    /**
     * @param SupportTicketRepository $supportTicketRepo
     */
    public function __construct(
        private readonly SupportTicketRepositoryInterface $supportTicketRepo,
        private readonly SupportTicketConvRepositoryInterface $supportTicketConvRepo,
        private readonly WhatIsKnownOfWhoWrites $known,
    )
    {
        $this->middleware(ScopeSupportTicketsToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return \Illuminate\Contracts\View\View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $queue = $this->queueOf(request: $request);
        $ticket = $queue['tickets']->first();

        return view('admin-views.support-ticket.view', $queue + ['ticket' => $ticket, 'known' => $this->known->ofCustomer(customer: $ticket?->customer)]);
    }

    /** The list a ticket is taken from, which stays beside the ticket that is open, narrowed to what was asked for. */
    private function queueOf(Request $request): array
    {
        $asked = ['priority' => requestString('priority') ?: null, 'status' => requestString('status') ?: null];

        return [
            'tickets' => $this->supportTicketRepo->getListWhere(
                orderBy: ['updated_at' => 'desc'],
                searchValue: requestString('searchValue') ?: null,
                filters: $asked,
                relations: ['customer', 'conversations'],
                dataLimit: PagedList::sizeOrTheShopsDefault()
            ),
            'counts' => TicketsInNumbers::beside(state: $asked['status'], urgency: $asked['priority']),
        ];
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $ticket = $this->supportTicketRepo->getFirstWhere(params:['id' => $request['id']]);
        $status = $ticket['status'] == 'open' ? 'close' : 'open';
        $this->supportTicketRepo->update(id: $ticket['id'], data: ['status' => $status]);

        return response()->json(['message' => translate('Support_ticket_status_updated')]);
    }

    public function getView($id): View
    {
        $supportTicket = $this->supportTicketRepo->getListWhere(filters: ['id'=>$id], relations: ['conversations', 'customer'], dataLimit: 'all');
        // The blade keeps using $ticket after its @foreach; an unknown id used to leave it
        // undefined and 500 — a missing ticket is a 404, not a crash.
        abort_if(boolean: $supportTicket->isEmpty(), code: 404);
        $ticket = $supportTicket->first();

        return view('admin-views.support-ticket.singleView', $this->queueOf(request: request()) + compact('ticket') + ['known' => $this->known->ofCustomer(customer: $ticket->customer)]);
    }

    /** The page asks for the conversation with the answer in it and stays where it is; a browser without a script is taken back to the page. */
    public function reply(SupportTicketRequest $request, SupportTicketService $supportTicketService): RedirectResponse|JsonResponse
    {
        $refusal = match (true) {
            $request['media'] == null && $request['replay'] == null => translate('type_something') . '!',
            $request['replay'] && mb_strlen($request['replay']) > 189 => translate('you_cannot_send_more_than_189_characters_text_!'),
            default => null,
        };
        if ($refusal !== null && $request->ajax()) {
            return response()->json(['message' => $refusal], 422);
        }
        if ($refusal !== null) {
            ToastMagic::warning($refusal);
            return back();
        }
        $dataArray = $supportTicketService->getAddData(request: $request);
        $this->supportTicketConvRepo->add(data: $dataArray);
        $this->supportTicketRepo->update(id: $request['id'], data: ['status' => 'open']);
        if (!$request->ajax()) {
            return back();
        }
        $ticket = $this->supportTicketRepo->getListWhere(filters: ['id' => $request['id']], relations: ['conversations', 'customer'], dataLimit: 'all')->first();

        return response()->json(['chattingMessages' => view('admin-views.support-ticket.partials._said', compact('ticket'))->render(), 'state' => $ticket['status']]);
    }

}
