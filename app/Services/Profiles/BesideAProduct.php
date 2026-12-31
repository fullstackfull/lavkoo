<?php

namespace App\Services\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileChangeRequest;
use App\Services\Catalog\FilmOfAProduct;
use App\Traits\FileManagerTrait;
use App\Traits\StorageTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** The one picture or film somebody shows beside a product of their list: a file this shop keeps, or a film on YouTube. */
class BesideAProduct
{
    use FileManagerTrait, StorageTrait;

    public const PICTURE = 'picture';
    public const FILM = 'film';
    public const LINK = 'link';
    public const KINDS = [self::PICTURE, self::FILM, self::LINK];

    /** The columns of a line that say it, and the words of a change request. */
    public const COLUMNS = ['media_kind', 'media', 'media_disk'];

    private const NOTHING = ['media_kind' => null, 'media' => null, 'media_disk' => null];

    public function __construct(private readonly ProfileSettings $settings)
    {
    }

    /** @return list<string> what may be put there now, nothing while the shop did not switch it on */
    public function allowed(): array
    {
        return $this->settings->get('beside.on') ? $this->settings->get('beside.what') : [];
    }

    /**
     * What a line says after somebody wrote it: the new file or address, nothing where it was taken away, and what stood there where it was not spoken of.
     *
     * @param array<string, mixed> $line `beside` a file, `beside_link` an address, `without_beside` a wish for none
     * @param array<string, ?string> $now the columns as they stand
     * @return array{media_kind: ?string, media: ?string, media_disk: ?string}
     */
    public function written(array $line, array $now): array
    {
        $now = Arr::only($now, self::COLUMNS) + self::NOTHING;
        if (!empty($line['without_beside'])) {
            return self::NOTHING;
        }

        $file = $line['beside'] ?? null;
        if ($file instanceof UploadedFile) {
            $kind = self::kindOf($file);

            return in_array($kind, $this->allowed(), true) ? [
                'media_kind' => $kind,
                'media' => $kind === self::PICTURE ? $this->upload(dir: ProfileForm::FOLDER, format: 'webp', image: $file) : $this->fileUpload(dir: ProfileForm::FOLDER, format: (string) $file->guessExtension(), file: $file),
                'media_disk' => $this->storageDisk(),
            ] : $now;
        }

        $address = FilmOfAProduct::embedOf($line['beside_link'] ?? null);

        return $address !== null && in_array(self::LINK, $this->allowed(), true) ? ['media_kind' => self::LINK, 'media' => $address, 'media_disk' => null] : $now;
    }

    public static function kindOf(UploadedFile $file): string
    {
        return str_starts_with((string) $file->getMimeType(), 'video/') ? self::FILM : self::PICTURE;
    }

    /** @return array{kind: string, address: string}|null what is shown beside this product of a list, while the shop shows it */
    public function of(Product $product): ?array
    {
        $kind = $product->pivot?->media_kind;
        if (!in_array($kind, $this->allowed(), true)) {
            return null;
        }
        $address = $kind === self::LINK
            ? FilmOfAProduct::addressOf($product->pivot->media)
            : ($this->storageLink(rtrim(ProfileForm::FOLDER, '/'), $product->pivot->media, $product->pivot->media_disk ?? 'public')['path'] ?? null);

        return $address === null ? null : ['kind' => $kind, 'address' => $address];
    }

    /**
     * Deletes the files among these lines that no page and no open change names any more, once what was written is kept.
     *
     * @param iterable<array<string, mixed>> $lines
     */
    public function letGo(iterable $lines): void
    {
        $files = collect($lines)->whereIn('media_kind', [self::PICTURE, self::FILM])->pluck('media')->filter()->unique();
        if ($files->isEmpty()) {
            return;
        }
        DB::afterCommit(fn () => $files->reject(static fn (string $file): bool => DB::table('profile_collection_products')->where('media', $file)->exists()
            || ProfileChangeRequest::query()->where('state', '!=', ProfileChangeRequest::APPROVED)->where('content', 'like', '%' . $file . '%')->exists())
            ->each(fn (string $file) => $this->delete(filePath: ProfileForm::FOLDER . $file)));
    }
}
