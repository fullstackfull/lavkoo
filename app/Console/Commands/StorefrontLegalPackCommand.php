<?php

namespace App\Console\Commands;

use App\Services\Storefront\StorefrontLegalReviewPack;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;

class StorefrontLegalPackCommand extends Command
{
    protected $signature = 'gcc:storefront:legal-pack
        {country : the storefront, for example KW}
        {--words : also print the words of each text, for a reviewer who has no access to the panel}';

    protected $description = 'Prints what a lawyer of one country is handed: the company that sells there, the state and the hash of each required document in each language, the decision on its tax and the open questions. Read-only: it writes nothing and gives no opinion';

    public function handle(StorefrontLegalReviewPack $reviewPack): int
    {
        try {
            $pack = $reviewPack->of(country: (string) $this->argument('country'));
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->info("What a lawyer of {$pack['country']} is handed. It states what is on record; whether that is enough is the question.");
        $this->printCompany(company: $pack['company']);
        $this->printDocuments(documents: $pack['documents']);
        $this->printTax(tax: $pack['tax']);
        $this->printQuestions(questions: $pack['questions']);

        return self::SUCCESS;
    }

    /** @param array<string, ?string>|null $company */
    private function printCompany(?array $company): void
    {
        $this->newLine();
        $this->line('The company that sells there');

        if ($company === null) {
            $this->line('  No company is registered for this country.');
        }

        foreach ($company ?? [] as $field => $value) {
            $this->line(sprintf('  %s: %s', $field, trim((string) $value) === '' ? '(not given)' : $value));
        }
    }

    /** @param list<array{type: string, locale: string, version: ?int, state: string, hash: ?string, read: bool, body: ?string}> $documents */
    private function printDocuments(array $documents): void
    {
        $this->newLine();
        $this->line('The required documents');

        // One line for each and not a table: a hash is 64 characters, and the reviewer names it whole.
        foreach ($documents as $document) {
            $this->line(sprintf(
                '  %s (%s): %s',
                $document['type'],
                $document['locale'],
                $document['hash'] === null
                    ? $document['state']
                    : "version {$document['version']}, {$document['state']}, " . ($document['read'] ? 'named by a review' : 'named by no review') . ", hash {$document['hash']}",
            ));
        }

        if ($this->option('words')) {
            foreach (array_filter($documents, static fn (array $document): bool => $document['body'] !== null) as $document) {
                $this->newLine();
                $this->line("--- {$document['type']} ({$document['locale']}), version {$document['version']}, hash {$document['hash']} ---");
                $this->output->writeln($document['body'], OutputInterface::OUTPUT_RAW);
            }
        }
    }

    /** @param array{status: string, decision: ?string, approved_by: ?string, reference: ?string, approved_at: ?string, setup: ?string} $tax */
    private function printTax(array $tax): void
    {
        $this->newLine();
        $this->line('The decision on its tax');
        $this->line(sprintf('  on record: %s', $tax['decision'] === null ? "no decision that counts ({$tax['status']})" : "{$tax['decision']} ({$tax['status']}), by {$tax['approved_by']}, written in {$tax['reference']}, on {$tax['approved_at']}"));
        $this->line(sprintf('  an order there is taxed with: %s', $tax['setup'] ?? 'nothing, there is no setup for this country'));
    }

    /** @param list<string> $questions */
    private function printQuestions(array $questions): void
    {
        $this->newLine();
        $this->line('The questions that wait for an answer');

        foreach ($questions as $index => $question) {
            $this->line(sprintf('  %d. %s', $index + 1, $question));
        }

        if ($questions === []) {
            $this->line('  This installation holds no copy of them: they are in ' . StorefrontLegalReviewPack::QUESTIONS_PAGE . '.');
        }

        $this->newLine();
        $this->line('The opinion is recorded with gcc:storefront:legal-review, naming the reviewer, where the opinion is written, the day, and the hash of each text that was read.');
    }
}
