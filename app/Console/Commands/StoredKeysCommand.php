<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\Settings\StoredCredentialConversion;
use App\Services\Settings\StoredCredentials;
use App\Services\Settings\StoredKeyConversion;
use Illuminate\Console\Command;

/** The one step by which the owner has the keys of the providers stored encrypted, or as they were. No update and no schedule runs it. */
class StoredKeysCommand extends Command
{
    protected $signature = 'gcc:stored-keys
        {direction=state : state, encrypt or decrypt}
        {--apply : write (without it the command only says what it would do)}';

    protected $description = 'Say how the keys of the mail, push, sign-in, map, storage, payment, SMS and AI providers are stored, encrypt them or put them back. It prints names and never a value';

    public function handle(StoredKeyConversion $conversion, StoredCredentials $credentials, AuditLogger $audit): int
    {
        $direction = strtolower(trim((string) $this->argument('direction')));

        if ($direction === 'state') {
            return $this->sayTheState(conversion: $conversion);
        }

        if (!in_array($direction, [StoredCredentialConversion::ENCRYPT, StoredCredentialConversion::DECRYPT], true)) {
            $this->error('Say state, encrypt or decrypt.');

            return self::FAILURE;
        }

        $isEncrypting = $direction === StoredCredentialConversion::ENCRYPT;

        if ($isEncrypting && $credentials->refusalOfTheKey() !== null) {
            $this->error("Refusing to encrypt: {$credentials->refusalOfTheKey()}. Nothing was changed. Give the shop its own key with `php artisan key:generate` first: everybody has to sign in again after it.");

            return self::FAILURE;
        }

        if ($isEncrypting && $credentials->refusal() !== null) {
            $this->warn("The payment and SMS keys stay as they are: {$credentials->refusal()}.");
        }

        $apply = (bool) $this->option('apply');
        $entries = $conversion->run(direction: $direction, apply: $apply);
        $converted = array_values(array_filter($entries, static fn (array $entry): bool => $entry['converted'] !== []));

        $this->table(['Where', "To {$direction}", 'Cannot be opened'], array_map(static fn (array $entry): array => [$entry['place'], implode(', ', $entry['converted']), implode(', ', $entry['unreadable'])], $entries));

        if ($apply) {
            $audit->record(
                action: $isEncrypting ? 'settings.stored_keys_encrypted' : 'settings.stored_keys_decrypted',
                context: ['by' => 'artisan', 'places' => array_column($converted, 'place')],
            );
        }

        $this->line(match (true) {
            !$apply => 'Dry run: nothing was written. ' . count($converted) . ' place(s) would be rewritten. Make a backup of the database AND a copy of APP_KEY, then run again with --apply.',
            $isEncrypting => 'Done: ' . count($converted) . ' place(s) were rewritten, and keys saved from now on are encrypted. Keep APP_KEY: without it these keys have to be typed in again.',
            default => 'Done: ' . count($converted) . ' place(s) were put back, and keys saved from now on are stored as they are typed.',
        });

        if (!$isEncrypting && config(StoredCredentials::SWITCH)) {
            $this->warn('GCC_ADMIN_CREDENTIALS_ENCRYPTED is on in .env: the next save encrypts again.');
        }

        $doNotOpen = array_filter($entries, static fn (array $entry): bool => $entry['unreadable'] !== []);
        if ($doNotOpen !== []) {
            $this->error(count($doNotOpen) . ' place(s) hold a key this APP_KEY does not open. They were left as they are: put the old key into APP_PREVIOUS_KEYS, or type those keys in again.');
        }

        return $doNotOpen === [] ? self::SUCCESS : self::FAILURE;
    }

    private function sayTheState(StoredKeyConversion $conversion): int
    {
        $state = $conversion->state();
        $this->line("Encrypted: {$state['encrypted']}. In plain text: {$state['plain']}. Cannot be opened: {$state['unreadable']}.");

        if ($state['refusal'] !== null) {
            $this->warn("Encrypting is refused at the moment: {$state['refusal']}.");
        }

        return self::SUCCESS;
    }
}
