<?php

namespace App\Services\Profiles\Carry;

use App\Models\Profile\ProfileSettingFile;
use App\Services\AuditLogger;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\SettingsChangedMeanwhileException;
use Illuminate\Support\Facades\DB;

/** A file of settings on its way into this shop: kept and shown first, written when somebody agrees, and taken back as one. */
class BringSettingsIn
{
    public function __construct(private readonly SettingsFile $file, private readonly SettingsOfThisShop $shop, private readonly CarriedAgreements $agreements, private readonly ProfileSettings $settings, private readonly AuditLogger $audit)
    {
    }

    public function isOn(): bool
    {
        return $this->settings->get('carry.on');
    }

    /** @throws ProfileRefusedException */
    public function keep(string $file, string $called, ?int $by): ProfileSettingFile
    {
        return ProfileSettingFile::query()->create(['called' => mb_substr($called, 0, 120), 'content' => $this->file->read($file), 'brought_by' => $by]);
    }

    /** @return list<array{place: string, key: string, from: mixed, to: mixed, is_switch: bool}> what would be otherwise here */
    public function changes(ProfileSettingFile $file): array
    {
        $here = $this->shop->read();
        $changes = [];
        foreach ($file->content['holds'] as $place => $values) {
            foreach ($values as $key => $to) {
                $from = $here[$place][$key] ?? null;
                $from === $to || $changes[] = ['place' => $place, 'key' => $key, 'from' => $from, 'to' => $to, 'is_switch' => self::isSwitch($place, $key)];
            }
        }

        return $changes;
    }

    /** What somebody saw before they agreed, so that nothing is written they did not see. */
    public static function seal(array $changes): string
    {
        return hash('sha256', json_encode($changes, JSON_THROW_ON_ERROR));
    }

    /**
     * @return int how many agreements a second person is now asked for
     *
     * @throws SettingsChangedMeanwhileException
     */
    public function agree(ProfileSettingFile $file, string $seen, bool $withSwitches, bool $withAgreements, int $by): int
    {
        $asked = DB::transaction(function () use ($file, $seen, $withSwitches, $withAgreements, $by): int {
            $file = ProfileSettingFile::query()->lockForUpdate()->findOrFail($file->id);
            $changes = $this->changes($file);
            if (!$file->isWaiting() || !hash_equals(self::seal($changes), $seen)) {
                throw new SettingsChangedMeanwhileException();
            }

            $before = $after = [];
            foreach ($changes as $change) {
                if ($withSwitches || !$change['is_switch']) {
                    $before[$change['place']][$change['key']] = $change['from'];
                    $after[$change['place']][$change['key']] = $change['to'];
                }
            }
            $this->shop->write(values: $after, action: 'profile.settings_brought_in', by: $by);
            $file->update(['before' => $before, 'after' => $after, 'agreed_at' => now(), 'agreed_by' => $by]);
            $this->audit->recordOrFail(action: 'profile.settings_file_agreed', subject: $file, before: $before, after: $after, context: ['with_switches' => $withSwitches, 'with_agreements' => $withAgreements]);

            return $withAgreements ? $this->agreements->ask($file->content['agreements'], $by) : 0;
        });
        $this->settings->forget();

        return $asked;
    }

    /**
     * Puts back what the file changed. What somebody changed after it stays as they left it.
     *
     * @return int how many of them stay
     */
    public function takeBack(ProfileSettingFile $file, int $by): int
    {
        $stay = DB::transaction(function () use ($file, $by): int {
            $file = ProfileSettingFile::query()->lockForUpdate()->findOrFail($file->id);
            if (!$file->isInForce()) {
                throw new SettingsChangedMeanwhileException();
            }
            $here = $this->shop->read();
            [$back, $stay] = [[], 0];
            foreach ($file->after as $place => $values) {
                foreach ($values as $key => $value) {
                    ($here[$place][$key] ?? null) === $value ? $back[$place][$key] = $file->before[$place][$key] : $stay++;
                }
            }
            $this->shop->write(values: $back, action: 'profile.settings_taken_back', by: $by);
            $file->update(['taken_back_at' => now(), 'taken_back_by' => $by]);
            $this->audit->recordOrFail(action: 'profile.settings_file_taken_back', subject: $file, before: $file->after, after: $back);

            return $stay;
        });
        $this->settings->forget();

        return $stay;
    }

    private static function isSwitch(string $place, string $key): bool
    {
        if ($place !== 'store') {
            return false;
        }
        $rule = ProfileSettingRegistry::of($key);

        return $rule['type'] === 'toggle' && in_array($rule['group'], ProfileSettingRegistry::SWITCHES, true);
    }
}
