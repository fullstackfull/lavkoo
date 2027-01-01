<?php

namespace App\Services\Fulfillment\Centre;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** A file that is needed for one request only. It may hold names, telephones and addresses, so it is gone when the request is answered, whatever came of it. */
final class FileInPassing
{
    /** What `$write` put in the file. @param Closure(string): mixed $write */
    public static function written(string $kind, Closure $write): string
    {
        return self::held($kind, static function (string $path) use ($write): string {
            $write($path);

            return (string) file_get_contents($path);
        });
    }

    /** @template T @param Closure(string): T $use @return T */
    public static function brought(UploadedFile $file, Closure $use): mixed
    {
        // Which of the two a file is, its reader tells by the name.
        return self::held(strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv', static function (string $path) use ($file, $use): mixed {
            copy((string) $file->getRealPath(), $path);

            return $use($path);
        });
    }

    /** @template T @param Closure(string): T $use @return T */
    private static function held(string $kind, Closure $use): mixed
    {
        $path = sys_get_temp_dir() . '/' . Str::random(40) . '.' . $kind;
        touch($path);
        chmod($path, 0600);
        try {
            return $use($path);
        } finally {
            unlink($path);
        }
    }
}
