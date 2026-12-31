<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;
use Illuminate\Support\Collection;

/** What became of the messages of the last days, for the page of the panel. */
final class MessageFigures
{
    public const DAYS = 30;

    /** @return Collection<string, array{sent: int, opened: int, waiting: int, reasons: array<string, int>}> by kind */
    public function byKind(): Collection
    {
        if (!MessageOutbox::isReady()) {
            return collect();
        }

        return CustomerMessage::query()
            ->toBase()
            ->where('created_at', '>=', now()->subDays(self::DAYS))
            ->groupBy('kind', 'status', 'reason')
            ->selectRaw('kind, status, reason, COUNT(*) as messages, COUNT(opened_at) as opened')
            ->get()
            ->groupBy('kind')
            ->map(static fn (Collection $rows): array => [
                'sent' => (int) $rows->where('status', CustomerMessage::SENT)->sum('messages'),
                'opened' => (int) $rows->where('status', CustomerMessage::SENT)->sum('opened'),
                'waiting' => (int) $rows->whereIn('status', [CustomerMessage::WAITING, CustomerMessage::SENDING])->sum('messages'),
                'reasons' => $rows->whereIn('status', [CustomerMessage::HELD, CustomerMessage::FAILED])->groupBy('reason')->map(static fn (Collection $same): int => (int) $same->sum('messages'))->sortDesc()->all(),
            ]);
    }

    public static function reasonInWords(string $reason): string
    {
        return match ($reason) {
            'no_yes' => translate('the_customer_did_not_agree_to_offers'),
            'no_channel' => translate('no_channel_reaches_the_customer'),
            'had_enough' => translate('the_customer_had_the_highest_number_already'),
            'no_longer_true' => translate('it_was_no_longer_true_when_it_should_leave'),
            'switched_off' => translate('it_was_switched_off_in_the_meantime'),
            'stopped' => translate('it_was_stopped_before_it_left'),
            'nobody_there' => translate('the_account_is_closed_or_has_no_address'),
            default => translate('the_channel_did_not_take_it'),
        };
    }
}
