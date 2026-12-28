{{-- A heading and the lines under it, written as large as a visitor reads them. --}}
<div class="k-invite__words">
    <label class="k-invite__title">
        <span>{{ $titleSaid ?? translate('title') }} <button type="button" class="k-help" data-k-tip="{{ $titleHelp }}" aria-label="{{ $titleHelp }}">?</button></span>
        <textarea class="form-control" name="{{ $titleField ?? 'title' }}" rows="1" dir="auto" maxlength="50" data-k-letters placeholder="{{ translate('enter_title') }}" data-required-msg="{{ $titleMissing }}" required>{{ old($titleField ?? 'title', $title) }}</textarea>
        <small class="k-num" data-k-letters-left></small>
    </label>
    @error($titleField ?? 'title')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
    <label class="k-invite__lines">
        <span>{{ translate('sub_title') }} <button type="button" class="k-help" data-k-tip="{{ $linesHelp }}" aria-label="{{ $linesHelp }}">?</button></span>
        <textarea class="form-control" name="{{ $linesField ?? 'sub_title' }}" rows="2" dir="auto" maxlength="{{ $linesMost }}" data-k-letters placeholder="{{ $linesAsked ?? translate('enter_sub_title') }}" data-required-msg="{{ $linesMissing }}" required>{{ old($linesField ?? 'sub_title', $lines) }}</textarea>
        <small class="k-num" data-k-letters-left></small>
    </label>
    @error($linesField ?? 'sub_title')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
</div>
