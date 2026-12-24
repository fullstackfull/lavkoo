<?php

namespace App\Console\Commands;

use App\Services\Identity\CustomerColumns;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Helper\ProgressBar;

/**
 * Counts the customer accounts that open with one password, typed by the operator.
 *
 * An account somebody else opens for a customer starts with a password nobody knows ({@see \App\Services\CustomerService::aPasswordNobodyKnows()}),
 * so a password that more than one person may know belongs to no account. This is how an operator reads whether that is true of the accounts
 * that are there, before and after having them reset. It changes nothing and names nobody: one figure is all it prints.
 *
 * The password is asked for at the prompt and HIDDEN as it is typed, for the reason {@see PaymentGatewayAccountUpsertCommand} gives. It is
 * written nowhere, and neither this file nor the answer says what to type.
 *
 * Every account's hash is tried, and a hash is slow on purpose: a large platform runs this in a quiet hour.
 */
class IdentityCountSharedPasswordCommand extends Command
{
    private const CHUNK = 500;

    protected $signature = 'gcc:identity:count-shared-password';

    protected $description = 'Count the customer accounts that open with one password, asked for at the prompt and hidden. Read only, and names nobody';

    public function handle(): int
    {
        $password = (string) $this->secret('The password to count (hidden, and written nowhere)');

        if ($password === '') {
            $this->error('No password was typed, so nothing was counted.');

            return self::FAILURE;
        }

        $accounts = DB::table(CustomerColumns::TABLE)->select(['id', 'password'])->whereNotNull('password')->where('password', '<>', '');
        $read = $accounts->count();
        $opened = 0;

        $this->withProgressBar($read, function (ProgressBar $progress) use ($accounts, $password, &$opened): void {
            $accounts->chunkById(self::CHUNK, function ($chunk) use ($progress, $password, &$opened): void {
                foreach ($chunk as $account) {
                    // PHP's own check and not the framework's, which stops at a hash of another algorithm instead of answering no.
                    $opened += (int) password_verify($password, $account->password);
                    $progress->advance();
                }
            });
        });

        $this->newLine();
        $this->line("{$opened} of {$read} customer accounts open with that password.");

        return self::SUCCESS;
    }
}
