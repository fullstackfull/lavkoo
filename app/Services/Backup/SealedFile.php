<?php

namespace App\Services\Backup;

use RuntimeException;

/** One file locked with a key, written and read piece by piece, so its size never meets the memory limit. A changed, shortened or foreign file does not open. */
final class SealedFile
{
    private const MARK = "SHOPCOPY1\n";

    private const PIECE = 1048576;

    /** @param iterable<string> $content */
    public static function write(string $path, iterable $content, #[\SensitiveParameter] string $key): void
    {
        $file = fopen($path, 'xb') ?: throw new RuntimeException('the copy could not be created');
        chmod($path, 0600);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);

        try {
            self::put(file: $file, bytes: self::MARK . $header);
            $waiting = '';

            foreach ($content as $piece) {
                $waiting .= $piece;

                // One full piece always waits, because the last one has to be marked as the last.
                while (strlen($waiting) > self::PIECE) {
                    self::put(file: $file, bytes: sodium_crypto_secretstream_xchacha20poly1305_push($state, substr($waiting, 0, self::PIECE)));
                    $waiting = substr($waiting, self::PIECE);
                }
            }

            self::put(file: $file, bytes: sodium_crypto_secretstream_xchacha20poly1305_push($state, $waiting, '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL));

            if (!fflush($file)) {
                throw new RuntimeException('the copy could not be written to its end');
            }
        } finally {
            fclose($file);
        }
    }

    /** @return iterable<string> */
    public static function read(string $path, #[\SensitiveParameter] string $key): iterable
    {
        $file = is_file($path) ? fopen($path, 'rb') : false;

        if ($file === false) {
            throw new RuntimeException('the copy cannot be read');
        }

        try {
            if (fread($file, strlen(self::MARK)) !== self::MARK) {
                throw new RuntimeException('this file is not a copy the shop made');
            }

            $header = (string) stream_get_contents($file, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new RuntimeException('the copy ends before its end');
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);

            do {
                $piece = (string) stream_get_contents($file, self::PIECE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                $opened = $piece === '' ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $piece);

                if ($opened === false) {
                    throw new RuntimeException($piece === '' ? 'the copy ends before its end' : 'the copy does not open: another key locked it, or it was changed');
                }

                yield $opened[0];
            } while ($opened[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);

            if (fread($file, 1) !== '') {
                throw new RuntimeException('something was added to the end of the copy');
            }
        } finally {
            fclose($file);
        }
    }

    /** @param resource $file */
    private static function put($file, string $bytes): void
    {
        if (fwrite($file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('the copy could not be written to its end: is the disk full?');
        }
    }
}
