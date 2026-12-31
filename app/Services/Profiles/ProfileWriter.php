<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Models\Shop;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes public profiles, each act once and with its line in the trail. It never writes an account, a shop, a product or an order. */
class ProfileWriter
{
    /** What a person may write about a profile; the rest is decided by an act of its own. */
    private const TEXTS = ['name', 'headline', 'about', 'gender', 'avatar', 'avatar_storage_type', 'cover', 'cover_storage_type', 'video_url', 'networks', 'search_title', 'search_text', 'search_picture', 'search_picture_storage_type', 'on_web', 'on_app', 'is_featured', 'sort', 'visible_from', 'visible_until', 'brand_id'];

    public function __construct(private readonly ProfileAddresses $addresses, private readonly AuditLogger $audit)
    {
    }

    /** @param array<string, mixed> $values */
    public function create(ProfileType $type, array $values, ?Shop $shop = null, ?int $by = null): PublicProfile
    {
        return DB::transaction(function () use ($type, $values, $shop, $by): PublicProfile {
            $slug = $this->slugFor(wanted: $values['slug'] ?? null, called: (string) ($shop?->slug ?: ($values['name'] ?? '')));
            $profile = PublicProfile::query()->create(array_intersect_key($values, array_flip(self::TEXTS)) + [
                'uuid' => (string) Str::uuid(),
                'type_id' => $type->id,
                'seller_id' => $shop?->seller_id ?: null,
                'shop_id' => $shop?->id,
                'slug' => $slug,
                'status' => PublicProfile::DRAFT,
                'created_by' => $by,
            ]);
            $profile->addresses()->create(['slug' => $slug]);
            $this->record('created', $profile, null, ['type' => $type->key, 'slug' => $slug, 'shop_id' => $shop?->id]);

            return $profile;
        });
    }

    /** @param array<string, mixed> $values */
    public function change(PublicProfile $profile, array $values): PublicProfile
    {
        return DB::transaction(function () use ($profile, $values): PublicProfile {
            $profile->fill(array_intersect_key($values, array_flip(self::TEXTS)));
            if (isset($values['slug']) && $values['slug'] !== $profile->slug) {
                $profile->slug = $this->slugFor(wanted: $values['slug'], called: '', for: $profile);
            }

            return $this->save($profile, 'changed');
        });
    }

    /** @param array<string, array<string, ?string>> $words language => field => words, for the languages beside the first one */
    public function translate(PublicProfile $profile, array $words): void
    {
        DB::transaction(function () use ($profile, $words): void {
            $changed = $profile->writeTranslations($words);
            if ($changed !== []) {
                $this->record('words_changed', $profile, null, $changed);
            }
        });
    }

    /** Another name for the same person: abilities, account and money are elsewhere and are not touched. */
    public function changeType(PublicProfile $profile, ProfileType $type): PublicProfile
    {
        return DB::transaction(function () use ($profile, $type): PublicProfile {
            $profile->otherTypes()->detach($type->id);
            $profile->type()->associate($type);

            return $this->save($profile, 'type_changed');
        });
    }

    /** @param list<int> $typeIds */
    public function setOtherTypes(PublicProfile $profile, array $typeIds): void
    {
        DB::transaction(function () use ($profile, $typeIds): void {
            $before = $profile->otherTypes()->orderBy('profile_types.id')->pluck('profile_types.id')->all();
            $profile->otherTypes()->sync(array_diff(array_map(intval(...), $typeIds), [$profile->type_id]));
            $after = $profile->otherTypes()->orderBy('profile_types.id')->pluck('profile_types.id')->all();
            if ($before !== $after) {
                $this->record('types_changed', $profile, ['other_types' => $before], ['other_types' => $after]);
            }
        });
    }

    public function setStatus(PublicProfile $profile, string $status): PublicProfile
    {
        if (!in_array($status, PublicProfile::STATUSES, true)) {
            throw new ProfileRefusedException(translate('unsupported_status'));
        }

        return DB::transaction(function () use ($profile, $status): PublicProfile {
            $profile->status = $status;
            if ($status === PublicProfile::ACTIVE) {
                $profile->published_at ??= now();
            }

            return $this->save($profile, 'status_changed');
        });
    }

    /** Whose account looks after it. A profile of a shop belongs to its seller and is given to nobody. */
    public function giveTo(PublicProfile $profile, Seller $account): PublicProfile
    {
        if ($profile->shop_id !== null || ($profile->seller_id !== null && $profile->seller_id !== $account->id)) {
            throw new ProfileRefusedException(translate('this_page_belongs_to_somebody_already'));
        }

        return DB::transaction(function () use ($profile, $account): PublicProfile {
            $profile->seller_id = $account->id;

            return $this->save($profile, 'given_to_a_person');
        });
    }

    /** "Verified" is a decision of the shop, and nothing else gives it. */
    public function setVerified(PublicProfile $profile, bool $isVerified): PublicProfile
    {
        return DB::transaction(function () use ($profile, $isVerified): PublicProfile {
            $profile->is_verified = $isVerified;

            return $this->save($profile, 'verification_changed');
        });
    }

    private function slugFor(?string $wanted, string $called, ?PublicProfile $for = null): string
    {
        if ($wanted === null || $wanted === '') {
            return $this->addresses->suggest(from: $called, for: $for);
        }
        if (!$this->addresses->isFree(slug: $wanted, for: $for)) {
            throw new ProfileRefusedException(translate('this_address_is_taken_or_cannot_be_used'));
        }

        return $wanted;
    }

    private function save(PublicProfile $profile, string $act): PublicProfile
    {
        $after = $profile->getDirty();
        if ($after === []) {
            return $profile;
        }
        $before = array_intersect_key($profile->getRawOriginal(), $after);
        $profile->save();
        if (isset($after['slug'])) {
            $profile->addresses()->firstOrCreate(['slug' => $after['slug']]);
        }
        $this->record($act, $profile, $before, $after);

        return $profile;
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     */
    private function record(string $act, PublicProfile $profile, ?array $before, array $after): void
    {
        $this->audit->recordOrFail(action: 'profile.' . $act, subject: $profile, before: $before, after: $after);
    }
}
