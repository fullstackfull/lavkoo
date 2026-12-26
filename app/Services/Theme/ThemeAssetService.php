<?php

namespace App\Services\Theme;

use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Services\Media\MediaSpecifications;
use App\Services\Theme\Studio\PictureSizes;
use App\Utils\InertSvg;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Uploads and deletes theme assets (Phase 1.1).
 *
 * Written defensively on purpose: this codebase already shipped an arbitrary-file-write through
 * ImageManager::upload(), which persisted raw bytes under the CLIENT-SUPPLIED extension. Nothing
 * here trusts the client — the extension is derived from the detected MIME type, the filename is
 * generated, and the destination path is fixed.
 */
class ThemeAssetService
{
    /** Detected MIME => the extension we will write. The client's filename is never used. */
    private const ALLOWED = [
        'image/jpeg'    => 'jpg',
        'image/png'     => 'png',
        'image/gif'     => 'gif',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
        'image/x-icon'  => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    /** The films a browser plays by itself: detected MIME => the extension we will write, and the pattern its first bytes must show. */
    private const FILMS = [
        'video/mp4' => ['mp4', '/^.{4}ftyp/s'],
        'video/x-m4v' => ['mp4', '/^.{4}ftyp/s'],
        'video/webm' => ['webm', '/^\x1A\x45\xDF\xA3.{0,64}webm/s'],
    ];

    public const PICTURE = 'picture';
    public const FILM = 'film';

    private const FILM_PURPOSE = 'theme_film';

    private const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    private ?bool $remembersOriginals = null;

    public function __construct(private readonly PictureSizes $sizes = new PictureSizes(), private readonly MediaSpecifications $specifications = new MediaSpecifications())
    {
    }

    /** Single source of truth for the size cap, so the controller/view cannot drift from the service. */
    public static function maxBytes(): int
    {
        return self::MAX_BYTES;
    }

    /** Extensions we accept, for the file picker's `accept` hint (a hint only — never a control). */
    public static function acceptedExtensions(): array
    {
        return array_values(array_unique(self::ALLOWED));
    }

    /**
     * @return array{asset:?ThemeAsset, error:?string}
     */
    public function upload(Theme $theme, UploadedFile $file, ?string $label = null, ?int $adminId = null): array
    {
        if (!$file->isValid()) {
            return ['asset' => null, 'error' => 'the_upload_failed'];
        }

        if ($file->getSize() > self::MAX_BYTES) {
            return ['asset' => null, 'error' => 'the_file_is_larger_than_5mb'];
        }

        // Sniff the actual BYTES with finfo rather than trusting getMimeType(), which can fall back
        // to the caller-supplied type. Verified concretely: a PHP payload renamed to .png reports
        // image/png via getMimeType() but text/x-php via finfo.
        $mime = $this->detectMimeType($file);
        if ($mime === null || !array_key_exists($mime, self::ALLOWED)) {
            return ['asset' => null, 'error' => 'only_image_files_are_allowed'];
        }

        $extension = self::ALLOWED[$mime];

        // SVG can carry scripting and is served inline, so it is an XSS vector. Accept it only when
        // it contains no script/handler/embedded content — a plain vector image.
        if ($extension === 'svg' && !$this->isSafeSvg($file)) {
            return ['asset' => null, 'error' => 'this_svg_contains_scripting_and_was_rejected'];
        }

        return $this->keep(theme: $theme, bytes: (string) $file->getContent(), extension: $extension, mime: $mime, label: $label, adminId: $adminId);
    }

    /**
     * A film for a section of a theme. What it is, is read from its bytes; the longest and heaviest that suit a page are written in the media specifications.
     *
     * @return array{asset:?ThemeAsset, error:?string}
     */
    public function uploadFilm(Theme $theme, UploadedFile $file, ?string $label = null, ?int $adminId = null): array
    {
        if (!$file->isValid()) {
            return ['asset' => null, 'error' => $file->getError() === UPLOAD_ERR_INI_SIZE ? 'the_server_takes_smaller_files_than_this_film' : 'the_upload_failed'];
        }
        if ($file->getSize() > $this->specifications->for(self::FILM_PURPOSE)->largest * 1024) {
            return ['asset' => null, 'error' => 'this_film_is_too_heavy_for_a_page'];
        }

        [$extension, $signature] = self::FILMS[$this->detectMimeType($file)] ?? [null, null];
        if ($extension === null || preg_match($signature, (string) file_get_contents($file->getRealPath(), length: 128)) !== 1) {
            return ['asset' => null, 'error' => 'only_mp4_and_webm_films_are_allowed'];
        }

        return $this->keep(theme: $theme, bytes: $file, extension: $extension, mime: "video/{$extension}", label: $label, adminId: $adminId);
    }

    /**
     * One part of a picture of the library, as a new picture beside it. The one it was cut from stays, and so does every section that shows it.
     *
     * @param  array{left: int, top: int, width: int, height: int}  $part  thousandths of the picture
     * @return array{asset:?ThemeAsset, error:?string}
     */
    public function crop(ThemeAsset $asset, array $part, ?int $adminId = null): array
    {
        $disk = Storage::disk($asset->disk);
        $cut = $disk->exists($asset->path) ? $this->sizes->cut(...$part, bytes: (string) $disk->get($asset->path), extension: pathinfo($asset->path, PATHINFO_EXTENSION)) : null;

        return $cut === null || $asset->theme === null
            ? ['asset' => null, 'error' => 'this_picture_cannot_be_cropped_here']
            : $this->keep(theme: $asset->theme, bytes: $cut['bytes'], extension: $cut['extension'], mime: 'image/webp', label: $asset->label, adminId: $adminId, croppedFrom: $asset);
    }

    /** Keeps a copy of a picture that came with the theme among the pictures of one theme, where it can be cropped, described and deleted like any other. */
    public function adopt(Theme $theme, string $file, string $label, ?int $adminId = null): array
    {
        return $this->keep(theme: $theme, bytes: (string) file_get_contents($file), extension: 'webp', mime: 'image/webp', label: $label, adminId: $adminId);
    }

    /**
     * A film is handed over as the file it came in, so that its weight is never held in memory.
     *
     * The name is generated and the directory is fixed: no part of the path comes from a request.
     *
     * @return array{asset:?ThemeAsset, error:?string}
     */
    private function keep(Theme $theme, string|UploadedFile $bytes, string $extension, string $mime, ?string $label, ?int $adminId, ?ThemeAsset $croppedFrom = null): array
    {
        try {
            $base = "theme-assets/{$theme->id}/theme-{$theme->id}-" . Str::random(24);
            $path = $bytes instanceof UploadedFile
                ? Storage::disk('public')->putFileAs(dirname($base), $bytes, basename($base) . ".{$extension}")
                : $this->sizes->store(disk: Storage::disk('public'), base: $base, extension: $extension, bytes: $bytes);
        } catch (\Throwable) {
            return ['asset' => null, 'error' => 'the_file_could_not_be_stored'];
        }

        if ($path === false) {
            return ['asset' => null, 'error' => 'the_file_could_not_be_stored'];
        }

        $asset = ThemeAsset::create([
            'theme_id'         => $theme->id,
            'label'            => $label ? Str::limit(trim($label), 120, '') : null,
            'path'             => $path,
            'disk'             => 'public',
            'mime_type'        => $mime,
            'size_bytes'       => $bytes instanceof UploadedFile ? $bytes->getSize() : strlen($bytes),
            'uploaded_by_type' => 'admin',
            'uploaded_by_id'   => $adminId,
        ] + ($croppedFrom !== null && $this->remembersOriginals() ? ['cropped_from_id' => $croppedFrom->id] : []));

        return ['asset' => $asset, 'error' => null];
    }

    /** Whether the database has the column a crop names its original in. */
    public function remembersOriginals(): bool
    {
        return $this->remembersOriginals ??= Schema::hasColumn('theme_assets', 'cropped_from_id');
    }

    /**
     * Detect the MIME type from the file's actual bytes.
     *
     * finfo reads magic bytes, so a renamed payload cannot pass: the extension and any
     * caller-supplied Content-Type are irrelevant here.
     */
    private function detectMimeType(UploadedFile $file): ?string
    {
        try {
            $path = $file->getRealPath();
            if (!$path || !is_readable($path)) {
                return null;
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            return is_string($mime) && $mime !== '' ? $mime : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Delete the row and its file; a missing file must not block removing the record. */
    public function delete(ThemeAsset $asset): bool
    {
        try {
            Storage::disk($asset->disk)->delete([$asset->path, ...PictureSizes::copiesOf($asset->path)]);
        } catch (\Throwable) {
            // fall through — the row should still go
        }

        return (bool) $asset->delete();
    }

    /** Accept an SVG only when it is a plain vector image: see InertSvg for what that excludes. */
    public function isSafeSvg(UploadedFile $file): bool
    {
        try {
            $content = (string) file_get_contents($file->getRealPath());
        } catch (\Throwable) {
            return false;
        }

        return InertSvg::isInert(svg: $content);
    }
}
