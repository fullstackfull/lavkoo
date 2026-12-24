<?php

namespace App\Console\Commands;

use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingMarket;
use App\Services\Marketing\Newsletter;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sends one issue of one shop's newsletter to the people on its list who agreed to it (I1-05).
 *
 * It puts mail in front of real people, so it is built to be hard to fire by accident: it does nothing while its setting is off, it says how
 * many people it would write to and stops there unless it is told `--send`, and nothing schedules it. One person is sent one issue once,
 * however often it is run, so a run that died is run again. A message that failed is counted apart from one that was sent, and is sent again only
 * with `--retry-failed`, because an error does not say whether the mail server had it.
 */
class SendNewsletter extends Command
{
    private const LONGEST_ISSUE_NAME = 60;

    private const HOW_TO_RETRY = 'Once the reason is put right, add --retry-failed to write to them again. '
        . 'A mail server that took a message before the error would then deliver it twice.';

    protected $signature = 'newsletter:send
                            {issue : The name of this issue, such as 2027-01. One person is sent one issue once}
                            {--market= : The country of the shop whose newsletter this is. Leave it out while the platform is one shop}
                            {--subject= : The subject line}
                            {--text= : The path of a text file (UTF-8) with what the issue says. An empty line begins a new paragraph}
                            {--retry-failed : Write as well to the people whose message failed in an earlier run of this issue}
                            {--send : Send it. Without this the command only says how many people it would write to}';

    protected $description = "Email an issue of a shop's newsletter to the people who agreed to it (off until enabled in config/marketing.php)";

    public function handle(Newsletter $newsletter): int
    {
        $issue = trim((string) $this->argument('issue'));
        $market = MarketingConsent::market((string) ($this->option('market') ?: MarketingMarket::homeMarket()));
        $refusal = $this->whatIsWrongWith(issue: $issue, market: $market) ?? $newsletter->refusal(market: $market);

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $readers = $newsletter->readersOf(market: $market);
        $deliveries = $newsletter->deliveriesTo(issue: $issue, market: $market, readers: $readers);
        $alreadySent = $deliveries->whereNotNull('sent_at');
        $failedBefore = $deliveries->whereNotNull('failed_at');
        $retryFailed = (bool) $this->option('retry-failed');
        $waiting = $readers->diffKeys($retryFailed ? $deliveries->diffKeys($failedBefore) : $deliveries);
        $agreed = $waiting->filter(static fn (array $reader): bool => $newsletter->mayBeSentTo(reader: $reader, market: $market));

        $this->info(sprintf(
            'Issue %s would be sent to %d of the %d people on the %s list. %d were sent it already and %d have not agreed to it.',
            $issue,
            $agreed->count(),
            $readers->count(),
            $market,
            $alreadySent->count(),
            $waiting->count() - $agreed->count(),
        ));

        $this->sayWhoWasNotReached(
            failed: $retryFailed ? 0 : $failedBefore->count(),
            begun: $deliveries->whereNull('sent_at')->whereNull('failed_at')->count(),
        );

        if (!$this->option('send')) {
            $this->line('Nothing was sent. Add --send to send it.');

            return self::SUCCESS;
        }

        $subject = trim((string) $this->option('subject'));
        $text = (string) file_get_contents((string) $this->option('text'));
        $sent = 0;
        $failed = 0;

        foreach ($agreed as $reader) {
            try {
                $sent += $newsletter->send(
                    issue: $issue,
                    market: $market,
                    subject: $subject,
                    text: $text,
                    reader: $reader,
                    retryFailed: $retryFailed,
                ) ? 1 : 0;
            } catch (Throwable $exception) {
                // One mailbox that refuses does not cost the rest of the list their issue. The person stays recorded, as with every
                // marketing send here: nobody is written to twice unasked because a first attempt could not be told from a delivery.
                $failed++;
                report($exception);
            }
        }

        $this->info("Sent {$sent} message(s)." . ($failed ? " {$failed} failed." : ''));
        if ($failed) {
            $this->warn(self::HOW_TO_RETRY);
        }

        return $failed && !$sent ? self::FAILURE : self::SUCCESS;
    }

    /** The people an earlier run began to write to and is not known to have reached, whom this run leaves out. */
    private function sayWhoWasNotReached(int $failed, int $begun): void
    {
        if ($failed) {
            $this->warn("{$failed} were not reached: their message failed in an earlier run. " . self::HOW_TO_RETRY);
        }
        if ($begun) {
            $this->warn("{$begun} were begun by a run that is still going or that stopped, so whether they were sent it is not known. "
                . 'They are left out.');
        }
    }

    /** What this run was not told, or was told wrongly, or null. The text of an issue is asked for only when it is to be sent. */
    private function whatIsWrongWith(string $issue, string $market): ?string
    {
        $text = (string) $this->option('text');

        return match (true) {
            $issue === '' || mb_strlen($issue) > self::LONGEST_ISSUE_NAME => 'Name the issue in ' . self::LONGEST_ISSUE_NAME . ' characters or fewer.',
            !MarketingConsent::isMarket($market) => "There is no shop for {$market}.",
            !$this->option('send') => null,
            trim((string) $this->option('subject')) === '' => 'Give the issue a subject line with --subject.',
            !is_file($text) || trim((string) file_get_contents($text)) === '' => 'Give the path of a file with the text of the issue in --text.',
            default => null,
        };
    }
}
