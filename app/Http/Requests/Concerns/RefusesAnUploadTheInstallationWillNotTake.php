<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Http\UploadedFile;

/**
 * The questions a product form asks of a file a seller uploads, asked in one place so all four forms ask them the same way.
 *
 * There are four forms -- the admin/vendor add and edit screens and their seller-app twins under `API/v3` -- and between them they
 * checked uploads six different ways:
 *
 *   the size      three sites measured a fixed `10 * 1024 * 1024`, while `digital_file_ready` beside them asked
 *                 `getFileUploadMaxSize(type: 'file')`, which answers `min(the server's own upload limit, 50)` megabytes. On an
 *                 installation that allows less the fixed sites took a file the server then refused; on one that allows more they
 *                 refused at 10 MB what the field next to them accepted at 50, and told the seller "10MB", a limit nobody had set.
 *   the extension the web forms ask `getDisallowedExtensionsListArray()`, around forty names; the seller app's two forms carried a
 *                 literal six, so `payload.phtml`, `payload.phar`, `payload.aspx` and `payload.bat` were refused on one surface and
 *                 taken on the other. The seller app also compared in the sender's own case against a lower-case list, so
 *                 `payload.PHP` passed.
 *   the sentence  each form named a different set of extensions in the refusal, and the two that named six were refusing forty.
 *
 * The size is compared in kilobytes because that is the unit `getFileUploadMaxSize(unit: 'kb')` answers in, and the extension is
 * lower-cased because the list is lower case and a file name's case is the sender's to choose.
 */
trait RefusesAnUploadTheInstallationWillNotTake
{
    protected function theUploadIsOverTheInstallationsLimit(UploadedFile $file): bool
    {
        return $file->getSize() / 1024 > getFileUploadMaxSize(type: 'file', unit: 'kb');
    }

    protected function theLimitTheInstallationHas(): string
    {
        return translate('File_size_exceeds_the_maximum_limit_of_') . getFileUploadMaxSize(type: 'file') . '!';
    }

    protected function theUploadsExtensionIsRefused(UploadedFile $file): bool
    {
        return in_array(strtolower($file->getClientOriginalExtension()), getDisallowedExtensionsListArray(), strict: true);
    }

    protected function theExtensionsNoUploadMayCarry(): string
    {
        $named = array_map(fn (string $extension): string => '.' . $extension, getDisallowedExtensionsListArray());

        return translate('Files_with_extensions_like') . ' (' . implode(', ', $named) . ') ' . translate('are_not_supported') . '!';
    }
}
