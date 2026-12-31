<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LongSheet;
use App\Services\Documents\LongSheets;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The long lists a person asked for, to be fetched once they are written. */
class LongSheetController extends Controller
{
    public function __construct(private readonly LongSheets $sheets)
    {
    }

    public function index(): View
    {
        return view('admin-views.long-sheets.index', ['sheets' => $this->sheets->ofTheReader(panel: 'admin')->latest('id')->get()]);
    }

    public function download(int $id): StreamedResponse
    {
        $sheet = $this->sheets->ofTheReader(panel: 'admin')->where('status', LongSheet::READY)->findOrFail($id);
        abort_unless($this->sheets->disk()->exists($sheet->path), 404);

        return $this->sheets->disk()->download($sheet->path, $sheet->name);
    }
}
