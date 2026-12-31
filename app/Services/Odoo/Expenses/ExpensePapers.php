<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpensePaper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The bills, receipts and slips of the expenses. They are kept where the web server serves nothing from, they are read only by whoever may see the expense, and no
 * service outside this shop is ever given one to read.
 */
final readonly class ExpensePapers
{
    public const KINDS = ['bill', 'receipt', 'transfer', 'other'];
    public const LARGEST_KILOBYTES = 10240;

    /** By what the file is, not by what it is called. */
    public const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const FOLDER = 'private/expenses';

    public function __construct(private ExpenseLikeness $likeness, private ExpenseHistory $history, private ExpenseAccess $access)
    {
    }

    public function keep(ShopExpense $expense, UploadedFile $file, string $kind, ?Admin $admin): ShopExpensePaper
    {
        if ($admin !== null) {
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Enter, country: $expense->country);
        }
        $mime = (string) $file->getMimeType();
        $extension = self::TYPES[$mime] ?? throw new ExpenseRefusedException(reason: 'expense_paper_is_a_picture_or_pdf');
        $fingerprint = (string) hash_file('sha256', $file->getRealPath());
        $there = ShopExpensePaper::query()->where(['expense_id' => $expense->id, 'fingerprint' => $fingerprint])->first();
        if ($there !== null) {
            return $there;
        }

        $path = self::FOLDER . '/' . $expense->id . '/' . Str::uuid() . '.' . $extension;
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']);

        return DB::transaction(function () use ($expense, $file, $kind, $admin, $mime, $fingerprint, $path): ShopExpensePaper {
            $paper = ShopExpensePaper::query()->create([
                'expense_id' => $expense->id,
                'kind' => in_array($kind, self::KINDS, true) ? $kind : 'other',
                'path' => $path,
                'name' => Str::limit(basename((string) $file->getClientOriginalName()), 180, ''),
                'mime' => $mime,
                'size' => (int) $file->getSize(),
                'fingerprint' => $fingerprint,
                'added_by' => $admin?->id,
            ]);
            $this->likeness->look(expense: $expense);
            $this->history->tell(expense: $expense, what: 'paper_added', admin: $admin, facts: ['name' => $paper->name]);

            return $paper;
        });
    }

    public function read(ShopExpensePaper $paper): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($paper->path), 404);

        return $disk->response($paper->path, Str::ascii($paper->name) ?: 'paper', [
            'Content-Type' => $paper->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function contentsOf(ShopExpensePaper $paper): ?string
    {
        return Storage::disk('local')->get($paper->path);
    }
}
