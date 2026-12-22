<?php

namespace App\Services\PlatformAdmin;

use App\Models\PlatformAdminDevice;
use App\Models\PlatformAdminToken;
use Closure;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The devices of the platform admins: registering one, taking one away, and taking away every device of a session that has ended (L-16).
 *
 * The topics are the SERVER's: a device sends its push token and says which platform it is, and is told which topics it was subscribed to. It
 * cannot ask for one, so it cannot ask for a market its grant does not allow, nor for a topic belonging to the seller app.
 *
 * A device belongs to the session that registered it, and its registration is over when that session is: signed out, revoked by another device, evicted
 * to make room. A session that merely went idle has no moment to hook, so the sending path asks for devices of OPEN sessions (see the model's scope)
 * and brings every phone up to date before it sends.
 *
 * **What a phone is on is the push service's to say, and a row never claims more than the service took.** A push goes to a topic and reaches whoever is on
 * it, so before a phone is moved its row is made to name every topic the phone may be on, the old and the new, and is marked unsettled; it says what the
 * phone may hear only when the service has taken both. A registration that is over is marked ended, and its row is deleted when the phone is off. Whatever
 * the service would not take is therefore still written down, and the next run of the sending path does it again.
 *
 * The table may not exist yet: the whole of this API answers 503 until its own tables are there (PlatformAdminGate), but the session-ending paths
 * run from console commands too, so the schema is asked before a device is looked for.
 */
final class PlatformAdminDevices
{
    /** What a row says of the work that is still to be done for it (see the migration that adds them). */
    private const MARKS = ['unsettled_at', 'ended_at'];

    public function __construct(
        private readonly PlatformAdminTopics $topics,
        private readonly PlatformAdminPushTransport $transport,
        private readonly PlatformAdminSettings $settings,
    ) {
    }

    public function tableReady(): bool
    {
        return Schema::hasTable('platform_admin_devices');
    }

    /** The platform a device says it is, or null when it is not one this platform sends to. */
    public function platformOf(mixed $given): ?string
    {
        $platform = is_string($given) ? strtolower(trim($given)) : '';

        return in_array($platform, PlatformAdminDevice::PLATFORMS, true) ? $platform : null;
    }

    /**
     * Registers a device of this session, or updates the one that is already registered for it, and subscribes it to the topics the grant
     * allows. Registering the same phone again in the same session replaces its topics, which is what a grant that has changed since needs.
     */
    public function register(PlatformAdminPrincipal $principal, string $platform, string $pushToken): PlatformAdminDevice
    {
        $topics = $this->topics->forPrincipal(principal: $principal);
        $registration = ['token_id' => (int) $principal->token->getKey(), 'push_token_hash' => PlatformAdminDevice::hashOf(pushToken: $pushToken)];
        $topicsBefore = PlatformAdminDevice::query()->where($registration)->first()?->topicList() ?? [];

        $device = PlatformAdminDevice::query()->updateOrCreate(
            $registration,
            ['admin_id' => $principal->adminId(), 'platform' => $platform, 'push_token' => $pushToken, 'topics' => self::either($topicsBefore, $topics)]
                + $this->marks(['unsettled_at' => now(), 'ended_at' => null]),
        );

        $this->move(device: $device, pushToken: $pushToken, topics: $topics);

        return $device;
    }

    /** The devices of this session, newest first. The push token is never in what this returns. */
    public function ofSession(PlatformAdminPrincipal $principal): array
    {
        if (!$this->tableReady()) {
            return [];
        }

        return PlatformAdminDevice::query()
            ->where('token_id', (int) $principal->token->getKey())
            ->orderByDesc('id')
            ->get()
            ->reject(static fn (PlatformAdminDevice $device): bool => $device->hasEnded())
            ->values()
            ->map(static fn (PlatformAdminDevice $device): array => [
                'id' => (int) $device->getKey(),
                'platform' => (string) $device->platform,
                'topics' => $device->topicList(),
                'registered_at' => PlatformAdminPresenter::timestamp(moment: $device->created_at),
            ])
            ->all();
    }

    /** Takes one device of this session away. Returns false when this session has no device with that id: another session's device is not found either. */
    public function forget(PlatformAdminPrincipal $principal, int $deviceId): bool
    {
        if (!$this->tableReady()) {
            return false;
        }

        $device = PlatformAdminDevice::query()->where('token_id', (int) $principal->token->getKey())->whereKey($deviceId)->first();

        if ($device === null || $device->hasEnded()) {
            return false;
        }

        $this->remove(device: $device);

        return true;
    }

    /**
     * Every device of these sessions, let go. Called wherever a session ends, which no push service can keep from ending: a phone that could not be
     * taken off its topics is one the sending path still knows of.
     *
     * @param list<int> $tokenIds
     *
     * @return int how many devices were let go
     */
    public function forgetSessions(array $tokenIds): int
    {
        if ($tokenIds === [] || !$this->tableReady()) {
            return 0;
        }

        $devices = PlatformAdminDevice::query()->whereIn('token_id', $tokenIds)->get()->reject(static fn (PlatformAdminDevice $device): bool => $device->hasEnded());

        foreach ($devices as $device) {
            $this->remove(device: $device);
        }

        return $devices->count();
    }

    /**
     * Brings every phone to what its operator may hear as things stand now, for the run that is about to send. A push goes to a topic and reaches whoever is
     * on it, and there is no request at which the session, the grant and the markets would be asked again: so they are asked here. A phone is taken off what
     * its grant lost since it registered and put on what it gained, and one whose session a request would be refused with is forgotten.
     *
     * One phone the push service will not move does not keep the others where they are, and it is not left out of the account: whoever sends is told which
     * topics it may be on against its grant.
     *
     * @param callable(PlatformAdminToken): ?PlatformAdminPrincipal $holderOf who holds a session just now, or null when nobody may use it
     */
    public function bringUpToDate(callable $holderOf): PlatformPhonesBroughtUpToDate
    {
        $notMoved = 0;
        $closed = [];

        foreach ($this->tableReady() ? PlatformAdminDevice::query()->with('session')->get() : [] as $device) {
            $holder = $device->hasEnded() || $device->session === null ? null : $holderOf($device->session);
            $mayHear = $holder === null ? [] : $this->topics->forPrincipal(principal: $holder);

            if (!($holder === null ? $this->remove(device: $device) : $this->follow(device: $device, topics: $mayHear))) {
                $notMoved++;
                $closed = self::either($closed, $this->toLeave(device: $device, topics: $mayHear));
            }
        }

        return new PlatformPhonesBroughtUpToDate(notMoved: $notMoved, closedTopics: $closed);
    }

    /** Whether a phone the push service would not move can be written down. Without it nothing is sent: nobody could say who would hear it. */
    public function remembersWhatIsUnsettled(): bool
    {
        return Schema::hasColumns('platform_admin_devices', self::MARKS);
    }

    /** The devices that may be sent to: those of sessions that are still open, which leaves out a session that went idle. */
    public function sendable(): array
    {
        if (!$this->tableReady()) {
            return [];
        }

        return PlatformAdminDevice::query()
            ->ofOpenSessions($this->settings->sessionIdleMinutes())
            ->get()
            ->reject(static fn (PlatformAdminDevice $device): bool => $device->hasEnded())
            ->values()
            ->all();
    }

    /**
     * Ends a registration: from here on the device is of no session and is shown to nobody, and its row is deleted once the phone is off its topics. The
     * session is over whether that could be done or not, and ending it never fails by it.
     *
     * A phone whose push token cannot be read any more cannot be asked about, by this run or by a later one, so its row goes at once.
     *
     * @return bool whether the phone is off
     */
    private function remove(PlatformAdminDevice $device): bool
    {
        $pushToken = $device->pushToken();

        if (!$device->hasEnded()) {
            $device->forceFill($this->marks(['ended_at' => now()]))->save();
        }

        $isOff = $pushToken === null || $this->taken(fn () => $this->takeOff(device: $device, pushToken: $pushToken, topics: []));

        if ($isOff || !$this->remembersWhatIsUnsettled()) {
            $device->delete();
        }

        return $isOff;
    }

    /**
     * @param list<string> $topics what the phone of this device may hear now
     *
     * @return bool whether the phone is on those and on no other
     */
    private function follow(PlatformAdminDevice $device, array $topics): bool
    {
        $topicsBefore = $device->topicList();
        $pushToken = $device->pushToken();

        if (($topics === $topicsBefore && !$device->isUnsettled()) || $pushToken === null) {
            return true;
        }

        $device->forceFill(['topics' => self::either($topicsBefore, $topics)] + $this->marks(['unsettled_at' => now()]))->save();

        return $this->taken(fn () => $this->move(device: $device, pushToken: $pushToken, topics: $topics));
    }

    /**
     * Puts a phone on these topics and takes it off the others its row names, and says so in the row when the push service has taken both.
     *
     * @param list<string> $topics
     */
    private function move(PlatformAdminDevice $device, string $pushToken, array $topics): void
    {
        $this->takeOff(device: $device, pushToken: $pushToken, topics: $topics);

        if ($topics !== []) {
            $this->transport->subscribe($pushToken, $topics);
        }

        $device->forceFill(['topics' => $topics] + $this->marks(['unsettled_at' => null]))->save();
    }

    /** @param list<string> $topics what the phone stays on */
    private function takeOff(PlatformAdminDevice $device, string $pushToken, array $topics): void
    {
        $lost = $this->toLeave(device: $device, topics: $topics);

        if ($lost !== []) {
            $this->transport->unsubscribe($pushToken, $lost);
        }
    }

    /**
     * The topics a phone may be on and has to leave: the ones its row names, but for those it may hear and those another row of the same phone names. A
     * phone that signs in again is registered for the new session beside the old one, and the end of the old one must not silence it. Where that other
     * row has to leave a topic too, it is the one that still says so.
     *
     * @param list<string> $topics what the phone may hear by this row
     *
     * @return list<string>
     */
    private function toLeave(PlatformAdminDevice $device, array $topics): array
    {
        $namedBesides = PlatformAdminDevice::query()
            ->where('push_token_hash', $device->push_token_hash)
            ->whereKeyNot($device->getKey())
            ->get()
            ->flatMap(static fn (PlatformAdminDevice $registered): array => $registered->topicList());

        return array_values(array_diff($device->topicList(), $topics, $namedBesides->all()));
    }

    /**
     * Whether the push service took what it was asked. One that cannot be reached is not the end of a session or of a run: the row still says what is to be
     * done, and the failure goes to whoever reads the platform's errors.
     */
    private function taken(Closure $asking): bool
    {
        try {
            $asking();

            return true;
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }
    }

    /**
     * @param array<string, mixed> $marks
     *
     * @return array<string, mixed> what can be written of them: nothing until the migration that adds their columns has run
     */
    private function marks(array $marks): array
    {
        return $this->remembersWhatIsUnsettled() ? $marks : [];
    }

    /**
     * @param list<string> $before
     * @param list<string> $now
     *
     * @return list<string>
     */
    private static function either(array $before, array $now): array
    {
        return array_values(array_unique([...$before, ...$now]));
    }
}
