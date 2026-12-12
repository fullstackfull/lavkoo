<?php

namespace Tests\Support\Concurrency;

use App\Models\AbandonedCartReminder;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

/**
 * A reminder run that DIES, in a process of its own, so that what it left behind is what a later run has to work with.
 *
 * `SendAbandonedCartReminders` claims a cart before it writes to anybody -- the row in `abandoned_cart_reminders` is
 * inserted, keyed uniquely on (cart_group_id, stage), and only then is the mail handed over -- and its docblock says a
 * second run "cannot repeat a message even if the first run died halfway". Nothing could prove that in one process: a
 * test's own run commits its rows at the end, and a crash simulated with an exception unwinds to the same transaction.
 * A real process that is SIGKILLed mid-loop leaves committed rows and a half-finished job behind, which is the only
 * state in which the claim means anything.
 *
 * Each operation here therefore ends by killing itself with SIGKILL -- not an exception, not exit(): the signal a
 * supervisor sends and a container stop delivers, which runs no destructor, flushes no buffer and finishes no
 * transaction. Because the worker's own report line is printed after the operation RETURNS, and it never returns, the
 * report is printed from here first; `ConcurrentRunner::reportsOf()` reads the last JSON line of the process's output,
 * so that line is the report.
 *
 * What was delivered has to outlive the process too, so a `MessageSent` listener appends each recipient to a file the
 * parent reads. The transport is the array one and the message is really built: the mailable is rendered, the way a
 * server would render it, so a run that dies after the send is a run whose message really left.
 */
final class AbandonedCartOperations
{
    /**
     * Runs `cart:remind-abandoned` and dies at the point the test names.
     *
     *  - `claim`: inside the model's `created` event, so the row is committed and the mail was never handed over.
     *  - `first_send`: inside `MessageSent`, after the first message has really been built and sent and appended to the
     *    delivery file, with the rest of the selection unreached.
     *
     * @param array{die_at: string, delivered_to: string, stage?: int, limit?: int} $args
     * @return array{died_at: string, delivered: int} when it is asked to die at neither point
     */
    public static function remindAndDie(array $args): array
    {
        $deliveredTo = (string) $args['delivered_to'];
        $dieAt = (string) $args['die_at'];
        config(['mail.default' => 'array']);

        Event::listen(MessageSent::class, static function (MessageSent $event) use ($deliveredTo, $dieAt): void {
            file_put_contents($deliveredTo, self::firstRecipientOf($event) . "\n", FILE_APPEND | LOCK_EX);
            if ($dieAt === 'first_send') {
                self::reportAndDie(['died_at' => 'first_send', 'delivered' => self::deliveredCount($deliveredTo)]);
            }
        });

        if ($dieAt === 'claim') {
            AbandonedCartReminder::created(static function (AbandonedCartReminder $reminder) use ($deliveredTo): void {
                self::reportAndDie(['died_at' => 'claim', 'claimed' => $reminder->cart_group_id, 'delivered' => self::deliveredCount($deliveredTo)]);
            });
        }

        Artisan::call('cart:remind-abandoned', ['--stage' => (int) ($args['stage'] ?? 1), '--limit' => (int) ($args['limit'] ?? 10)]);

        return ['died_at' => 'never', 'delivered' => self::deliveredCount($deliveredTo)];
    }

    /** The one address this message went to, which is all these tests ask of it. */
    private static function firstRecipientOf(MessageSent $event): string
    {
        return $event->message->getTo()[0]->getAddress();
    }

    private static function deliveredCount(string $deliveredTo): int
    {
        return is_file($deliveredTo) ? count(array_filter(explode("\n", (string) file_get_contents($deliveredTo)))) : 0;
    }

    /**
     * Prints this process's report and then kills it the way a supervisor would.
     *
     * The report is printed here because SIGKILL gives the worker nothing to print it in. SIGKILL and not exit(): an
     * exit runs shutdown functions, closes the connection cleanly and would make this a tidy stop rather than a death.
     *
     * @param array<string, mixed> $result
     */
    private static function reportAndDie(array $result): never
    {
        $now = microtime(true);
        echo json_encode(['pid' => getmypid(), 'ok' => true, 'result' => $result, 'started_at' => $now, 'finished_at' => $now], JSON_UNESCAPED_UNICODE), "\n";
        // A signal flushes nothing, so the line has to be out of this process before the signal arrives.
        flush();
        posix_kill(getmypid(), SIGKILL);
        // Unreachable: SIGKILL cannot be caught, blocked or ignored. Here so the signature is honest about never returning.
        exit(1);
    }
}
