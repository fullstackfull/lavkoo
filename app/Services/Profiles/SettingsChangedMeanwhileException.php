<?php

namespace App\Services\Profiles;

use RuntimeException;

/** Somebody else published these settings after this person opened them. */
class SettingsChangedMeanwhileException extends RuntimeException
{
}
