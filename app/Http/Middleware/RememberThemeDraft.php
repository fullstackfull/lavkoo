<?php

namespace App\Http\Middleware;

use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Studio\ThemeDraftHistory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps the draft as it stands before a change to it, so the change can be undone. It decides nothing: the action behind it still says who may do what. */
class RememberThemeDraft
{
    public function __construct(private readonly ThemeDraftHistory $history)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $version = $request->isMethod('post') ? $this->versionBeingChanged($request) : null;

        if ($version !== null) {
            $subject = [$request->route()->getActionMethod(), $request->integer('block_id'), $request->integer('section_id'), (string) $request->string('part')];
            $this->history->remember(version: $version, subject: implode(':', $subject));
        }

        return $next($request);
    }

    private function versionBeingChanged(Request $request): ?ThemeVersion
    {
        if ($request->filled('block_id')) {
            return ThemeBlock::query()->find($request->integer('block_id'))?->section?->version;
        }

        return $request->filled('section_id')
            ? ThemeSection::query()->find($request->integer('section_id'))?->version
            : ThemeVersion::query()->find($request->integer('version_id'));
    }
}
