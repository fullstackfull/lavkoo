<?php

namespace App\Http\Controllers\Vendor\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\OpenDoors;
use App\Services\Marketplace\SellerAgreement;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SellerAgreementController extends Controller
{
    public function __construct(private readonly SellerAgreement $agreement, private readonly OpenDoors $doors)
    {
    }

    public function show(): View|RedirectResponse
    {
        $page = $this->agreement->page();
        if ($page === null) {
            return redirect()->route('vendor.dashboard.index');
        }

        return view('vendor-views.marketplace.agreement', ['page' => $page, 'version' => $this->agreement->version(), 'waits' => $this->agreement->waitsFor((int) auth('seller')->id()) !== null && !$this->doors->isStaff()]);
    }

    public function agree(Request $request): RedirectResponse
    {
        abort_if($this->doors->isStaff(), 403);
        if (!$this->agreement->agree(sellerId: (int) auth('seller')->id(), source: 'panel', shown: $request->string('version')->toString())) {
            ToastMagic::error(translate('the_words_changed_again_meanwhile_read_them_once_more'));

            return redirect()->route('vendor.agreement.show');
        }

        return redirect()->intended(route('vendor.dashboard.index'));
    }
}
