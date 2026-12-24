<?php

namespace Tests\Support;

use App\Services\PlatformAdmin\PlatformAdminPushTransport;
use Closure;

/** A push service that records what it was asked to do and speaks to nobody. */
final class RecordingPushTransport implements PlatformAdminPushTransport
{
    /** @var list<string> */
    public array $subscribed = [];

    /** @var list<string> */
    public array $unsubscribed = [];

    /** @var list<string> the topics of the last subscribe */
    public array $topics = [];

    /** @var list<array{topic: string, payload: array<string, mixed>, dedup: string}> */
    public array $sent = [];

    /** @var list<array{0: string, 1: string, 2?: list<string>}> everything it was asked, in the order it was asked */
    public array $calls = [];

    /** @var Closure(array<string, mixed>): void|null what happens while a push is being taken, before it is recorded: it refuses one by throwing */
    public ?Closure $whileSending = null;

    /** @var Closure(string, string, list<string>): void|null what happens before a phone is moved, given `subscribe` or `unsubscribe`, the phone and the topics: it refuses by throwing */
    public ?Closure $whileMoving = null;

    /** @var array<string, list<string>> the topics each phone is on, as the push service holds them: a push reaches whoever is on its topic */
    public array $on = [];

    public function subscribe(string $pushToken, array $topics): void
    {
        $this->move(call: 'subscribe', pushToken: $pushToken, topics: $topics);
        $this->on[$pushToken] = array_values(array_unique([...$this->on[$pushToken] ?? [], ...$topics]));
        $this->subscribed[] = $pushToken;
        $this->topics = $topics;
        $this->calls[] = ['subscribe', $pushToken, $topics];
    }

    public function unsubscribe(string $pushToken, array $topics): void
    {
        $this->move(call: 'unsubscribe', pushToken: $pushToken, topics: $topics);
        $this->on[$pushToken] = array_values(array_diff($this->on[$pushToken] ?? [], $topics));
        $this->unsubscribed[] = $pushToken;
        $this->calls[] = ['unsubscribe', $pushToken, $topics];
    }

    public function send(string $topic, array $payload, string $dedupKey): void
    {
        if ($this->whileSending !== null) {
            ($this->whileSending)($payload);
        }

        $this->sent[] = ['topic' => $topic, 'payload' => $payload, 'dedup' => $dedupKey];
        $this->calls[] = ['send', $topic];
    }

    /** @return list<string> the phones a push to this topic reaches */
    public function hearing(string $topic): array
    {
        return array_keys(array_filter($this->on, static fn (array $topics): bool => in_array($topic, $topics, true)));
    }

    /** @param list<string> $topics */
    private function move(string $call, string $pushToken, array $topics): void
    {
        if ($this->whileMoving !== null) {
            ($this->whileMoving)($call, $pushToken, $topics);
        }
    }
}
