<?php

namespace App\Services\DirectSupply;

use App\Models\OperationalCostInvoice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The file a supplier's bill came in, kept where no address of the shop reaches it and handed out by the page of the bill alone. */
class PaperOfABill
{
    private const PLACE = 'supplier-bills';

    /** @return array{file_path: string, file_hash: string, file_name: string} */
    public function keep(UploadedFile $file): array
    {
        $name = bin2hex(random_bytes(16)) . '.' . strtolower($file->extension() ?: 'bin');

        return [
            'file_path' => $file->storeAs(self::PLACE, $name, 'local'),
            'file_hash' => hash_file('sha256', $file->getRealPath()),
            'file_name' => mb_substr(basename($file->getClientOriginalName()), 0, 200),
        ];
    }

    public function throwAway(?string $path): void
    {
        if ($path !== null && str_starts_with($path, self::PLACE . '/')) {
            Storage::disk('local')->delete($path);
        }
    }

    public function handOut(OperationalCostInvoice $invoice, ?string $name): StreamedResponse
    {
        abort_unless($invoice->file_path !== null && str_starts_with($invoice->file_path, self::PLACE . '/') && Storage::disk('local')->exists($invoice->file_path), 404);

        return Storage::disk('local')->download($invoice->file_path, preg_replace('/[^\pL\pN._ -]+/u', '_', $name ?: basename($invoice->file_path)));
    }
}
