{{-- A new link: what it opens is chosen, never typed. Pass $choices and $action. --}}
@php use App\Services\Profiles\ProfileSettingWords; @endphp
<details class="k-people__new" @if ($errors->has('opens')) open @endif>
    <summary><x-k.icon name="plus" :size="17" /> {{ translate('a_new_link') }}</summary>
    <form method="post" action="{{ $action }}" class="k-pane k-sheet">
        @csrf
        <x-k.part :title="translate('a_new_link')" :lead="translate('one_link_for_each_page_so_you_see_what_each_brings')">
            <x-k.line :label="translate('what_the_link_opens')" for="opens" kind="middle">
                <select class="form-select" id="opens" name="opens" required>
                    @foreach ($choices as $kind => $pages)
                        <optgroup label="{{ ProfileSettingWords::opens($kind) }}">@foreach ($pages as $choice => $name)<option value="{{ $choice }}" @selected(old('opens') === $choice)>{{ $name }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
            </x-k.line>
        </x-k.part>
        <div class="k-people__do"><button class="k-btn k-btn--primary">{{ translate('make_the_link') }}</button></div>
    </form>
</details>
