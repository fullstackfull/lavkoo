<?php

namespace App\Traits;

use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Catalog\Sheets\SheetOfProducts;
use App\Services\Catalog\Works\ProductWorks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** A sheet that was brought, on the page of whoever brought it: what it would do, the word to do it, how far it is, and the lines that were refused. */
trait CarriesASheetOfProducts
{
    /** The panel the page stands in: the first part of its addresses and of its views. */
    abstract protected function panel(): string;

    abstract protected function isTheirs(ProductWork $work): bool;

    public function show(ProductWork $work): View
    {
        $this->allow(work: $work);

        return view($this->panel() . '-views.product.sheet', [
            'work' => $work,
            'panel' => $this->panel(),
            'lines' => $work->lines()->orderByRaw("case state when 'refused' then 0 else 1 end")->orderBy('line')->paginate(50),
        ]);
    }

    public function begin(ProductWork $work, ProductWorks $works): RedirectResponse
    {
        $this->allow(work: $work);
        $works->begin(work: $work);

        return redirect()->route($this->panel() . '.products.sheet.show', $work);
    }

    public function goOn(ProductWork $work, ProductWorks $works): JsonResponse
    {
        $this->allow(work: $work);
        $work = $works->goOn(work: $work);

        return response()->json(['isOpen' => $work->isOpen(), 'percent' => $work->progress(), 'done' => $work->done, 'refused' => $work->refused]);
    }

    public function refused(ProductWork $work, SheetOfProducts $sheets): BinaryFileResponse
    {
        $this->allow(work: $work);
        abort_unless($work->lines()->where('state', ProductWorkLine::REFUSED)->exists(), 404);
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        $sheets->writeTheRefused(work: $work, path: $path);

        return response()->download($path, 'refused-' . $work->id . '.xlsx')->deleteFileAfterSend();
    }

    private function allow(ProductWork $work): void
    {
        abort_unless($work->kind === ProductWork::SHEET && $this->isTheirs(work: $work), 404);
    }
}
