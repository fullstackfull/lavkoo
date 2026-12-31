<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Http\Controllers\Controller;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\CreditSheet;
use App\Services\Profiles\Credit\ProfileCoupons;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What one person of the shop shares, and what came of it. While the shop has it off none of these addresses is there. */
class ProfileLinkController extends Controller
{
    private const LAST_ORDERS = 20;

    public function __construct(private readonly ProfileLinks $links, private readonly ProfileCoupons $coupons, private readonly CreditFigures $figures, private readonly StaffCountryScope $countries)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        abort_unless($this->links->areOn(), 404);

        return parent::callAction($method, $parameters);
    }

    public function show(PublicProfile $profile, ProfileCard $cards): View
    {
        $days = CreditFigures::period(requestString('days'));

        return view('admin-views.profiles.links', [
            'profile' => $profile->load(['shop', 'translations', 'links', 'coupons.coupon']),
            'card' => $cards->of(profile: $profile),
            'days' => $days,
            'figures' => $this->figures->of($profile, $days, $this->countriesOfTheReader()),
            'orders' => $this->figures->last($profile, $days, self::LAST_ORDERS, $this->countriesOfTheReader()),
            'choices' => $this->links->choicesOf($profile),
            'canBeMade' => $this->links->canBeMade(),
            'free' => $this->coupons->free(),
        ]);
    }

    public function make(Request $request, PublicProfile $profile): RedirectResponse
    {
        $sent = $request->validate(['opens' => ['required', 'string', 'max:40']]);

        return $this->done(fn () => $this->links->make($profile, $sent['opens'], auth('admin')->id()), translate('the_link_is_ready'));
    }

    public function turn(Request $request, PublicProfile $profile, int $link): RedirectResponse
    {
        return $this->done(fn () => $this->links->turn($profile->links()->findOrFail($link), $request->boolean('is_active')), translate('saved'));
    }

    public function giveCoupon(Request $request, PublicProfile $profile): RedirectResponse
    {
        $sent = $request->validate(['coupon_id' => ['required', 'integer']]);

        return $this->done(fn () => $this->coupons->give($profile, (int) $sent['coupon_id'], auth('admin')->id()), translate('orders_with_this_coupon_count_for_them_from_now_on'));
    }

    public function takeCoupon(PublicProfile $profile, int $given): RedirectResponse
    {
        return $this->done(fn () => $this->coupons->take($profile->coupons()->findOrFail($given), $profile), translate('this_coupon_counts_for_nobody_now'));
    }

    public function export(PublicProfile $profile, CsvDownload $download, CreditSheet $sheet, AuditLogger $audit): StreamedResponse
    {
        $days = CreditFigures::period(requestString('days'));
        $audit->record(action: 'profile.orders_exported', subject: $profile, context: ['days' => $days]);

        return $download->stream("orders-of-$profile->slug-$days-days.csv", $sheet->headings(), $download->limited($sheet->rows($profile, $days, $this->countriesOfTheReader()), translate('the_file_stops_here_choose_a_shorter_time')));
    }

    /** @return list<string>|null */
    private function countriesOfTheReader(): ?array
    {
        return $this->countries->enabled() ? $this->countries->countriesOf(auth('admin')->user()) : null;
    }

    private function done(Closure $act, string $said): RedirectResponse
    {
        try {
            $act();
            ToastMagic::success($said);
        } catch (ProfileRefusedException $refused) {
            ToastMagic::error($refused->getMessage());
        }

        return back();
    }
}
