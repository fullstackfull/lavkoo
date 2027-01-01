<?php

namespace App\Services\Odoo\Matching;

use App\Models\Odoo\Matching\MatchingStep;
use Illuminate\Support\Collection;

/** Who did what, when and why. It is only ever added to. */
class Trail
{
    public const CASE = 'case';
    public const CLOSING = 'closing';
    public const SCOPE = 'scope';

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function add(int $scopeId, string $about, int $aboutId, string $what, ?int $by = null, ?string $note = null, ?array $before = null, ?array $after = null): void
    {
        MatchingStep::query()->create($this->step($scopeId, $about, $aboutId, $what, $by, $note, $before, $after));
    }

    /** The same thing seen again says nothing new. @param array<string, mixed>|null $after */
    public function addOnce(string $once, int $scopeId, string $about, int $aboutId, string $what, ?array $after = null): void
    {
        MatchingStep::query()->insertOrIgnore([
            ...$this->step($scopeId, $about, $aboutId, $what, null, null, null, null), 'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR), 'once' => hash('sha256', $once), 'created_at' => now(),
        ]);
    }

    /** The last of it first. @return Collection<int, MatchingStep> */
    public function of(string $about, int $aboutId, int $most = 60): Collection
    {
        return MatchingStep::query()->where(['about' => $about, 'about_id' => $aboutId])->with('person')->latest('id')->limit($most)->get();
    }

    /** @return array<string, mixed> */
    private function step(int $scopeId, string $about, int $aboutId, string $what, ?int $by, ?string $note, ?array $before, ?array $after): array
    {
        return ['odoo_scope_id' => $scopeId, 'about' => $about, 'about_id' => $aboutId, 'what' => $what, 'by_admin' => $by, 'note' => $note, 'before' => $before, 'after' => $after];
    }
}
