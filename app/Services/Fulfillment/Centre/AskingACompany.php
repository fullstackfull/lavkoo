<?php

namespace App\Services\Fulfillment\Centre;

use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Http\RedirectResponse;

/** One thing done with a company from a page: what came of it is said, and a refusal is said in its own words. */
final class AskingACompany
{
    /**
     * @param Closure(): string $work what is done; its answer is what the person reads
     * @param array<string, mixed> $typed what the form is filled with again where it was refused; never a password
     */
    public static function through(Closure $work, array $typed = []): RedirectResponse
    {
        try {
            SafeToast::success($work());
        } catch (NotDone|ProviderUnavailableException $refusal) {
            SafeToast::warning('', $refusal->getMessage());

            return back()->withInput($typed);
        }

        return back();
    }
}
