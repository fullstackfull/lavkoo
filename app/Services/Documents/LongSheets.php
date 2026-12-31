<?php

namespace App\Services\Documents;

use App\Jobs\WriteALongSheet;
use App\Models\Admin;
use App\Models\LongSheet;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Staff\StaffMarketScreens;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Session\Session;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\File;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The lists of the panels that are too long to be written while a person waits. The same address is opened once more behind the shop, in the session it
 * was asked in, so that a person gets the very list they would have got: their countries, their language and their rights as they stand at that moment.
 */
class LongSheets
{
    public const SETTING = 'long_sheets_status';

    /** A sheet of more lines than this is written behind the shop. */
    public const LINES = 1000;

    public const DAYS_KEPT = 3;

    private const FOLDER = 'long-sheets';

    /** What is left of what a sheet was asked with once it is written: the countries of the employee at that moment. */
    private const COUNTRIES = 'countries';

    private const MINUTES_OF_ONE_SHEET = 60;

    private const IS_WRITTEN_NOW = 'a_long_sheet_is_written';

    public function __construct(private readonly TablesOfTheShop $tables, private readonly StaffMarketScreens $screens)
    {
    }

    public function areWrittenLater(): bool
    {
        return (bool) getWebConfig(name: self::SETTING) && $this->tables->has('long_sheets');
    }

    /** Only a list a panel gives out by its address: an app saves whatever it is answered as if it were the file. */
    public function leavesForLater(Request $request, int $lines): bool
    {
        return $lines > self::LINES
            && $request->isMethod('GET')
            && $request->is('admin/*', 'vendor/*')
            && !$request->attributes->has(self::IS_WRITTEN_NOW)
            && $request->hasSession()
            && $this->areWrittenLater();
    }

    public function ask(Request $request, int $lines): Response
    {
        $panel = $request->is('admin/*') ? 'admin' : 'seller';
        $asked = [
            'panel' => $panel, 'user_id' => auth($panel)->id(), 'staff_id' => $panel === 'seller' ? $request->session()->get('seller_staff_id') : null,
            'address_hash' => hash('sha256', $request->fullUrl()),
        ];

        $sheet = LongSheet::where($asked)->whereIn('status', [LongSheet::WAITING, LongSheet::WRITING])->first();
        if ($sheet === null) {
            $sheet = LongSheet::create($asked + [
                'address' => $request->fullUrl(),
                'asked_with' => [
                    'session' => [auth($panel)->getName() => auth($panel)->id()] + Arr::except($request->session()->all(), ['_token', '_flash', '_previous', 'errors']),
                    'ip' => $request->ip(),
                ],
                'lines' => $lines,
                'status' => LongSheet::WAITING,
            ]);
            // Without a worker the clock of the shop writes it, for nobody is to wait for it here.
            config('queue.default') === 'sync' || WriteALongSheet::dispatch($sheet->id)->afterCommit();
        }

        $said = translate('this_list_is_long_and_is_being_prepared');
        $page = route($panel === 'admin' ? 'admin.long-sheets.index' : 'vendor.long-sheets.index');
        if ($request->expectsJson()) {
            return response()->json(['message' => $said, 'redirect' => $page], 202);
        }

        ToastMagic::success($said);

        return redirect()->to($page);
    }

    /** @return Builder<LongSheet> the sheets of the person who is signed in to this panel, and of nobody else */
    public function ofTheReader(string $panel): Builder
    {
        return LongSheet::query()->where(['panel' => $panel, 'user_id' => auth($panel)->id(), 'staff_id' => $panel === 'seller' ? session('seller_staff_id') : null]);
    }

    public function writeTheWaiting(): int
    {
        LongSheet::where('status', LongSheet::WRITING)->where('updated_at', '<', now()->subMinutes(self::MINUTES_OF_ONE_SHEET))
            ->update(['status' => LongSheet::FAILED, 'asked_with' => null]);

        $waiting = LongSheet::where('status', LongSheet::WAITING)->orderBy('id')->pluck('id');
        $waiting->each(fn (int $id) => $this->write(id: $id));

        return $waiting->count();
    }

    public function write(int $id): void
    {
        if (LongSheet::whereKey($id)->where('status', LongSheet::WAITING)->update(['status' => LongSheet::WRITING, 'updated_at' => now()]) === 0) {
            return;
        }

        $sheet = LongSheet::findOrFail($id);
        try {
            $writtenWith = $sheet->panel === 'admin' ? [self::COUNTRIES => $this->countriesOfItsAsker(sheet: $sheet)] : null;
            $file = $this->answerTo(sheet: $sheet);
            $path = self::FOLDER . '/' . $sheet->id . '-' . Str::random(40);
            $isKept = $file !== null && $this->disk()->putFileAs(self::FOLDER, new File($file['at']), basename($path)) !== false;
            $file === null || unlink($file['at']);
            $sheet->update($isKept
                ? ['status' => LongSheet::READY, 'name' => $file['name'], 'path' => $path, 'ready_at' => now(), 'asked_with' => $writtenWith]
                : ['status' => LongSheet::FAILED, 'asked_with' => null]);
        } catch (Throwable $fault) {
            $sheet->update(['status' => LongSheet::FAILED, 'asked_with' => null]);
            report($fault);
        }
    }

    /** Whether the employee who asked for this sheet works with the very countries it was written with. */
    public function isOfTheCountriesOfItsAsker(LongSheet $sheet): bool
    {
        return ($sheet->asked_with[self::COUNTRIES] ?? null) === $this->countriesOfItsAsker(sheet: $sheet);
    }

    /** @return list<string>|null null for an employee of every country */
    private function countriesOfItsAsker(LongSheet $sheet): ?array
    {
        return $this->screens->countriesBehindTheAddress(address: $sheet->address, admin: Admin::query()->find($sheet->user_id));
    }

    /** With the files whose days are over. */
    public function forgetOld(): int
    {
        $old = LongSheet::where('created_at', '<', now()->subDays(self::DAYS_KEPT))->get(['id', 'path']);
        $this->disk()->delete($old->pluck('path')->filter(static fn (?string $path): bool => $path !== null)->values()->all());
        LongSheet::whereKey($old->modelKeys())->delete();

        return $old->count();
    }

    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    /** @return array{at: string, name: string}|null the file the address answers with, or nothing where its asker may not have it any more */
    private function answerTo(LongSheet $sheet): ?array
    {
        $before = request();
        $sessions = config('session.driver');
        $this->keepSessionsIn(driver: 'array');

        try {
            $response = app(Kernel::class)->handle($this->askedAgain(sheet: $sheet, session: $this->sessionOf(sheet: $sheet)));

            return $response instanceof BinaryFileResponse && preg_match('/filename="?([^";]+)/i', (string) $response->headers->get('Content-Disposition'), $named) === 1
                ? ['at' => $response->getFile()->getPathname(), 'name' => $named[1]]
                : null;
        } finally {
            $this->keepSessionsIn(driver: $sessions);
            app()->instance('request', $before);
            app()->forgetScopedInstances();
        }
    }

    /** Whoever was signed in through the sessions kept before is signed in no longer. */
    private function keepSessionsIn(string $driver): void
    {
        config(['session.driver' => $driver]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        auth()->forgetGuards();
    }

    private function sessionOf(LongSheet $sheet): Session
    {
        $session = app('session')->driver();
        $session->start();
        $session->replace($sheet->asked_with['session'] ?? []);
        $session->save();

        return $session;
    }

    private function askedAgain(LongSheet $sheet, Session $session): Request
    {
        $encrypter = app('encrypter');
        $name = $session->getName();
        $request = Request::create(uri: $sheet->address, cookies: [
            $name => $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()) . $session->getId(), false),
        ], server: ['REMOTE_ADDR' => $sheet->asked_with['ip'] ?? '127.0.0.1']);
        $request->attributes->set(self::IS_WRITTEN_NOW, true);

        return $request;
    }
}
