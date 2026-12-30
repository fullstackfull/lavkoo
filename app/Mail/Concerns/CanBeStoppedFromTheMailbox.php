<?php

namespace App\Mail\Concerns;

use Illuminate\Mail\Mailables\Headers;

/**
 * Tells the mail program where a marketing letter is stopped, so that its own "unsubscribe" button does it with one press (RFC 8058): the program posts to the
 * signed address the link in the letter opens. A letter without that link says nothing.
 *
 * @property string|null $unsubscribeUrl
 */
trait CanBeStoppedFromTheMailbox
{
    public function headers(): Headers
    {
        return new Headers(text: $this->unsubscribeUrl === null ? [] : [
            'List-Unsubscribe' => "<{$this->unsubscribeUrl}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
