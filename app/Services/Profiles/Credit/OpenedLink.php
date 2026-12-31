<?php

namespace App\Services\Profiles\Credit;

use App\Models\Profile\ProfileLink;
use App\Services\Analytics\Support\BotDetector;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * That somebody opened a link of a person: its number and the time, signed by the shop, so that nobody makes one or gives it another day. The browser keeps it in one
 * cookie, an app in the header {@see HEADER}. Neither is given or read before the visitor may be measured, and nothing in it says who they are.
 */
class OpenedLink
{
    public const COOKIE = 'k_crt';

    public const HEADER = 'X-Creator-Ref';

    /** Under this name the code waits in the address of the page, for a visitor who has not been asked yet. */
    public const WAITS_AS = 'via';

    /** Between the first link and the last one, where two people share an order. */
    private const BOTH = '~';

    public function __construct(
        private readonly PrivacyGate $privacy,
        private readonly BotDetector $bots,
        private readonly ProfileSettings $settings,
        private readonly ProfileLinks $links,
    ) {
    }

    public static function isCarriedBy(Request $request): bool
    {
        return $request->headers->has(self::HEADER) || $request->cookies->has(self::COOKIE);
    }

    /** Whether an opening is a person's: no machine, no picture of the link in a chat, no page fetched ahead, and nobody who works here. */
    public function isByAPerson(Request $request): bool
    {
        $aheadOfTime = strtolower($request->headers->get('Sec-Purpose', '') . $request->headers->get('Purpose', '') . $request->headers->get('X-Purpose', '') . $request->headers->get('X-Moz', ''));

        return !$request->isMethod('HEAD') && preg_match('/prefetch|preview|prerender/', $aheadOfTime) !== 1
            && !$this->bots->isBot($request) && !$this->bots->isInternal($request) && !auth('member')->check();
    }

    public function mayBeCounted(Request $request): bool
    {
        return $this->isByAPerson($request) && $this->privacy->allows($request);
    }

    /** Whether the visitor may still say yes on the page they come to. */
    public function waitsForAnAnswer(Request $request): bool
    {
        return $this->isByAPerson($request) && $this->privacy->answer($request) === null && $this->privacy->reason($request) === 'consent_not_given';
    }

    public function remember(Request $request, ProfileLink $link): void
    {
        if (!$this->isKeptFor($request, $link)) {
            cookie()->queue(cookie(self::COOKIE, $this->wordAfter($request, $link), $this->settings->get('links.days') * 24 * 60));
        }
    }

    /** What an app has to keep after it opened this link: where the first person counts, the word it came with. */
    public function wordToKeep(Request $request, ProfileLink $link): string
    {
        return $this->isKeptFor($request, $link) ? (string) $request->headers->get(self::HEADER, self::word($link)) : $this->wordAfter($request, $link);
    }

    /** The word of this link, behind the one of the first person where the two share an order. */
    private function wordAfter(Request $request, ProfileLink $link): string
    {
        $first = $this->allOf($request)[0] ?? null;

        return $first === null || $this->settings->get('links.several') !== 'shared' || $first['link']->profile_id === $link->profile_id
            ? self::word($link)
            : strtok($this->carriedBy($request), self::BOTH) . self::BOTH . self::word($link);
    }

    /** Whether the visitor opened a link of another person before, and that one counts here. */
    private function isKeptFor(Request $request, ProfileLink $link): bool
    {
        return $this->settings->get('links.several') === 'first' && ($kept = $this->of($request)) !== null && $kept['link']->profile_id !== $link->profile_id;
    }

    public static function word(ProfileLink $link): string
    {
        $said = $link->id . '.' . now()->getTimestamp();

        return "$said." . self::sign($said);
    }

    /** @return array{link: ProfileLink, at: Carbon}|null the link this visitor opened last, while it still credits its person */
    public function of(Request $request): ?array
    {
        return $this->read($request, explode(self::BOTH, $this->carriedBy($request), 3)[1] ?? $this->carriedBy($request));
    }

    /** @return list<array{link: ProfileLink, at: Carbon}> the first link and the last one, of two people, as far as each still credits its person */
    public function allOf(Request $request): array
    {
        $opened = array_filter(array_map(fn (string $word): ?array => $this->read($request, $word), array_slice(explode(self::BOTH, $this->carriedBy($request), 3), 0, 2)));

        return array_values(array_column(array_map(static fn (array $one): array => ['of' => $one['link']->profile_id, 'one' => $one], $opened), 'one', 'of'));
    }

    private function carriedBy(Request $request): string
    {
        $word = $request->headers->get(self::HEADER) ?? $request->cookie(self::COOKIE);

        return is_string($word) ? $word : '';
    }

    /** @return array{link: ProfileLink, at: Carbon}|null */
    private function read(Request $request, string $word): ?array
    {
        if (preg_match('/^(\d{1,18}\.\d{1,12})\.([0-9a-f]{32})$/D', $word, $parts) !== 1 || !hash_equals(self::sign($parts[1]), $parts[2]) || !$this->privacy->allows($request)) {
            return null;
        }
        [$id, $at] = explode('.', $parts[1]);
        $at = Carbon::createFromTimestamp((int) $at, config('app.timezone'));
        $link = $at->isFuture() || $at->copy()->addDays($this->settings->get('links.days'))->isPast() ? null : ProfileLink::query()->with('profile')->find((int) $id);

        return $this->links->credits($link) ? ['link' => $link, 'at' => $at] : null;
    }

    private static function sign(string $said): string
    {
        return substr(hash_hmac('sha256', 'opened-link.' . $said, (string) config('app.key')), 0, 32);
    }
}
