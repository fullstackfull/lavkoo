{{-- The people and shops called by the words of a search. While the profiles are off, or nobody is called so, nothing stands here. Expects $__words. --}}
@php
    $__found = app(\App\Services\Profiles\ProfileDirectory::class)->called(words: $__words);
    $look = ['card' => 'minimal', 'shape' => 'round', 'ground' => 'none', 'align' => 'start', 'scale' => 1];
@endphp
@if ($__found->isNotEmpty())
    <x-lk.area name="people" />
    <section class="lk-people__found">
        <h2>{{ translate('people_and_shops') }}</h2>
        <div>@foreach ($__found as $card)@include('web-views.profiles._card')@endforeach</div>
    </section>
@endif
