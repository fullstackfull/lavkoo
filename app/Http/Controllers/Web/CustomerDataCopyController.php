<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Privacy\CopyOfACustomersData;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A signed-in customer asks for a copy of their own data and takes it from the page of their account. */
class CustomerDataCopyController extends Controller
{
    public function __construct(private readonly CopyOfACustomersData $copy)
    {
    }

    public function ask(): RedirectResponse
    {
        $this->copy->ask(customerId: (int) auth('customer')->id());

        return redirect()->to(route('user-account') . '#my-data');
    }

    public function download(): RedirectResponse|StreamedResponse
    {
        $written = $this->copy->read(customerId: (int) auth('customer')->id());
        if ($written === null) {
            Toastr::warning(translate('no_copy_of_your_data_is_ready'));

            return redirect()->to(route('user-account') . '#my-data');
        }

        return response()->streamDownload(static fn () => print $written, 'my-data.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store, private']);
    }
}
