<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\Settings\StoredCredentialConversion;
use App\Services\Settings\StoredCredentials;
use Illuminate\Console\Command;

/**
 * Encrypts the gateway and SMS credentials an installation already holds, or puts them back in plain text (G-16).
 *
 * An operator's step and nobody else's: it is run by hand, after a backup of `addon_settings` and after the application-key check of
 * docs/gcc/SERVER_PREFLIGHT.md section E. No migration, no schedule and no deployment runs it.
 */
class GatewayCredentialsConvertCommand extends Command
{
    protected $signature = 'gcc:gateway-credentials:convert
        {direction : encrypt, or decrypt to put the credentials back in plain text}
        {--apply : write the rows (without it the command only reports what it would do)}';

    protected $description = 'Encrypt the stored credentials of the payment-gateway and SMS settings, or put them back in plain text. Dry run by default; it prints the names of fields and never a value';

    public function handle(StoredCredentialConversion $conversion, StoredCredentials $credentials, AuditLogger $audit): int
    {
        $direction = strtolower(trim((string) $this->argument('direction')));
        $apply = (bool) $this->option('apply');

        if (!in_array($direction, [StoredCredentialConversion::ENCRYPT, StoredCredentialConversion::DECRYPT], true)) {
            $this->error("The direction must be encrypt or decrypt, and '{$direction}' is neither.");

            return self::FAILURE;
        }

        // Only encrypting is refused. The way back has to stay open on exactly the installations that must not encrypt.
        $refusal = $direction === StoredCredentialConversion::ENCRYPT ? $credentials->refusal() : null;

        if ($refusal !== null) {
            $this->error("Refusing to encrypt: {$refusal}. Nothing was read or changed.");

            return self::FAILURE;
        }

        $entries = $conversion->run(direction: $direction, apply: $apply);
        $converted = array_values(array_filter($entries, static fn (array $entry): bool => $entry['converted'] !== []));

        $this->table(
            ['Type', 'Gateway', 'Column', "To {$direction}", 'Cannot be opened'],
            array_map(static fn (array $entry): array => [
                $entry['type'],
                $entry['gateway'],
                $entry['column'],
                $entry['is_a_set'] ? implode(', ', $entry['converted']) : 'not valid JSON: left as it is',
                implode(', ', $entry['unreadable']),
            ], $entries),
        );

        if ($apply && $converted !== []) {
            $audit->record(
                action: match ($direction) {
                    StoredCredentialConversion::ENCRYPT => 'settings.gateway_credentials_encrypted',
                    StoredCredentialConversion::DECRYPT => 'settings.gateway_credentials_decrypted',
                },
                context: ['by' => 'artisan', 'gateways' => array_values(array_unique(array_column($converted, 'gateway')))],
            );
        }

        $this->line(match (true) {
            $converted === [] => "There is no credential to {$direction}.",
            $apply => 'Done: ' . count($converted) . ' stored set(s) were rewritten.',
            default => 'Dry run: nothing was written. ' . count($converted) . ' stored set(s) would be rewritten. Run again with --apply after a backup of addon_settings.',
        });

        $this->sayWhatTheNextSaveDoes(direction: $direction, credentials: $credentials);

        return $this->isClean(entries: $entries) ? self::SUCCESS : self::FAILURE;
    }

    /** The rows and the setting are two things: a row converted against the setting is stored the other way again by the next save of its form. */
    private function sayWhatTheNextSaveDoes(string $direction, StoredCredentials $credentials): void
    {
        if ($direction === StoredCredentialConversion::ENCRYPT && !$credentials->isWanted()) {
            $this->warn('GCC_ADMIN_CREDENTIALS_ENCRYPTED is off: the next save of a gateway or an SMS provider stores its credentials in plain text again.');
        }

        if ($direction === StoredCredentialConversion::DECRYPT && $credentials->isWanted()) {
            $this->warn('GCC_ADMIN_CREDENTIALS_ENCRYPTED is on: the next save of a gateway or an SMS provider encrypts its credentials again.');
        }
    }

    /** @param list<array{unreadable: list<string>, is_a_set: bool}> $entries */
    private function isClean(array $entries): bool
    {
        $unreadable = array_filter($entries, static fn (array $entry): bool => $entry['unreadable'] !== [] || !$entry['is_a_set']);

        if ($unreadable !== []) {
            $this->error(count($unreadable) . ' stored set(s) hold something this application key does not open or cannot read. They were left as they are: re-enter those credentials on their form.');
        }

        return $unreadable === [];
    }
}
