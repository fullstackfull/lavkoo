<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Models\DirectFile;
use App\Services\Fulfillment\Centre\AskingACompany;
use App\Services\Fulfillment\Centre\FileInPassing;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;
use App\Services\Fulfillment\Providers\Mylerz\MylerzDesk;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Mylerz has no link to anybody, so a person carries its files: the parcels that wait go out in one, and waybills and steps come back in others. */
class FilesByHandController extends WhoShipsController
{
    /** What comes back here. What it settled is read on the page of the statements, like every other company's. */
    public const KINDS = [DirectFileDesk::WAYBILLS, DirectFileDesk::STEPS];

    private const MOST_KILOBYTES = 5120;
    private const A_PAGE = 50;
    private const FILES = 12;

    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly MylerzDesk $desk)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => DirectSchema::ready() ? $next($request) : self::waitsFor('2027_09_13_100000_create_the_parcels_of_direct_carriers'));
    }

    public function show(string $carrier, int $account): View
    {
        $standing = $this->byHand($carrier, $account);
        $mine = MylerzAccount::numbered($account);

        return view('admin-views.fulfillment.who-ships.files', $this->page->head($standing) + [
            'waiting' => $this->desk->waiting($mine)->count(),
            'inHand' => $this->desk->inHand($mine)->count(),
            'isOpen' => $mine->writesAFileForReview(),
            'files' => $this->filesOf($account)->whereIn('kind', self::KINDS)->latest('id')->limit(self::FILES)->get(),
        ]);
    }

    /** The one file with names, telephones and addresses in it: written for this answer alone and kept nowhere. A parcel is in one file only, so a lost one is asked for by its name. */
    public function waiting(Request $request, string $carrier, int $account): Response|RedirectResponse
    {
        $this->byHand($carrier, $account);
        $kind = $request->validate(['as' => ['required', 'in:xlsx,csv'], 'lost' => ['nullable', 'boolean']])['as'];
        $many = 0;
        try {
            $file = FileInPassing::written($kind, function (string $path) use ($account, $request, &$many): void {
                $many = $this->desk->write(account: MylerzAccount::numbered($account), path: $path, isLost: $request->boolean('lost'));
            });
        } catch (DirectRefusal $refusal) {
            SafeToast::warning('', $refusal->getMessage());

            return back();
        }
        if ($many === 0) {
            SafeToast::warning('', translate('no_parcel_may_go_into_a_file_now'));

            return back();
        }

        return self::handed($file, 'parcels-' . now()->format('Y-m-d-Hi') . '.' . $kind);
    }

    public function empty(string $carrier, int $account, string $kind, DirectFileDesk $files): Response
    {
        $this->byHand($carrier, $account);

        return self::handed(FileInPassing::written('xlsx', static fn (string $path) => $files->template($kind, $path)), $kind . '.xlsx');
    }

    public function look(Request $request, string $carrier, int $account, string $kind): RedirectResponse
    {
        $this->byHand($carrier, $account);
        $sheet = $request->validate([$kind => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:' . self::MOST_KILOBYTES]])[$kind];
        try {
            $file = FileInPassing::brought($sheet, fn (string $path): DirectFile => $this->desk->look(MylerzAccount::numbered($account), $kind, $path, $sheet->getClientOriginalName(), $this->by()));
        } catch (DirectRefusal $refusal) {
            SafeToast::warning('', $refusal->getMessage());

            return back();
        }

        return redirect()->route('admin.fulfillment-providers.who-ships.files.file', [$carrier, $account, $file->id]);
    }

    public function file(string $carrier, int $account, int $file): View
    {
        $standing = $this->byHand($carrier, $account);
        $brought = $this->filesOf($account)->whereIn('kind', self::KINDS)->findOrFail($file);

        return view('admin-views.fulfillment.who-ships.file', $this->page->head($standing) + [
            'file' => $brought,
            'rows' => $brought->rows()->orderBy('line')->paginate(self::A_PAGE),
            'counts' => $brought->rows()->selectRaw('verdict, count(*) as many')->groupBy('verdict')->pluck('many', 'verdict'),
        ]);
    }

    public function take(string $carrier, int $account, int $file): RedirectResponse
    {
        $this->byHand($carrier, $account);
        $brought = $this->filesOf($account)->whereIn('kind', self::KINDS)->findOrFail($file);

        return AskingACompany::through(fn (): string => translate('rows_taken') . ': ' . number_format($this->desk->take(MylerzAccount::numbered($account), $brought, $this->by())));
    }

    private function byHand(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless($carrier === MylerzAccount::CODE, 404);

        return $this->standingOf($carrier, $account);
    }

    private function filesOf(int $account): Builder
    {
        return DirectFile::query()->where('provider', MylerzAccount::CODE)->where('account_id', $account);
    }

    private static function handed(string $content, string $name): Response
    {
        return response($content, 200, [
            'Content-Type' => str_ends_with($name, '.csv') ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $name . '"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
