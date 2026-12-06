<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * A message about one order is written in that order's market: its money, its language, its selling company (I1-06, GCC-13).
 *
 * `OrderNotificationContext::within()` is what puts those in force, and every sender of an order notification is inside one today. Nothing
 * held that. A queue worker sends one order's notifications after another in one process, so a sender left outside the wrap does not read
 * the platform's settings — it reads whatever the LAST order or the queueing request left bound. The ninth listener, added by someone who
 * copied the eighth before the wrap was introduced, would tell a Kuwaiti seller about their order in Saudi riyals and English, and every
 * behavioural test in `OrderNotificationStorefrontTest` would stay green, because each drives a sender that IS wrapped.
 *
 * This is the census that refuses the ninth. It reads the application's own text rather than a list typed here: every call of the two
 * senders, every direct `Mail::to()` in a listener, and the one exemption, whose reason is re-checked on every run rather than trusted.
 */
final class EveryOrderNotificationIsSentInItsOrdersMarketTest extends TestCase
{
    private const WRAP = 'OrderNotificationContext::within(';

    /** The push sender. Its signature takes the order, so every call of it is about one order. */
    private const PUSH = 'sendOrderNotification(';

    /** The mail sender. It is shared with registration, password and wallet mail, so only an order-carrying listener's calls are ours. */
    private const MAIL = 'sendingMail(';

    /** What makes a listener order-carrying: it hands an order to the message it is building. */
    private const CARRIES_AN_ORDER = "data['order']";

    /**
     * The one sender of an order message that is NOT wrapped, and why that is not a defect today.
     *
     * `OrderReceivedNotifySellerListener` mails a seller about one order through `Mail::to()` directly, outside the wrap and outside the
     * queue. Nothing in the application dispatches its event: no `::dispatch`, no `event(new ...)`, nowhere. It is a complete dead path —
     * event, listener, mailable and view — that no order can reach, so there is no order whose market it could get wrong.
     *
     * The exemption is not taken on trust. The case below looks for a dispatcher on every run, and the moment anyone writes one this stops
     * being an exemption and becomes the defect it describes.
     *
     * @var array<string, string> listener file => the event that would have to be dispatched to reach it
     */
    private const UNREACHABLE = [
        'app/Listeners/OrderReceivedNotifySellerListener.php' => 'OrderReceivedNotifySellerEvent',
    ];

    /** @return array<string, string> file => contents, for every PHP file of the application */
    private function sourceOfTheApplication(): array
    {
        $files = [];

        foreach (['app', 'Modules'] as $tree) {
            $directory = base_path($tree);

            if (!is_dir($directory)) {
                continue;
            }

            /** @var \SplFileInfo $entry */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[str_replace(base_path() . '/', '', $entry->getPathname())] = file_get_contents($entry->getPathname());
                }
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * The character ranges of every `OrderNotificationContext::within(...)` call in one file, from the opening parenthesis to the one that
     * closes it. A sender is wrapped when its call begins inside one of these, which is what "passed as the callback" means in text.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function theWrappedRangesOf(string $source): array
    {
        $ranges = [];
        $offset = 0;

        while (($found = strpos($source, self::WRAP, $offset)) !== false) {
            $cursor = $found + strlen(self::WRAP) - 1;
            $depth = 0;

            for ($i = $cursor; $i < strlen($source); $i++) {
                $depth += $source[$i] === '(' ? 1 : ($source[$i] === ')' ? -1 : 0);

                if ($depth === 0) {
                    $ranges[] = [$found, $i];

                    break;
                }
            }

            $offset = $found + 1;
        }

        return $ranges;
    }

    private function isWrapped(int $position, array $ranges): bool
    {
        foreach ($ranges as [$from, $to]) {
            if ($position > $from && $position < $to) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> every offset at which $needle is CALLED, declarations excluded */
    private function callsOf(string $needle, string $source): array
    {
        $calls = [];
        $offset = 0;

        while (($found = strpos($source, $needle, $offset)) !== false) {
            $line = substr($source, (int) strrpos(substr($source, 0, $found), "\n"), 200);

            if (!str_contains($line, 'function ' . $needle) && !str_contains($line, '*')) {
                $calls[] = $found;
            }

            $offset = $found + 1;
        }

        return $calls;
    }

    public function test_every_push_about_an_order_is_sent_in_that_orders_market(): void
    {
        $wrapped = 0;

        foreach ($this->sourceOfTheApplication() as $file => $source) {
            $ranges = $this->theWrappedRangesOf($source);

            foreach ($this->callsOf(self::PUSH, $source) as $call) {
                $wrapped++;

                $this->assertTrue(
                    $this->isWrapped($call, $ranges),
                    "{$file} sends a push about an order outside OrderNotificationContext::within(). The money, the language and the "
                    . 'selling company would then be whatever the queue worker or the request that queued the job last left bound, which '
                    . "for a market's order is another market's. Wrap the send: "
                    . 'OrderNotificationContext::within(order: $order, userType: $type, callback: fn () => ...).',
                );
            }
        }

        $this->assertGreaterThanOrEqual(8, $wrapped, 'no push sender was found, so this test is reading the wrong name');
    }

    public function test_every_email_about_an_order_is_sent_in_that_orders_market(): void
    {
        $wrapped = 0;

        foreach ($this->sourceOfTheApplication() as $file => $source) {
            if (!str_contains($source, self::CARRIES_AN_ORDER)) {
                continue;
            }

            $ranges = $this->theWrappedRangesOf($source);

            foreach ($this->callsOf(self::MAIL, $source) as $call) {
                $wrapped++;

                $this->assertTrue(
                    $this->isWrapped($call, $ranges),
                    "{$file} hands an order to an e-mail and sends it outside OrderNotificationContext::within(). The body renders every "
                    . 'amount through the currency in force and the template through the language in force, so an unwrapped send writes '
                    . "one market's order in another market's money and language.",
                );
            }
        }

        $this->assertGreaterThanOrEqual(2, $wrapped, 'no order-carrying mail sender was found, so this test is reading the wrong key');
    }

    /**
     * A listener that builds its own Mailable instead of going through the shared sender.
     *
     * The two senders above are the application's own doors. `Mail::to()->send(new ...)` walks past both, and the one listener that does it
     * is the dead path named in UNREACHABLE. Any other is a sender nobody taught about the order's market.
     */
    public function test_no_listener_mails_about_an_order_through_a_door_of_its_own(): void
    {
        foreach ($this->sourceOfTheApplication() as $file => $source) {
            if (!str_starts_with($file, 'app/Listeners/') || array_key_exists($file, self::UNREACHABLE)) {
                continue;
            }

            $ranges = $this->theWrappedRangesOf($source);

            foreach ($this->callsOf('Mail::to(', $source) as $call) {
                $this->assertTrue(
                    $this->isWrapped($call, $ranges),
                    "{$file} builds and sends its own Mailable outside OrderNotificationContext::within(). If the message is about one "
                    . 'order it has to be written in that order\'s market; if it is not, it does not belong in a listener this census '
                    . 'reads. Send it through EmailTemplateTrait::sendingMail() inside the wrap.',
                );
            }
        }

        $this->addToAssertionCount(1);
    }

    /**
     * The exemption, re-earned on every run.
     *
     * `OrderReceivedNotifySellerListener` is exempt only because no order can reach it. The moment someone dispatches its event that
     * ceases to be true, and this fails rather than the exemption quietly becoming a hole.
     */
    public function test_the_one_unwrapped_sender_is_still_unreachable(): void
    {
        foreach (self::UNREACHABLE as $file => $event) {
            $this->assertFileExists(base_path($file), "{$file} is gone; take it out of UNREACHABLE");

            $this->assertStringNotContainsString(
                'OrderNotificationContext',
                file_get_contents(base_path($file)),
                "{$file} is wrapped now, which is better than exempt: take it out of UNREACHABLE so the census reads it.",
            );

            $dispatchers = [];

            foreach ($this->sourceOfTheApplication() as $candidate => $source) {
                if (str_contains($candidate, $event) || str_contains($candidate, str_replace('Event', 'Listener', $event))) {
                    continue;
                }

                if (preg_match('/\b' . preg_quote($event, '/') . '::dispatch|event\s*\(\s*new\s+' . preg_quote($event, '/') . '|new\s+' . preg_quote($event, '/') . '\s*\(/', $source) === 1) {
                    $dispatchers[] = $candidate;
                }
            }

            $this->assertSame(
                [],
                $dispatchers,
                "{$event} is dispatched now (" . implode(', ', $dispatchers) . "), so {$file} is reachable and its exemption has lapsed. "
                . 'It mails a seller about one order outside OrderNotificationContext::within(), which means in whatever market the '
                . 'sending process last left bound. Wrap it and remove it from UNREACHABLE.',
            );
        }
    }
}
