<?php

namespace App\Exceptions;

use DomainException;

/**
 * A company's gateway account that may not be written the way it was asked for. It always means that nothing was written.
 *
 * The message is for the person at the server's prompt, in English; what is shown is what the panel prints, already in the language of the
 * person who reads it. The credentials an account lacks go with it by name, never by value.
 */
class GatewayAccountRefusedException extends DomainException
{
    /** @param list<string> $missingCredentials */
    public function __construct(string $message, public readonly string $shown, public readonly array $missingCredentials = [])
    {
        parent::__construct($message);
    }
}
