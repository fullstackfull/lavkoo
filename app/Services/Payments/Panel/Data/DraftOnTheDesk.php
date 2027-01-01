<?php

namespace App\Services\Payments\Panel\Data;

/** The settings as the signed-in employee is working on them, beside the ones in force. */
final readonly class DraftOnTheDesk
{
    /** @param list<SettingChange> $changes what publishing would change, by the version it was begun on */
    public function __construct(
        public SettingsContent $content,
        public SettingsContent $base,
        public PublishedSettings $inForce,
        public int $basedOn,
        public bool $isBegun,
        public array $changes,
    ) {
    }

    /** Somebody published since this draft was begun. */
    public function isOvertaken(): bool
    {
        return $this->isBegun && $this->basedOn !== $this->inForce->version;
    }

    /** What a person has looked at, so that what is published is that and not what another window has put in the draft since. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->basedOn . json_encode($this->content->toArray(), JSON_THROW_ON_ERROR));
    }
}
