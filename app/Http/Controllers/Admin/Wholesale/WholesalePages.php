<?php

namespace App\Http\Controllers\Admin\Wholesale;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\Admin;
use App\Models\WholesaleRequest;
use App\Services\Wholesale\WholesaleSettings;
use App\Traits\SaysWhatWholesaleRefuses;
use Illuminate\Contracts\View\View;

/** What the pages of the wholesale prices share. They are there while the shop has it off as well, so that the groups are ready before anybody buys in them. */
abstract class WholesalePages extends Controller
{
    use SaysWhatWholesaleRefuses;

    public function __construct()
    {
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    /** @param array<string, mixed> $with */
    protected function page(string $name, array $with): View
    {
        $settings = app(WholesaleSettings::class);

        return view('admin-views.wholesale.' . $name, $with + [
            'isOn' => $settings->areOn(),
            'waiting' => WholesaleRequest::query()->where('status', WholesaleRequest::WAITING)->count(),
        ]);
    }

    protected function employee(): Admin
    {
        return auth('admin')->user();
    }
}
