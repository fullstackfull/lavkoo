<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileSettingRevision;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Writes the settings of the profiles: a draft first, a look at it, then in force, with every earlier state kept. */
class ProfileSheets
{
    /** Minutes a link to a draft opens it. */
    public const PREVIEW_MINUTES = 60;

    private const COMMISSION_SET = 'profile.commission_set';

    public function __construct(private readonly ProfileSettings $settings, private readonly AuditLogger $audit)
    {
    }

    public function find(string $scope, int $scopeId = 0, string $country = ''): ProfileSettingSheet
    {
        if (!in_array($scope, ProfileSettingRegistry::SCOPES, true) || ($scope === 'store') !== ($scopeId === 0) || ($country !== '' && $scope !== 'store')) {
            throw new InvalidArgumentException('No such sheet of the profiles: ' . ProfileSettings::address($scope, $scopeId, $country));
        }

        return ProfileSettingSheet::query()->firstOrNew(['scope' => $scope, 'scope_id' => $scopeId, 'storefront_country' => $country]);
    }

    /**
     * Keeps the values beside those in force. Nobody but a preview reads them.
     *
     * @param array<array-key, mixed> $values
     */
    public function keepDraft(ProfileSettingSheet $sheet, array $values, ?int $by = null, ?Carbon $publishAt = null): ProfileSettingSheet
    {
        $sheet->fill(['draft' => ProfileSettingRegistry::clean(values: $values, scope: $sheet->scope), 'publish_at' => $publishAt, 'updated_by' => $by])->save();

        return $sheet;
    }

    public function dropDraft(ProfileSettingSheet $sheet): void
    {
        $sheet->fill(['draft' => null, 'publish_at' => null])->save();
    }

    /** @param int $seenRevision the state this person had before them, so that nobody writes over what they never saw */
    public function publish(ProfileSettingSheet $sheet, int $seenRevision, ?int $by = null): ProfileSettingSheet
    {
        $published = DB::transaction(function () use ($sheet, $seenRevision, $by): ProfileSettingSheet {
            $held = ProfileSettingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
            if ($held->revision !== $seenRevision) {
                throw new SettingsChangedMeanwhileException();
            }

            return $held->draft === null ? $held : $this->putInForce(sheet: $held, values: $held->draft, by: $by, action: 'profile.settings_published');
        });
        $this->settings->forget();

        return $published;
    }

    /** Puts an earlier state in force again, as a new state, so that nothing of the history is lost. */
    public function goBackTo(ProfileSettingRevision $revision, ?int $by = null, bool $mayTurnSwitches = true): ProfileSettingSheet
    {
        $sheet = DB::transaction(function () use ($revision, $by, $mayTurnSwitches): ProfileSettingSheet {
            $sheet = ProfileSettingSheet::query()->lockForUpdate()->findOrFail($revision->sheet_id);

            return $this->putInForce(
                sheet: $sheet,
                values: $mayTurnSwitches ? $revision->values : ProfileSettingRegistry::withTheSwitchesOf(values: $revision->values, live: $sheet->live),
                by: $by,
                action: 'profile.settings_restored',
            );
        });
        $this->settings->forget();

        return $sheet;
    }

    /**
     * Puts the look a person chose for their own page in force. What the sheet says beside it stays, and so does a draft somebody is writing, with this look in it.
     *
     * @param array<string, mixed> $look
     */
    public function dress(PublicProfile $profile, array $look, ?int $by = null): void
    {
        DB::transaction(function () use ($profile, $look, $by): void {
            $sheet = $this->find(scope: 'profile', scopeId: $profile->id);
            $sheet->exists || $sheet->save();
            $sheet = ProfileSettingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
            [$draft, $plan] = [$sheet->draft, $sheet->publish_at];
            $this->putInForce(sheet: $sheet, values: self::inThisLook($sheet->live, $look), by: $by, action: 'profile.settings_published');
            if ($draft !== null) {
                $sheet->fill(['draft' => self::inThisLook($draft, $look), 'publish_at' => $plan])->save();
            }
        });
        $this->settings->forget();
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $look
     * @return array<string, mixed>
     */
    public static function inThisLook(array $values, array $look): array
    {
        return $look + array_filter($values, static fn (string $key): bool => !str_starts_with($key, 'look.'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Writes what people earn, beside everything else in force. A draft somebody is writing stays as it is.
     *
     * @param array<string, mixed> $values
     */
    public function setTheCommission(array $values, ?int $by = null): void
    {
        DB::transaction(function () use ($values, $by): void {
            $sheet = $this->find(scope: 'store');
            $sheet->exists || $sheet->save();
            $sheet = ProfileSettingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
            [$draft, $plan] = [$sheet->draft, $sheet->publish_at];
            $this->putInForce(sheet: $sheet, values: array_intersect_key($values, ProfileSettingRegistry::ofTheCommission()) + $sheet->live, by: $by, action: self::COMMISSION_SET);
            $draft === null || $sheet->fill(['draft' => $draft, 'publish_at' => $plan])->save();
        });
        $this->settings->forget();
    }

    /**
     * Puts these in force beside everything else the sheet says, and in a draft somebody is writing. A value of null gives its key back to the step above. What people
     * earn is not among them, whatever they say.
     *
     * @param array<string, mixed> $values
     */
    public function writeBeside(string $scope, int $scopeId, string $country, array $values, ?int $by, string $action): void
    {
        DB::transaction(function () use ($scope, $scopeId, $country, $values, $by, $action): void {
            $sheet = $this->find(scope: $scope, scopeId: $scopeId, country: $country);
            $sheet->exists || $sheet->save();
            $sheet = ProfileSettingSheet::query()->lockForUpdate()->findOrFail($sheet->id);
            [$draft, $plan] = [$sheet->draft, $sheet->publish_at];
            $this->putInForce(sheet: $sheet, values: $values + $sheet->live, by: $by, action: $action);
            $draft === null || $sheet->fill(['draft' => ProfileSettingRegistry::clean(values: $values + $draft, scope: $scope), 'publish_at' => $plan])->save();
        });
        $this->settings->forget();
    }

    /** @return Collection<int, ProfileSettingRevision> the newest first */
    public function history(ProfileSettingSheet $sheet, int $most = 30): Collection
    {
        return $sheet->revisions()->orderByDesc('revision')->limit($most)->get();
    }

    /** Publishes what was planned for a time that has come. */
    public function publishDue(): int
    {
        $due = ProfileSettingSheet::query()->whereNotNull('draft')->where('publish_at', '<=', now())->get();
        foreach ($due as $sheet) {
            $this->publish(sheet: $sheet, seenRevision: $sheet->revision, by: $sheet->updated_by);
        }

        return $due->count();
    }

    /** A link to look at a draft with: it names the sheet and the moment it closes, and no person. */
    public function previewToken(ProfileSettingSheet $sheet): string
    {
        return self::sign((string) $sheet->id);
    }

    /** The sheet a token opens, or null for one that is over, changed or made elsewhere. */
    public function openedBy(mixed $token): ?ProfileSettingSheet
    {
        $id = self::signed($token);

        return ctype_digit((string) $id) ? ProfileSettingSheet::query()->find((int) $id) : null;
    }

    /** What a link to something nobody else sees yet carries: its name, the moment it closes, and the seal of this shop. */
    public static function sign(string $name): string
    {
        $body = $name . '.' . now()->addMinutes(self::PREVIEW_MINUTES)->getTimestamp();

        return $body . '.' . self::signature($body);
    }

    public static function signed(mixed $token): ?string
    {
        if (!is_string($token) || preg_match('/^(r?\d{1,18})\.(\d{1,12})\.([0-9a-f]{64})$/D', $token, $part) !== 1) {
            return null;
        }

        return hash_equals(self::signature("$part[1].$part[2]"), $part[3]) && (int) $part[2] > now()->getTimestamp() ? $part[1] : null;
    }

    private static function signature(string $body): string
    {
        return hash_hmac('sha256', 'profile-settings-preview.' . $body, (string) config('app.key'));
    }

    /** @param array<string, mixed> $values */
    private function putInForce(ProfileSettingSheet $sheet, array $values, ?int $by, string $action): ProfileSettingSheet
    {
        $before = $sheet->live;
        $after = ProfileSettingRegistry::clean(values: $action === self::COMMISSION_SET ? $values : ProfileSettingRegistry::withTheCommissionOf(values: $values, live: $before ?? []), scope: $sheet->scope);

        $sheet->fill(['live' => $after, 'draft' => null, 'publish_at' => null, 'revision' => $sheet->revision + 1, 'updated_by' => $by])->save();
        $sheet->revisions()->create(['revision' => $sheet->revision, 'values' => $after, 'changed_by' => $by]);
        $this->audit->recordOrFail(
            action: $action,
            subject: $sheet,
            before: $before,
            after: $after,
            context: ['scope' => $sheet->scope, 'scope_id' => $sheet->scope_id, 'revision' => $sheet->revision],
            country: $sheet->storefront_country === '' ? null : StorefrontCountry::of($sheet->storefront_country),
        );

        return $sheet;
    }
}
