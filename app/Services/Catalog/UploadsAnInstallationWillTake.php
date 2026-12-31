<?php

namespace App\Services\Catalog;

use Illuminate\Http\UploadedFile;

/**
 * The questions every path that takes a seller's file asks of it, asked in one place so each path asks them the same way.
 *
 * There are three kinds of path. The panel's product add and edit forms are `FormRequest`s. The seller app's add and edit are the
 * inline `Validator::make` calls of `RestAPI/v3/seller/ProductController::add_new` and `::updateProduct` -- NOT the two
 * `Http/Requests/API/v3/Product{Add,Update}Request` classes, which this repository's own registers call dead code, imported by
 * that controller and never type-hinted. And a digital file may arrive at an endpoint of its own, `upload_digital_product`, on
 * both v2 and v3, which answers the stored name the add and edit paths then post back.
 *
 * Between them they asked the same three questions in six ways:
 *
 *   the size      three sites of the panel's forms measured a fixed `10 * 1024 * 1024`, while `digital_file_ready` beside them
 *                 asked `getFileUploadMaxSize(type: 'file')`, which answers `min(the server's own upload limit, 50)` megabytes. On
 *                 an installation that allows less the fixed sites took a file the server then refused; on one that allows more
 *                 they refused at 10 MB what the field next to them accepted at 50, and told the seller "10MB", a limit nobody
 *                 had set. The seller app's live paths asked the size NOTHING AT ALL: a grep for `getFileUploadMaxSize`, `getSize`
 *                 and `File_size_exceeds` over both seller controllers found none of them, so a preview file or a digital
 *                 variation file of any size was taken. And the one place that did ask, v3's digital upload endpoint, asked for
 *                 the IMAGE limit (`getFileUploadMaxSize(unit: 'kb')` defaults to `type: 'image'`, 20 MB) for a file whose own
 *                 limit is 50; v2's endpoint beside it asked nothing but the mime type.
 *   the extension every path asks `getDisallowedExtensionsListArray()`, around forty names, and the seller app's live paths
 *                 asked it correctly for both a file and a stored name -- in six hand-written ladders of the same eight lines.
 *   the sentence  each form named a different set of extensions in the refusal, and the two that named six were refusing forty.
 *
 * A path may hold either an `UploadedFile` or the NAME of a file uploaded earlier, and a sender may post neither. A name has no
 * size to measure and a value of any other shape has no extension to read, so only the extension question takes all three.
 *
 * Two sentences answer the extension question, and both stay: the panel names the forty extensions to a seller looking at a form,
 * and the seller app says only that the type is unsupported, or, on a demo installation, that a ZIP cannot be uploaded there.
 * Which sentence a seller should read is the owner's wording decision, not this change's. What this change does fix is where the
 * demo half of it is read from: the extension list itself grows by `config('app.mode')`, while the six ladders asked
 * the environment for APP_MODE, so on a demo installation with its config cached -- where `env()` answers null -- the ZIP was refused
 * and the seller was told instead that the type was unsupported. The sentence now comes from the source the refusal comes from.
 *
 * The size is compared in kilobytes because that is the unit `getFileUploadMaxSize(unit: 'kb')` answers in, and the extension is
 * lower-cased because the list is lower case and a file name's case is the sender's to choose.
 */
final class UploadsAnInstallationWillTake
{
    public function theUploadIsOverTheInstallationsLimit(UploadedFile $file): bool
    {
        return $file->getSize() / 1024 > getFileUploadMaxSize(type: 'file', unit: 'kb');
    }

    public function theLimitTheInstallationHas(): string
    {
        return translate('File_size_exceeds_the_maximum_limit_of_') . getFileUploadMaxSize(type: 'file') . '!';
    }

    public function theUploadsExtensionIsRefused(UploadedFile|string|null $file): bool
    {
        return $file !== null && in_array($this->theExtensionOf($file), getDisallowedExtensionsListArray(), strict: true);
    }

    public function theExtensionsNoUploadMayCarry(): string
    {
        $named = array_map(fn (string $extension): string => '.' . $extension, getDisallowedExtensionsListArray());

        return translate('Files_with_extensions_like') . ' (' . implode(', ', $named) . ') ' . translate('are_not_supported') . '!';
    }

    public function theRefusalForAnExtensionNoUploadMayCarry(): string
    {
        return config('app.mode') === 'demo'
            ? translate('Uploading_ZIP_files_is_currently_unavailable_in_demo_mode') . '!'
            : translate('The_uploaded_file_type_is_not_supported') . '!';
    }

    /** What a path holds is either the file or the name of one already stored; both carry the extension in the same place. */
    private function theExtensionOf(UploadedFile|string $file): string
    {
        return strtolower($file instanceof UploadedFile
            ? $file->getClientOriginalExtension()
            : pathinfo($file, PATHINFO_EXTENSION));
    }
}
