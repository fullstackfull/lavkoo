<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Wholesale\WholesaleDoor;
use App\Services\Wholesale\WholesaleRefusedException;
use App\Services\Wholesale\WholesaleSettings;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A business asks for the wholesale prices from its account, and reads how it stands. */
class WholesaleController extends Controller
{
    public function __construct(private readonly WholesaleSettings $settings, private readonly WholesaleDoor $door)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        abort_unless($this->settings->areOn(), Response::HTTP_NOT_FOUND);

        return parent::callAction($method, $parameters);
    }

    public function show(): View
    {
        return view(VIEW_FILE_NAMES['account_wholesale'], ['stands' => $this->door->stands(customerId: (int) auth('customer')->id())]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $said = $request->validate(WholesaleDoor::rules());
        try {
            $this->door->ask(customerId: (int) auth('customer')->id(), said: $said);
            Toastr::success(translate('your_request_was_sent_read_the_answer_here'));
        } catch (WholesaleRefusedException $refused) {
            Toastr::error($refused->getMessage());
        }

        return redirect()->route('user-wholesale');
    }
}
