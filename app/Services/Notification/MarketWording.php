<?php

namespace App\Services\Notification;

use App\Models\NotificationMessage;
use App\Models\Translation;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The WRITE path of a market's own push wording (I1-03), which is what the override column lacked.
 *
 * `MarketNotificationText` reads a market's row and `2027_01_10_100000` makes a place to put one; until this, nothing in the application
 * could create one. A mechanism an operator cannot reach is not a feature, so this is the half that makes the column usable: the market
 * chooser on the push-message screen writes through here, and nothing else writes the column.
 *
 * **A market gets a row only for the messages it actually writes.** The resolver's contract is that a market with no row of its own
 * follows the platform, and that stays true: opening Kuwait's tab creates nothing, the platform's words are shown as the placeholder, and
 * a row appears when an operator writes one. Clearing the field again DELETES the row, so "this market says what the platform says" is
 * reachable from the screen and is not a second copy of the platform's words that stops following it.
 *
 * **It writes one market and never the platform.** Every statement here carries the market in its WHERE, and the row it creates carries
 * the market in its INSERT; the platform's rows are reached by {@see MarketNotificationText::thePlatformsOwnRow()}, which this never
 * passes. The two halves of the screen cannot write each other's rows even if the form is edited by hand, because the market is taken
 * from {@see OperatorMarkets::oneOf()} and not from the form's own idea of which row it is editing.
 *
 * The SWITCH is not required to write. An operator may prepare a market's wording before `gcc.notifications.market_templates` is turned
 * on -- which is the order the owner would want it in, rather than switching a half-written market on to see what it says.
 */
#[Singleton]
final class MarketWording
{
    public function __construct(private readonly MarketChooser $chooser, private readonly MarketNotificationText $resolver)
    {
    }

    /**
     * The markets this screen offers, empty while the mechanism is unavailable.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        return $this->chooser->choices($this->resolver);
    }

    /** The market this request is editing, or null for the platform's own wording, which is the screen as it has always been. */
    public function chosen(mixed $asked): ?string
    {
        return $this->chooser->chosen($asked, $this->resolver);
    }

    /** Whether the form named a market at all, whatever this employee may do with it. See {@see MarketChooser::namesAMarket()}. */
    public function namesAMarket(mixed $asked): bool
    {
        return $this->chooser->namesAMarket($asked);
    }

    /**
     * One market's rows for a user type, by the key they are the wording of.
     *
     * @return Collection<string, NotificationMessage>
     */
    public function rowsOf(string $market, string $userType): Collection
    {
        return NotificationMessage::query()
            ->where('user_type', $userType)
            ->where(MarketNotificationText::COLUMN, $market)
            ->orderBy('id')
            ->get()
            ->keyBy('key');
    }

    /**
     * Writes what the screen submitted for ONE market: a row where there are words or a switch of its own, no row where there is neither.
     *
     * A text in one language only is kept: the row then holds no English of its own, and the resolver reads the platform's English for it.
     *
     * @param list<string> $keys the platform's keys for this user type, which are the only keys a market may have wording for
     * @param array<string, mixed> $submitted the form, as `message_<key>` (a list by locale), `status_<key>` and `lang_<key>`
     */
    public function save(string $market, string $userType, array $keys, array $submitted): void
    {
        $platform = NotificationMessage::query()
            ->where('user_type', $userType)
            ->where($this->resolver->thePlatformsOwnRow())
            ->pluck('status', 'key');

        foreach ($keys as $key) {
            $locales = (array) ($submitted['lang_' . $key] ?? []);
            $messages = (array) ($submitted['message_' . $key] ?? []);
            $words = array_filter(array_map(static fn (mixed $written): string => trim((string) $written), $messages));
            $status = (int) (bool) ($submitted['status_' . $key] ?? 0);
            $hasItsOwnSwitch = $locales !== [] && $status !== (int) ($platform[$key] ?? $status);

            if ($words === [] && !$hasItsOwnSwitch) {
                $this->forget(market: $market, userType: $userType, key: $key);

                continue;
            }

            $row = $this->write(
                market: $market,
                userType: $userType,
                key: $key,
                message: (string) $this->wordsOf(locales: $locales, messages: $messages, locale: 'en'),
                status: $status,
            );

            foreach ($locales as $index => $locale) {
                if ($locale === 'en') {
                    continue;
                }

                $words = $this->wordsOf(locales: $locales, messages: $messages, locale: (string) $locale);
                $translation = ['translationable_type' => NotificationMessage::class, 'translationable_id' => $row->id, 'locale' => (string) $locale, 'key' => 'message'];

                if ($words === null) {
                    Translation::query()->where($translation)->delete();
                } else {
                    Translation::query()->updateOrCreate($translation, ['value' => $words]);
                }
            }
        }
    }

    /**
     * The market's row for one key, made if it is not there.
     *
     * `storefront_country` is not on the model's fillable list -- nothing but this writes it -- so the row is created through the model,
     * which runs its events, and the market is then set by the query builder. The two statements are one action: a row created without
     * its market would be a SECOND platform row, read by every market, which is the worst shape a failure here could take.
     */
    private function write(string $market, string $userType, string $key, string $message, int $status): NotificationMessage
    {
        return DB::transaction(function () use ($market, $userType, $key, $message, $status): NotificationMessage {
            $row = $this->rowsOf(market: $market, userType: $userType)->get($key);

            if ($row !== null) {
                $row->update(['message' => $message, 'status' => $status]);

                return $row;
            }

            $made = NotificationMessage::create(['user_type' => $userType, 'key' => $key, 'message' => $message, 'status' => $status]);
            NotificationMessage::query()->whereKey($made->id)->update([MarketNotificationText::COLUMN => $market]);

            return $made->refresh();
        });
    }

    /** Takes one market's wording away, with the translations that belong to it, so the market follows the platform again. */
    private function forget(string $market, string $userType, string $key): void
    {
        $row = $this->rowsOf(market: $market, userType: $userType)->get($key);

        if ($row === null) {
            return;
        }

        DB::transaction(static function () use ($row): void {
            Translation::query()
                ->where('translationable_type', NotificationMessage::class)
                ->where('translationable_id', $row->id)
                ->delete();
            $row->delete();
        });
    }

    /**
     * The words submitted for one locale, or null when the field was left empty -- which is how an operator says "this market says what
     * the platform says".
     *
     * @param list<mixed> $locales
     * @param list<mixed> $messages
     */
    private function wordsOf(array $locales, array $messages, string $locale): ?string
    {
        $index = array_search($locale, array_map(static fn (mixed $value): string => (string) $value, $locales), true);

        if ($index === false) {
            return null;
        }

        $words = trim((string) ($messages[$index] ?? ''));

        return $words === '' ? null : $words;
    }
}
