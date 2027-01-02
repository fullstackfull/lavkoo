<?php

namespace App\Mail;

use App\Models\LowShelf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** The goods of the house that are running low, to whoever orders them again. */
class LowShelvesMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param Collection<int, LowShelf> $shelves the ones shown, the emptiest first
     * @param int $expiring how many batches of the house expire soon or have expired
     * @param int $toOrder how many goods the shop suggests to order from the suppliers
     */
    public function __construct(public Collection $shelves, public int $count, public bool $isTheMorning, public int $expiring = 0, public int $toOrder = 0)
    {
    }

    public function build(): self
    {
        return $this->subject(translate($this->isTheMorning ? 'what_is_running_low_today' : 'these_products_have_just_run_low'))
            ->view('email-templates.low-shelves');
    }
}
