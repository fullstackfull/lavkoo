<?php

namespace App\Services\Security;

use App\Utils\PlainFileName;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The private key a shop signs in to Apple with: a file no address leads to, read by the application alone.
 *
 * A key uploaded before 2026-12-30 lies among the public files. It is read where it lies, its folder is closed to the web server at the first reading, and it moves
 * to the private folder when the page of the sign-in is saved the next time.
 */
final class AppleSignInKey
{
    private const FOLDER = 'apple-login/';

    private const CLOSED = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";

    /** @return string the name the settings keep */
    public function keep(UploadedFile $file): string
    {
        $name = now()->toDateString() . '-' . Str::random(40) . '.p8';
        if (!$this->private()->put(self::FOLDER . $name, (string) $file->get())) {
            throw new RuntimeException('The key could not be written to the private folder.');
        }

        return $name;
    }

    public function read(?string $name): string
    {
        $path = self::FOLDER . (PlainFileName::of($name) ?? throw new RuntimeException('No key is kept for the sign-in with Apple.'));

        if ($this->private()->exists($path)) {
            return (string) $this->private()->get($path);
        }

        $this->closeThePublicFolder();

        return $this->publicDisk(path: $path)?->get($path) ?? throw new RuntimeException('The key of the sign-in with Apple is not in its folder.');
    }

    /** Moves a key of the older place. The public copy goes only after the private one has been read back. */
    public function moveIn(?string $name): void
    {
        $path = PlainFileName::isPlain($name) ? self::FOLDER . $name : null;
        $public = $path === null ? null : $this->publicDisk(path: $path);
        if ($public === null) {
            return;
        }

        $key = (string) $public->get($path);
        if (!$this->private()->exists($path)) {
            $this->private()->put($path, $key);
        }
        if ($key !== '' && $this->private()->get($path) === $key) {
            $public->delete($path);
        }
    }

    private function private(): Filesystem
    {
        return Storage::disk('private_keys');
    }

    private function publicDisk(string $path): ?Filesystem
    {
        $local = Storage::disk('public');
        if ($local->exists($path)) {
            return $local;
        }

        return config('filesystems.disks.s3.bucket') && rescue(static fn (): bool => Storage::disk('s3')->exists($path), false) ? Storage::disk('s3') : null;
    }

    private function closeThePublicFolder(): void
    {
        $public = Storage::disk('public');
        if ($public->exists(self::FOLDER) && !$public->exists(self::FOLDER . '.htaccess')) {
            $public->put(self::FOLDER . '.htaccess', self::CLOSED);
        }
    }
}
