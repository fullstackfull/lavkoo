<?php

namespace App\Services\Fulfillment\Centre;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Http\RedirectResponse;

/** One thing done with a company from a page: what came of it is said, and a refusal is said in its own words. */
final class AskingACompany
{
    /** @param Closure(): string $work what is done; its answer is what the person reads */
    public static function through(Closure $work): RedirectResponse
    {
        try {
            SafeToast::success($work());
        } catch (EntrustedRefusal|DirectRefusal|ProviderUnavailableException $refusal) {
            SafeToast::warning('', $refusal->getMessage());
        }

        return back();
    }
}
