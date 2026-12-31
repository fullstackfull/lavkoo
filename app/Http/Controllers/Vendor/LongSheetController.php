<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\LongSheet;
use App\Services\Documents\LongSheets;
use App\Services\Marketplace\OpenDoors;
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
        return view('vendor-views.long-sheets.index', ['sheets' => $this->sheets->ofTheReader(panel: 'seller')->latest('id')->get()]);
    }

    public function download(OpenDoors $doors, int $id): StreamedResponse
    {
        $sheet = $this->sheets->ofTheReader(panel: 'seller')->where('status', LongSheet::READY)->findOrFail($id);
        // A person of the team may have lost the right to this list since they asked for it.
        abort_unless($doors->open(address: $sheet->address), 403);

        abort_unless($this->sheets->disk()->exists($sheet->path), 404);

        return $this->sheets->disk()->download($sheet->path, $sheet->name);
    }
}
