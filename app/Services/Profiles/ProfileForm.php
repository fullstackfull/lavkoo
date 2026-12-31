<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Traits\FileManagerTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Takes what the panel sends about a profile apart into the acts of the writer. */
class ProfileForm
{
    use FileManagerTrait;

    public const FOLDER = 'profile/';

    public const PICTURES = ['avatar', 'cover'];

    /** What the page says to search engines, written by the administration alone. */
    public const SEARCH_PICTURE = 'search_picture';

    private const WORDS = ['name', 'headline', 'about', 'search_title', 'search_text'];

    public function __construct(private readonly ProfileWriter $writer, private readonly SocialNetworks $networks, private readonly ProfileFilled $filled)
    {
    }

    /** @return list<string> the languages of the shop, the first of which stands in the profile itself */
    public static function languages(): array
    {
        return array_values(webConfigList(name: 'pnc_language')) ?: [getDefaultLanguage()];
    }

    /** @param array<string, mixed> $sent */
    public function create(array $sent, ?int $by): PublicProfile
    {
        return DB::transaction(function () use ($sent, $by): PublicProfile {
            $shop = empty($sent['shop_id']) ? null : Shop::query()->findOrFail($sent['shop_id']);
            $profile = $this->writer->create(type: ProfileType::query()->findOrFail($sent['type_id']), values: $this->own($sent), shop: $shop, by: $by);
            $this->writer->translate($profile, $this->others($sent));

            return $profile;
        });
    }

    /** @param array<string, mixed> $sent */
    public function change(PublicProfile $profile, array $sent): void
    {
        DB::transaction(function () use ($profile, $sent): void {
            $this->writer->change($profile, $this->own($sent) + [
                'on_web' => (bool) ($sent['on_web'] ?? false),
                'on_app' => (bool) ($sent['on_app'] ?? false),
                'is_featured' => (bool) ($sent['is_featured'] ?? false),
                'sort' => (int) ($sent['sort'] ?? 0),
                'video_url' => $sent['video_url'] ?? null,
                'visible_from' => $sent['visible_from'] ?? null,
                'visible_until' => $sent['visible_until'] ?? null,
            ] + (isset($sent['networks']) ? ['networks' => $this->networks->written($sent['networks'], $profile->networks)] : []));
            $this->writer->translate($profile, $this->others($sent));
            if ((int) $sent['type_id'] !== $profile->type_id) {
                $this->writer->changeType($profile, ProfileType::query()->findOrFail($sent['type_id']));
            }
            $this->writer->setOtherTypes($profile, $sent['other_types'] ?? []);
            $this->writer->setVerified($profile, (bool) ($sent['is_verified'] ?? false));
        });
        $this->takePictures($profile, $sent);
        // Last, so that what was written is kept where the page is not whole enough to be shown.
        if ($sent['status'] === PublicProfile::ACTIVE && $profile->status !== PublicProfile::ACTIVE) {
            $this->filled->mustBeWhole($profile);
        }
        $this->writer->setStatus($profile, $sent['status']);
    }

    /** @param array<string, mixed> $sent */
    public function takePictures(PublicProfile $profile, array $sent): void
    {
        $new = [];
        foreach ([...self::PICTURES, self::SEARCH_PICTURE] as $place) {
            if (($sent[$place] ?? null) instanceof UploadedFile) {
                $new[$place] = $this->update(dir: self::FOLDER, oldImage: $profile->getAttribute($place), format: 'webp', image: $sent[$place]);
                $new[$place . '_storage_type'] = $this->storageDisk();
            } elseif (!empty($sent['without_' . $place]) && $profile->getAttribute($place)) {
                $this->delete(filePath: self::FOLDER . $profile->getAttribute($place));
                $new[$place] = null;
            }
        }
        if ($new !== []) {
            $this->writer->change($profile, $new);
        }
    }

    /**
     * Hangs pictures that are stored already. The ones they stand in for are deleted once the page names the new ones.
     *
     * @param array<string, array{name: string, disk: string}|null> $pictures place => picture, null for none
     */
    public function hang(PublicProfile $profile, array $pictures): void
    {
        $old = array_filter($profile->only(array_keys($pictures)));
        foreach ($pictures as $place => $picture) {
            $this->writer->change($profile, [$place => $picture['name'] ?? null] + ($picture ? [$place . '_storage_type' => $picture['disk']] : []));
        }
        DB::afterCommit(fn () => array_map(fn (string $file) => $this->delete(filePath: self::FOLDER . $file), $old));
    }

    /**
     * @param array<string, mixed> $sent
     * @return array<string, mixed>
     */
    private function own(array $sent): array
    {
        return Arr::only($sent, ['slug', 'gender']) + self::texts($sent['words'][self::languages()[0]] ?? [], self::WORDS);
    }

    /**
     * @param array<string, mixed> $sent
     * @return array<string, array<string, ?string>>
     */
    private function others(array $sent): array
    {
        return array_map(static fn (array $words): array => self::texts($words, self::WORDS), Arr::only($sent['words'] ?? [], array_slice(self::languages(), 1)));
    }

    /**
     * @param array<string, mixed> $words
     * @param list<string> $fields
     * @return array<string, ?string> plain text, null for nothing
     */
    public static function texts(array $words, array $fields = ['name', 'headline', 'about']): array
    {
        return array_map(static fn (mixed $word): ?string => trim(strip_tags((string) $word)) ?: null, Arr::only($words, $fields));
    }
}
