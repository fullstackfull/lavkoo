<?php

namespace App\Services\Theme\Studio;

use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\PublishValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Undo and redo for a draft.
 *
 * A step is the draft as it stood before a change: its settings, its sections and their blocks, row for row. Going back puts exactly those rows back, under
 * the ids they had, so whatever pointed at a section still does. A run of changes to one thing within a few seconds -- a slider being dragged -- is one step.
 *
 * Only a draft has a history. Nothing here can reach a published version, and a step is forgotten a day after it was made.
 */
final class ThemeDraftHistory
{
    public const MOST_STEPS = 40;

    /** What a move changed: only the look and settings, or the sections as well. */
    public const SETTINGS = 'settings';

    public const SECTIONS = 'sections';

    private const KEPT_FOR_SECONDS = 86400;

    private const ONE_GESTURE_SECONDS = 4;

    private const PREFIX = 'theme_draft_history_';

    public function remember(ThemeVersion $version, string $subject): void
    {
        if ($version->status !== ThemeVersion::STATUS_DRAFT) {
            return;
        }

        $trail = $this->trailOf($version);
        $now = now()->getTimestamp();
        $continues = $trail['undo'] !== [] && $trail['subject'] === $subject && $now - $trail['at'] <= self::ONE_GESTURE_SECONDS;

        if (!$continues) {
            $trail['undo'][] = $this->keep($version, $this->capture($version));
        }

        $this->forgetSteps($version, $trail['redo']);
        $this->forgetSteps($version, array_slice($trail['undo'], 0, -self::MOST_STEPS));
        $this->write($version, ['undo' => array_slice($trail['undo'], -self::MOST_STEPS), 'redo' => [], 'subject' => $subject, 'at' => $now]);
    }

    public function undo(ThemeVersion $version): ?string
    {
        return $this->travel(version: $version, from: 'undo', to: 'redo');
    }

    public function redo(ThemeVersion $version): ?string
    {
        return $this->travel(version: $version, from: 'redo', to: 'undo');
    }

    /** @return array{undo: int, redo: int} */
    public function depth(ThemeVersion $version): array
    {
        $trail = $this->trailOf($version);

        return ['undo' => count($trail['undo']), 'redo' => count($trail['redo'])];
    }

    /** Goes to the nearest step that differs from the draft as it stands, so a change that was refused does not cost a click. */
    private function travel(ThemeVersion $version, string $from, string $to): ?string
    {
        if ($version->status !== ThemeVersion::STATUS_DRAFT) {
            return null;
        }

        $trail = $this->trailOf($version);
        $present = $this->capture($version);
        $target = null;

        while ($target === null && $trail[$from] !== []) {
            $step = array_pop($trail[$from]);
            $state = Cache::get(self::PREFIX . $version->id . '_' . $step);
            Cache::forget(self::PREFIX . $version->id . '_' . $step);
            $target = is_array($state) && $state !== $present ? $state : null;
        }

        if ($target !== null) {
            $this->restore($version, $target);
            $trail[$to][] = $this->keep($version, $present);
        }

        $this->write($version, ['subject' => null, 'at' => 0] + $trail);

        return match (true) {
            $target === null => null,
            $target['sections'] === $present['sections'] && $target['blocks'] === $present['blocks'] => self::SETTINGS,
            default => self::SECTIONS,
        };
    }

    /** @return array{settings: ?string, sections: array<int, array<string, mixed>>, blocks: array<int, array<string, mixed>>} */
    private function capture(ThemeVersion $version): array
    {
        $sections = $this->rowsOf(ThemeSection::class, 'theme_version_id', [$version->id]);

        return [
            'settings' => DB::table($version->getTable())->where('id', $version->id)->value('settings'),
            'sections' => $sections,
            'blocks' => $this->rowsOf(ThemeBlock::class, 'theme_section_id', array_column($sections, 'id')),
        ];
    }

    private function restore(ThemeVersion $version, array $state): void
    {
        DB::transaction(function () use ($version, $state): void {
            $draft = ThemeVersion::query()->draft()->lockForUpdate()->findOrFail($version->id);
            DB::table($draft->getTable())->where('id', $draft->id)->update(['settings' => $state['settings'], 'updated_at' => now()]);

            $present = $this->capture($draft);
            $this->drop(ThemeBlock::class, $present['blocks'], $state['blocks']);
            $this->drop(ThemeSection::class, $present['sections'], $state['sections']);
            $this->put(ThemeSection::class, $present['sections'], $state['sections']);
            $this->put(ThemeBlock::class, $present['blocks'], $state['blocks']);
        });

        $version->refresh();
        PublishValidator::forget($version->id);
    }

    /** @param class-string<Model> $model */
    private function drop(string $model, array $present, array $wanted): void
    {
        $gone = array_diff(array_column($present, 'id'), array_column($wanted, 'id'));

        DB::table((new $model)->getTable())->whereIn('id', $gone)->delete();
    }

    /** @param class-string<Model> $model */
    private function put(string $model, array $present, array $wanted): void
    {
        $table = (new $model)->getTable();
        $present = array_column($present, null, 'id');

        foreach ($wanted as $row) {
            if (!isset($present[$row['id']])) {
                DB::table($table)->insert($row);
            } elseif ($present[$row['id']] !== $row) {
                DB::table($table)->where('id', $row['id'])->update($row);
            }
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<int, array<string, mixed>>
     */
    private function rowsOf(string $model, string $column, array $ids): array
    {
        return DB::table((new $model)->getTable())->whereIn($column, $ids)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }

    private function keep(ThemeVersion $version, array $state): string
    {
        $step = bin2hex(random_bytes(8));
        Cache::put(self::PREFIX . $version->id . '_' . $step, $state, self::KEPT_FOR_SECONDS);

        return $step;
    }

    /** @param array<int, string> $steps */
    private function forgetSteps(ThemeVersion $version, array $steps): void
    {
        foreach ($steps as $step) {
            Cache::forget(self::PREFIX . $version->id . '_' . $step);
        }
    }

    /** @return array{undo: array<int, string>, redo: array<int, string>, subject: ?string, at: int} */
    private function trailOf(ThemeVersion $version): array
    {
        return Cache::get(self::PREFIX . $version->id) ?? ['undo' => [], 'redo' => [], 'subject' => null, 'at' => 0];
    }

    private function write(ThemeVersion $version, array $trail): void
    {
        Cache::put(self::PREFIX . $version->id, $trail, self::KEPT_FOR_SECONDS);
    }
}
