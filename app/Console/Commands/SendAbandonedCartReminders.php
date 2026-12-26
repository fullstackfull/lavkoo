<?php

namespace App\Console\Commands;

use App\Mail\AbandonedCartReminderMail;
use App\Models\AbandonedCartReminder;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingStorefront;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Retention\AbandonedCartService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the abandoned-cart reminders (Phase 2.4).
 *
 * This command puts mail in front of real people, so it is built to be **hard to fire by accident**:
 *
 *  - It does nothing unless the store owner has switched the feature on in the admin settings.
 *  - `--dry-run` prints exactly who would be written to and sends nothing. It is the intended way
 *    to try it the first time, and the output is the same table either way.
 *  - Every send is written to `abandoned_cart_reminders` **before** the mail leaves, keyed
 *    uniquely on (cart_group_id, stage). A second run cannot repeat a message even if the first
 *    run died halfway.
 *  - A per-run `--limit` caps the blast radius while the schedule is being tuned.
 *  - A cart whose storefront may not sell is skipped before anything is written for it, so it is reminded
 *    once the storefront sells again. The storefront is asked again just before each send, because a stop
 *    can be made while a run is under way.
 *  - While storefronts are on, each message is sent as the shop it speaks for (MarketingStorefront): its
 *    account, its language and money, its name in the subject, and its own lines of the cart.
 *
 * Schedule it hourly once configured; the idle threshold, not the cron frequency, decides when a
 * cart is old enough to chase.
 */
class SendAbandonedCartReminders extends Command
{
    protected $signature = 'cart:remind-abandoned
                            {--dry-run : List the recipients and send nothing}
                            {--stage=1 : Position in the reminder sequence}
                            {--limit=100 : Maximum messages this run}';

    protected $description = 'Email customers who left items in their cart (off until enabled in settings)';

    public function handle(AbandonedCartService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $stage = max(1, (int) $this->option('stage'));
        $limit = max(1, (int) $this->option('limit'));

        if (!$service->isEnabled()) {
            $this->warn('Abandoned-cart reminders are switched off. Enable them in the admin settings first.');

            // Not a failure: a disabled feature on a schedule should stay quiet, not alarm.
            return self::SUCCESS;
        }

        $candidates = $service->findAbandoned(stage: $stage);

        if ($candidates->isEmpty()) {
            $this->info('No abandoned carts match the current thresholds.');

            return self::SUCCESS;
        }

        $selected = $candidates->take($limit);
        if ($candidates->count() > $selected->count()) {
            // Never let a cap look like a complete run.
            $this->warn(sprintf(
                '%d carts matched; sending to the %d most recent because of --limit. Re-run for the rest.',
                $candidates->count(),
                $selected->count()
            ));
        }

        $this->table(
            ['cart group', 'recipient', 'guest', 'items', 'value', 'idle since'],
            $selected->map(fn (array $row) => [
                $row['cart_group_id'],
                $this->maskEmail($row['email']),
                $row['is_guest'] ? 'yes' : 'no',
                $row['item_count'],
                withinTheMarketOf(market: $row['storefront'], callback: static fn (): string => amountWithoutCode(amount: $row['cart_value'])),
                Carbon::parse($row['last_activity'])->diffForHumans(),
            ])->all()
        );

        if ($dryRun) {
            $this->info(sprintf('Dry run: %d message(s) would be sent. Nothing was emailed.', $selected->count()));

            return self::SUCCESS;
        }

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($selected as $row) {
            if ($service->isStoppedByItsStorefront(cartGroupId: $row['cart_group_id'])) {
                $skipped++;

                continue;
            }

            // Written first, and inside its own try: the unique key on (cart_group_id, stage) is
            // what stops a repeat, so it has to exist before the mail can possibly go out. If the
            // insert loses a race, another worker already claimed this cart — skip it silently.
            try {
                $reminder = AbandonedCartReminder::create([
                    'cart_group_id' => $row['cart_group_id'],
                    'customer_id' => $row['customer_id'],
                    'is_guest' => $row['is_guest'],
                    'email' => $row['email'],
                    'stage' => $stage,
                    'cart_value' => $row['cart_value'],
                    'item_count' => $row['item_count'],
                    'sent_at' => Carbon::now(),
                ]);
            } catch (\Throwable) {
                continue;
            }

            try {
                $storefront = $row['storefront'] ?? null;

                MarketingStorefront::mail(
                    country: $storefront,
                    email: $row['email'],
                    send: fn () => Mail::to($row['email'])->send(new AbandonedCartReminderMail(
                        reminder: $reminder,
                        recoveryUrl: $service->recoveryUrl(reminder: $reminder, storefront: $storefront),
                        unsubscribeUrl: $this->unsubscribeUrl(reminder: $reminder, market: $row['market'] ?? null),
                        storefront: $storefront,
                    )),
                );
                $sent++;
            } catch (\Throwable $exception) {
                $failed++;
                // The ledger row stays. It records an attempt, and leaving it in place means a
                // retry cannot turn one failed send into two delivered ones.
                $this->error(sprintf('%s: %s', $this->maskEmail($row['email']), $exception->getMessage()));
            }
        }

        $this->info(sprintf(
            'Sent %d reminder(s).%s%s',
            $sent,
            $failed ? " {$failed} failed." : '',
            $skipped ? " {$skipped} left for later: their storefront may not sell." : ''
        ));

        return $failed && !$sent ? self::FAILURE : self::SUCCESS;
    }


    /**
     * The unsubscribe link for this reminder, or null while the consent gate is switched off.
     *
     * Null while it is off is deliberate: with the gate off this message has to be exactly the message the store sends
     * today, down to its text, and there is nothing yet that could record the withdrawal the link would promise.
     *
     * THE MARKET IS THE SWITCH HERE, and it is the only one. AbandonedCartService::findAbandoned puts a market on the
     * row it returns only when the gate is on, so a null market IS "the gate is off"; asking the gate again in this
     * method was a condition that could not change the answer, and a mutation removing it stayed green, so it is gone
     * rather than left in to look careful. What keeps the two in step is
     * MarketingConsentDormancyTest::test_with_the_switch_off_the_reminder_email_is_the_email_main_sends.
     *
     * The market is also the one the selection already asked the gate about — not resolved again here. A guest's
     * reminder row does not keep their guest id (a guest id is not a user id), so resolving it a second time from the
     * row silently fell back to the home market and the link offered to unsubscribe a market the person is not in.
     */
    private function unsubscribeUrl(AbandonedCartReminder $reminder, ?string $market): ?string
    {
        if ($market === null) {
            return null;
        }

        // Not `is_guest ? null : customer_id`: findAbandoned already writes null there for a guest, so that ternary
        // could not change the answer for any input and a mutation removing it stayed green. The line that looks
        // careful and is not goes, the same way the previous round removed its twin three lines up.
        $customerId = $reminder->customer_id;

        if ($customerId) {
            return MarketingUnsubscribeLink::forCustomer(
                customerId: (int) $customerId,
                market: $market,
                channel: MarketingConsent::CHANNEL_EMAIL,
                purpose: MarketingConsent::PURPOSE_ABANDONED_CART,
                sentTo: (string) $reminder->email,
            );
        }

        return MarketingUnsubscribeLink::forEmail(
            email: (string) $reminder->email,
            market: $market,
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_ABANDONED_CART,
        );
    }

    /** Console output is logged and screen-shared; addresses do not need to be in it in full. */
    private function maskEmail(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 2) . str_repeat('*', max(1, mb_strlen($user) - 2)) . '@' . $domain;
    }
}
