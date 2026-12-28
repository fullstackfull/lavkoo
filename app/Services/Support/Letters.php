<?php

namespace App\Services\Support;

use App\Models\Contact;
use Illuminate\Support\Carbon;

/** What was written on the contact page of the shop, counted for the head of the list, and one letter with everything it was answered with. */
final class Letters
{
    public const ANSWERED = 'replied';

    public const NOT_ANSWERED = 'not_replied';

    /** @return array{all: int, not_replied: int, replied: int, unseen: int} */
    public static function inNumbers(): array
    {
        $counted = Contact::query()->toBase()
            ->selectRaw('count(*) as every, sum(case when reply is null then 0 else 1 end) as answered, sum(case when seen = 1 then 0 else 1 end) as unseen')->first();

        return [
            'all' => (int) $counted->every,
            self::NOT_ANSWERED => $counted->every - $counted->answered,
            self::ANSWERED => (int) $counted->answered,
            'unseen' => (int) $counted->unseen,
        ];
    }

    /**
     * Every answer that went out, the first one first. The newest is what `reply` always held, and it carries those before it.
     *
     * @return list<array{subject: string, body: string, at: string|null}>
     */
    public static function answersOf(object $contact): array
    {
        $newest = json_decode((string) $contact['reply'], true);
        if (!is_array($newest)) {
            return [];
        }

        return [
            ...($newest['before'] ?? []),
            ['subject' => (string) ($newest['subject'] ?? ''), 'body' => (string) ($newest['body'] ?? ''), 'at' => $newest['at'] ?? null],
        ];
    }

    /** @return array{newer: int|null, older: int|null} the letters that lie next to this one */
    public static function beside(Contact $contact): array
    {
        return [
            'newer' => Contact::query()->where('id', '>', $contact['id'])->min('id'),
            'older' => Contact::query()->where('id', '<', $contact['id'])->max('id'),
        ];
    }

    public static function sentAt(array $answer): ?Carbon
    {
        return empty($answer['at']) ? null : Carbon::parse($answer['at']);
    }
}
