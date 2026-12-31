<?php

namespace App\Services\Advertising;

use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use Illuminate\Http\Request;

/** What the browser of a visitor carries of the houses the shop advertises with, read only of a visitor who may be measured. */
final class AdMarks
{
    /** Written by the scripts of these houses in the browser, so they come in plain text. */
    public const COOKIES = ['_fbp', '_fbc', '_ttp', '_ga'];

    private const LONGEST = 400;

    public function __construct(private readonly PrivacyGate $privacy, private readonly VisitorContext $visitor)
    {
    }

    /** @return array<string, string|null>|null null for a visitor who may not be measured, for an app, and for the staff and the machines */
    public function of(Request $request): ?array
    {
        if (!$request->hasSession() || !$this->privacy->allows($request)) {
            return null;
        }
        $this->visitor->resolve($request);
        if ($this->visitor->isInternal() || $this->visitor->isBot()) {
            return null;
        }

        $marks = ['ip' => $request->ip(), 'agent' => $request->userAgent()];
        foreach (self::COOKIES as $cookie) {
            $marks[$cookie] = is_string($request->cookie($cookie)) ? $request->cookie($cookie) : null;
        }

        return array_map(static fn (?string $mark): ?string => $mark === null ? null : mb_substr($mark, 0, self::LONGEST), $marks);
    }
}
