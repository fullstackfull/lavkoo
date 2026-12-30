<?php

namespace App\Services\Security;

use App\Utils\RequestArea;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** One line in the log for each source a page would have been refused, once a day: the place and the host alone, and nothing of the visitor or the address they stood on. */
final class PageSourceReports
{
    public const LONGEST_REPORT = 8192;

    private const LINES_A_DAY = 100;

    public function note(string $body): void
    {
        $report = strlen($body) <= self::LONGEST_REPORT ? json_decode($body, associative: true) : null;
        $report = is_array($report) ? $report['csp-report'] ?? null : null;
        if (!is_array($report)) {
            return;
        }

        $rule = $this->word(explode(' ', $this->text($report['effective-directive'] ?? $report['violated-directive'] ?? ''))[0]);
        $source = $this->sourceOf(blocked: $this->text($report['blocked-uri'] ?? ''));
        if ($rule === '' || $source === '') {
            return;
        }

        $root = explode('/', ltrim((string) parse_url($this->text($report['document-uri'] ?? ''), PHP_URL_PATH), '/'))[0];
        $line = ['rule' => $rule, 'source' => $source, 'page' => in_array($root, RequestArea::PANEL_ROOTS, true) ? 'panel' : 'shop'];
        $day = 'page_sources:' . now()->toDateString();

        if ($this->hasRoom(day: $day) && Cache::add($day . ':' . md5(implode('|', $line)), true, now()->addDay())) {
            Cache::increment($day);
            Log::warning('page_sources.would_be_refused', $line);
        }
    }

    private function hasRoom(string $day): bool
    {
        Cache::add($day, 0, now()->addDay());

        return (int) Cache::get($day) < self::LINES_A_DAY;
    }

    /** The host of an address, or the bare word a browser writes for a source that has none (`inline`, `eval`, `data`). What an extension of the browser loads is not the shop's. */
    private function sourceOf(string $blocked): string
    {
        $scheme = strtolower((string) parse_url($blocked, PHP_URL_SCHEME));
        if (str_contains($scheme, 'extension')) {
            return '';
        }

        return $this->word((string) (parse_url($blocked, PHP_URL_HOST) ?: ($scheme !== '' ? $scheme : $blocked)));
    }

    private function word(string $text): string
    {
        return preg_match('/^[a-z0-9.-]{1,120}$/i', $text) === 1 ? strtolower($text) : '';
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
