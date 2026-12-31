<?php

namespace App\Services;

use App\Models\SupportTicket;
use App\Models\SupportTicketConv;
use App\Traits\FileManagerTrait;
use App\Utils\ImageManager;

class SupportTicketService
{
    use FileManagerTrait;

    public function getAddData(object $request): array
    {
        $images = [] ;
        if ($request->file('media')) {
            foreach ($request->media as $imageFile) {
                $image_name = $this->upload(dir:'support-ticket/', format: 'webp', image: $imageFile);
                $images[] = [
                    'file_name' => $image_name,
                    'storage'=> getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }

        return [
            'admin_message' => $request['replay'],
            'admin_id' => $request['adminId'],
            'support_ticket_id' => $request['id'],
            'attachment' => $images,
            'created_at' => now(),
            'updated_at' => now()
        ];
    }

    /** Takes a ticket away with everything that was said and sent in it, if it is this customer's. */
    public function deleteOf(int $customerId, int $ticketId): bool
    {
        $ticket = SupportTicket::where(['id' => $ticketId, 'customer_id' => $customerId])->with('conversations')->first();
        if (!$ticket) {
            return false;
        }

        foreach ([$ticket, ...$ticket->conversations] as $said) {
            foreach ($this->filesOf(said: $said) as $file) {
                ImageManager::delete('/support-ticket/' . $file);
            }
        }
        $ticket->conversations()->delete();
        $ticket->delete();

        return true;
    }

    /**
     * The names of the files sent along. An older row keeps them as a text in a text, and as bare names.
     *
     * @return list<string>
     */
    private function filesOf(SupportTicket|SupportTicketConv $said): array
    {
        $files = is_string($said->attachment) ? json_decode($said->attachment, true) : $said->attachment;

        return array_values(array_filter(array_map(
            static fn (mixed $file): string => (string) (is_array($file) ? $file['file_name'] ?? '' : $file),
            is_array($files) ? $files : [],
        )));
    }
}
