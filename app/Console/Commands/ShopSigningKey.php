<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SpeaksWithoutADatabase;
use App\Services\Security\PublishedKeys;
use App\Utils\EnvironmentFile;
use Illuminate\Console\Command;

/**
 * Gives the shop a signing pair of its own for the sign-in of the apps and writes it into `.env`. Passport reads it from there before any file, so a
 * release that brings another storage/oauth-*.key changes nothing. The files are left as they are, and the private key is never shown.
 */
class ShopSigningKey extends Command
{
    use SpeaksWithoutADatabase;

    protected $signature = 'shop:signing-key
                            {--force : do not ask}
                            {--replace : write a new pair even where the shop has one of its own}';

    protected $description = 'Write a new signing pair for the sign-in of the apps into .env';

    public function handle(): int
    {
        $path = app()->environmentFilePath();
        $isWritten = preg_match('/^\s*PASSPORT_PRIVATE_KEY\s*=\s*\S/m', is_file($path) ? (string) file_get_contents($path) : '') === 1;

        if (!$this->option('replace') && $isWritten) {
            $this->line($this->word('a_signing_key_of_the_shop_stands_in_the_file_env_already'));

            return self::SUCCESS;
        }

        if (!$this->option('replace') && PublishedKeys::signingKey() === PublishedKeys::OWN) {
            $this->line($this->word('the_shop_signs_with_a_key_of_its_own_already'));

            return self::SUCCESS;
        }

        $this->warn($this->word('everybody_signed_in_to_the_apps_has_to_sign_in_once_more'));

        if (!$this->option('force') && !$this->confirm($this->word('write_a_new_signing_key_now'))) {
            return self::FAILURE;
        }

        $pair = openssl_pkey_new(['private_key_bits' => 4096, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        if ($pair === false || !openssl_pkey_export($pair, $private)) {
            $this->error($this->word('the_server_could_not_make_a_key'));

            return self::FAILURE;
        }

        // The public one first: should the second line not be written, the pair does not fit and the monitoring says so.
        EnvironmentFile::set(path: $path, key: 'PASSPORT_PUBLIC_KEY', value: $this->onOneLine(key: openssl_pkey_get_details($pair)['key']));
        EnvironmentFile::set(path: $path, key: 'PASSPORT_PRIVATE_KEY', value: $this->onOneLine(key: $private));

        $this->info($this->word('the_new_signing_key_stands_in_the_file_env'));

        if (app()->configurationIsCached()) {
            $this->warn($this->word('it_counts_once_this_line_was_run') . ': php artisan config:cache');
        }

        return self::SUCCESS;
    }

    private function onOneLine(#[\SensitiveParameter] string $key): string
    {
        return str_replace("\n", '\\n', trim($key));
    }
}
