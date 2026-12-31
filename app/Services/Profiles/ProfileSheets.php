<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileSettingRevision;
use App\Models\Profile\ProfileSettingSheet;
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
    public function goBackTo(ProfileSettingRevision $revision, ?int $by = null): ProfileSettingSheet
    {
        $sheet = DB::transaction(fn (): ProfileSettingSheet => $this->putInForce(
            sheet: ProfileSettingSheet::query()->lockForUpdate()->findOrFail($revision->sheet_id),
            values: $revision->values,
            by: $by,
            action: 'profile.settings_restored',
        ));
        $this->settings->forget();

        return $sheet;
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
        $body = $sheet->id . '.' . now()->addMinutes(self::PREVIEW_MINUTES)->getTimestamp();

        return $body . '.' . $this->signature($body);
    }

    /** The sheet a token opens, or null for one that is over, changed or made elsewhere. */
    public function openedBy(mixed $token): ?ProfileSettingSheet
    {
        if (!is_string($token) || preg_match('/^(\d{1,18})\.(\d{1,12})\.([0-9a-f]{64})$/D', $token, $part) !== 1) {
            return null;
        }
        if (!hash_equals($this->signature("$part[1].$part[2]"), $part[3]) || (int) $part[2] <= now()->getTimestamp()) {
            return null;
        }

        return ProfileSettingSheet::query()->find((int) $part[1]);
    }

    private function signature(string $body): string
    {
        return hash_hmac('sha256', 'profile-settings-preview.' . $body, (string) config('app.key'));
    }

    /** @param array<string, mixed> $values */
    private function putInForce(ProfileSettingSheet $sheet, array $values, ?int $by, string $action): ProfileSettingSheet
    {
        $before = $sheet->live;
        $after = ProfileSettingRegistry::clean(values: $values, scope: $sheet->scope);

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
