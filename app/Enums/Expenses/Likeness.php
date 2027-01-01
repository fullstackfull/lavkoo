<?php

namespace App\Enums\Expenses;

/** Whether an expense may be a second record of one that stands. */
enum Likeness: string
{
    case None = 'none';
    /** It waits for a person: nothing that may be a second one is sent to approval. */
    case Possible = 'possible';
    /** A person looked and said that they are two. */
    case Cleared = 'cleared';
    /** It is one more paper of the same money, kept beside the one that counts. */
    case Evidence = 'evidence';
}
