<?php

namespace App\Services\Support;

use App\Enums\GlobalConstant;
use App\Models\SupportTicket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Facades\Storage;

/**
 * What two sides wrote to each other, as the panel shows it: by the day it was said, and within a day by whose turn it was, so that a face and an hour stand once for all that
 * somebody wrote in one go. A ticket and a chat keep their messages in tables of their own; from here on they are the same thing.
 */
final class WhatWasSaid
{
    /** What is written within so many minutes by the same side is one turn. */
    private const ONE_TURN = 10;

    /** @return list<array{day: ?Carbon, turns: list<array{isOurs: bool, at: ?Carbon, said: list<array<string, mixed>>}>}> */
    public static function inTicket(SupportTicket $ticket): array
    {
        $first = self::message(id: 0, isOurs: false, text: $ticket['description'], at: $ticket['created_at'], files: self::pictures(files: $ticket->attachment_full_url));

        return self::byDay($ticket->conversations->sortBy('id')->map(static fn (object $message): array => self::message(
            id: $message['id'],
            isOurs: (bool) $message['admin_id'],
            text: $message['admin_id'] ? $message['admin_message'] : $message['customer_message'],
            at: $message['created_at'],
            files: self::pictures(files: $message->attachment_full_url),
        ))->prepend($first));
    }

    /**
     * @param Collection<int, object> $messages in any order
     * @return list<array{day: ?Carbon, turns: list<array{isOurs: bool, at: ?Carbon, said: list<array<string, mixed>>}>}>
     */
    public static function inChat(Collection $messages): array
    {
        return self::byDay($messages->sortBy('id')->map(static fn (object $message): array => self::message(
            id: $message['id'],
            isOurs: !$message['sent_by_customer'] && !$message['sent_by_delivery_man'],
            text: $message['message'],
            at: $message['created_at'],
            files: self::files(files: $message->attachment_full_url, folder: 'chatting'),
        )));
    }

    /** What stands for a message where one line is all there is room for, or null when it holds nothing. */
    public static function inOneLine(object $message): ?string
    {
        $files = self::files(files: $message->attachment_full_url, folder: 'chatting');

        return match (true) {
            filled($message['message']) => (string) $message['message'],
            $files['pictures'] !== [] => translate('sent_a_picture'),
            $files['papers'] !== [] => translate('sent_a_file'),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private static function message(int $id, bool $isOurs, ?string $text, ?Carbon $at, array $files): array
    {
        return ['id' => $id, 'isOurs' => $isOurs, 'text' => trim((string) $text), 'at' => $at] + $files;
    }

    /** @return array{pictures: list<array{src: string, type: string}>, papers: list<array<string, ?string>>} */
    private static function pictures(?array $files): array
    {
        $pictures = array_map(static fn (array $file): array => ['src' => getStorageImages(path: $file, type: 'backend-basic'), 'type' => 'image'], array_values($files ?? []));

        return ['pictures' => $pictures, 'papers' => []];
    }

    /** @return array{pictures: list<array{src: string, type: string}>, papers: list<array<string, ?string>>} */
    private static function files(?array $files, string $folder): array
    {
        $sorted = ['pictures' => [], 'papers' => []];
        foreach ($files ?? [] as $file) {
            $ending = strtolower((string) strrchr((string) $file['key'], '.'));
            if (in_array($ending, GlobalConstant::IMAGE_EXTENSION, true)) {
                $sorted['pictures'][] = ['src' => getStorageImages(path: $file, type: 'backend-basic'), 'type' => 'image'];
            } elseif ($file['path'] && in_array($ending, GlobalConstant::VIDEO_EXTENSION, true)) {
                $sorted['pictures'][] = ['src' => $file['path'], 'type' => 'video'];
            } else {
                $sorted['papers'][] = ['name' => (string) $file['key'], 'path' => $file['path'], 'ending' => ltrim($ending, '.'), 'size' => self::sizeOf(name: "$folder/{$file['key']}")];
            }
        }

        return $sorted;
    }

    /** Read from the disk of the shop. A file that lies elsewhere is not asked over the network for its size while somebody waits for the page. */
    private static function sizeOf(string $name): ?string
    {
        return Storage::disk('public')->exists($name) ? Number::fileSize(bytes: Storage::disk('public')->size($name)) : null;
    }

    /** @param Collection<int, array<string, mixed>> $messages the oldest first */
    private static function byDay(Collection $messages): array
    {
        $days = [];
        foreach ($messages as $message) {
            if ($message['text'] === '' && !$message['pictures'] && !$message['papers']) {
                continue;
            }
            $day = $message['at']?->toDateString() ?? '';
            $days[$day] ??= ['day' => $message['at']?->copy()->startOfDay(), 'turns' => []];
            $last = array_key_last($days[$day]['turns']);
            $turn = $last === null ? null : $days[$day]['turns'][$last];
            if ($turn && $turn['isOurs'] === $message['isOurs'] && (!$turn['at'] || abs($turn['at']->diffInMinutes($message['at'])) < self::ONE_TURN)) {
                $days[$day]['turns'][$last]['said'][] = $message;
                $days[$day]['turns'][$last]['at'] = $message['at'];
            } else {
                $days[$day]['turns'][] = ['isOurs' => $message['isOurs'], 'at' => $message['at'], 'said' => [$message]];
            }
        }

        return array_values($days);
    }
}
