<?php

namespace App\Services\Profiles;

/** Whether this shop shows public profiles at all. Everything asks here, and while the answer is no nothing else of the profiles is read. */
class ProfileSystem
{
    public function __construct(private readonly ProfileSettings $settings)
    {
    }

    /** @param 'web'|'app' $surface */
    public function isShownOn(string $surface): bool
    {
        return $this->settings->get('system.on') && $this->settings->get('system.' . $surface);
    }
}
