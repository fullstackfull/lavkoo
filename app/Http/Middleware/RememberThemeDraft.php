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
    private const SAVED_WHILE_TYPING = ['saveLook', 'updateSection', 'updateBlock', 'updateDeliveryRules'];

    public function __construct(private readonly ThemeDraftHistory $history)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $version = $request->isMethod('post') ? self::versionBeingChanged($request) : null;

        $trail = $version === null ? null : $this->history->remember(version: $version, gesture: $this->gestureOf($request));
        $response = $next($request);

        match (true) {
            $trail === null => null,
            $response->isClientError(), $response->isServerError() => $this->history->takeBack(version: $version, before: $trail),
            default => $this->history->settle(version: $version, before: $trail),
        };

        return $response;
    }

    /** Typing and dragging send many saves of one thing; adding, moving and deleting are each done once. */
    private function gestureOf(Request $request): ?string
    {
        $action = $request->route()->getActionMethod();

        return in_array($action, self::SAVED_WHILE_TYPING, true)
            ? implode(':', [$action, $request->integer('block_id'), $request->integer('section_id'), (string) $request->string('part')])
            : null;
    }

    public static function versionBeingChanged(Request $request): ?ThemeVersion
    {
        if ($request->filled('block_id')) {
            return ThemeBlock::query()->find($request->integer('block_id'))?->section?->version;
        }

        return $request->filled('section_id')
            ? ThemeSection::query()->find($request->integer('section_id'))?->version
            : ThemeVersion::query()->find($request->integer('version_id'));
    }
}
