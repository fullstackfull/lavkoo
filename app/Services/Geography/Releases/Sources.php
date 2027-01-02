<?php

namespace App\Services\Geography\Releases;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/** Where a thing in the directory comes from, and on what terms it may be used. */
#[Scoped]
final class Sources
{
    public const SHOP = 'shop';

    /** @var array<string, int> */
    private array $numbers = [];

    /** @param array<string, mixed>|null $terms what a package or a person says of a source that is not in the configuration */
    public function number(string $code, ?array $terms = null): int
    {
        if (isset($this->numbers[$code])) {
            return $this->numbers[$code];
        }

        $known = config("geography.sources.{$code}") ?? $terms;
        if ($known !== null) {
            DB::table('geo_sources')->updateOrInsert(['code' => $code], [
                'name' => mb_substr((string) ($known['name'] ?? $code), 0, 160),
                'url' => $this->text($known, 'url', 255),
                'licence' => $this->text($known, 'licence', 80),
                'licence_url' => $this->text($known, 'licence_url', 255),
                'attribution' => $this->text($known, 'attribution', 500),
                'terms_note' => $this->text($known, 'terms_note', 1000),
                'may_be_passed_on' => (bool) ($known['may_be_passed_on'] ?? false),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('geo_sources')->insertOrIgnore(['code' => $code, 'name' => $code, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $this->numbers[$code] = (int) DB::table('geo_sources')->where('code', $code)->value('id');
    }

    /** @param array<string, mixed> $known */
    private function text(array $known, string $what, int $length): ?string
    {
        return is_string($known[$what] ?? null) && $known[$what] !== '' ? mb_substr($known[$what], 0, $length) : null;
    }
}
