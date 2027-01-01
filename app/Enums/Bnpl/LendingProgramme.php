<?php

namespace App\Enums\Bnpl;

/**
 * The companies and programmes of Egypt that lend to a customer, by our own key, the same whichever gateway carries them (docs/payments/egypt.md). The
 * instalments of a bank on its own card are none of these.
 */
enum LendingProgramme: string
{
    case VALU = 'valu';
    case SOUHOOLA = 'souhoola';
    case FORSA = 'forsa';
    case AMAN = 'aman';
    case CONTACT = 'contact';
    case MOGO = 'mogo';
    case TRU = 'tru';
    case SYMPL = 'sympl';
    case SEVEN = 'seven';
    case KLIVVR = 'klivvr';
    case HALAN = 'halan';
    case PREMIUM = 'premium';
    case MYLO = 'mylo';
    case OCTO = 'octo';
    case MYFAWRY_TAQSEET = 'myfawry_taqseet';
    case ERADA = 'erada';

    /** The key of its name. */
    public function words(): string
    {
        return 'lending_programme_' . $this->value;
    }
}
