<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\SupportTicketConvRepositoryInterface;
use App\Contracts\Repositories\SupportTicketRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\SupportTicket;
use App\Models\SupportTicketConv;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformSupportIssues;
use App\Services\SupportTicketService;
use Illuminate\Http\Request;

/** What a customer and the desk wrote to each other about one issue, and an answer to it from the phone, kept as the panel keeps its own. Who the customer is, is not said. */
final class PlatformCustomerAnswers
{
    /** As long as the panel lets an answer be. */
    public const LONGEST = 189;

    public const CUSTOMER = 'customer';

    public const DESK = 'desk';

    public function __construct(
        private readonly PlatformSupportIssues $issues,
        private readonly SupportTicketRepositoryInterface $tickets,
        private readonly SupportTicketConvRepositoryInterface $lines,
        private readonly SupportTicketService $service,
    ) {
    }

    /** @return array{id: int, market: string, subject: ?string, status: string, last_id: int, longest: int, lines: list<array{id: int, by: string, text: string, pictures: int, at: ?string}>} */
    public function read(PlatformAdminPrincipal $principal, int $issueId): array
    {
        $market = $this->issues->marketOfIssue(principal: $principal, issueId: $issueId);
        $ticket = $this->ticket(issueId: $issueId);
        $lines = $ticket->conversations->sortBy('id')->flatMap($this->saidIn(...))->values();
        $asked = $this->line(id: 0, by: self::CUSTOMER, text: $ticket->description, pictures: $ticket->attachment, at: $ticket->created_at);

        return [
            'id' => $issueId,
            'market' => $market,
            'subject' => $ticket->subject,
            'status' => (string) $ticket->status,
            'last_id' => (int) $ticket->conversations->max('id'),
            'longest' => self::LONGEST,
            'lines' => [$asked, ...$lines->all()],
        ];
    }

    /**
     * @param int $seen the last line the operator had read, so that nobody answers past what the customer wrote meanwhile
     *
     * @return array{id: int, market: string, subject: ?string, status: string, last_id: int, longest: int, lines: list<array{id: int, by: string, text: string, pictures: int, at: ?string}>}
     *
     * @throws PlatformAdminApiException
     */
    public function answer(PlatformAdminPrincipal $principal, int $issueId, string $text, int $seen): array
    {
        $last = $this->read(principal: $principal, issueId: $issueId)['last_id'];

        if ($last !== $seen) {
            throw PlatformAdminApiException::changedMeanwhile(what: 'support_issue', current: $last);
        }

        $written = new Request(['id' => $issueId, 'replay' => $text, 'adminId' => $principal->adminId()]);
        $this->lines->add(data: $this->service->getAddData(request: $written));
        $this->tickets->update(id: (string) $issueId, data: ['status' => 'open']);

        return $this->read(principal: $principal, issueId: $issueId);
    }

    private function ticket(int $issueId): SupportTicket
    {
        return $this->tickets->getFirstWhere(params: ['id' => $issueId], relations: ['conversations']) ?? throw PlatformAdminApiException::supportIssueNotFound();
    }

    /** @return list<array{id: int, by: string, text: string, pictures: int, at: ?string}> */
    private function saidIn(SupportTicketConv $line): array
    {
        $by = $line->admin_id === null ? self::CUSTOMER : self::DESK;

        return [$this->line(id: $line->id, by: $by, text: $by === self::DESK ? $line->admin_message : $line->customer_message, pictures: $line->attachment, at: $line->created_at)];
    }

    /** @return array{id: int, by: string, text: string, pictures: int, at: ?string} */
    private function line(int $id, string $by, ?string $text, mixed $pictures, mixed $at): array
    {
        return ['id' => $id, 'by' => $by, 'text' => (string) $text, 'pictures' => is_array($pictures) ? count($pictures) : 0, 'at' => PlatformAdminPresenter::timestamp(moment: $at)];
    }
}
