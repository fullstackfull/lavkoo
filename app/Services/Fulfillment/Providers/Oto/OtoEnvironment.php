<?php

namespace App\Services\Fulfillment\Providers\Oto;

/** OTO's trial world and its real one. An account belongs to one of them for good, and neither ever answers for the other. */
enum OtoEnvironment: string
{
    case Test = 'test';
    case Live = 'live';

    public function baseUrl(): string
    {
        return rtrim((string) config('fulfillment.providers.oto.environments.' . $this->value), '/');
    }

    public function labelKey(): string
    {
        return 'oto_environment_' . $this->value;
    }
}
