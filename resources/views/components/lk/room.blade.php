@props(['title', 'text' => null, 'back' => null, 'backTo' => null])
{{-- A room of the account: the list of rooms beside it, its name, what it holds. A phone has the way back to the account in place of the list; `back` and `backTo` (words, address) lead one step back from inside a room. --}}
<x-lk.area name="account" script />
<div {{ $attributes->class(['container', 'lk-room']) }}>
    <div class="row">
        @include('web-views.partials._profile-aside')
        <section class="col-lg-9 lk-room__in">
            @if ($backTo)
                <a class="lk-room__back" href="{{ $backTo }}"><x-lk.icon name="chevron-start" directional />{{ $back }}</a>
            @else
                @include('web-views.partials._account-back')
            @endif
            <x-lk.page-head :title="$title" :text="$text">{{ $end ?? '' }}</x-lk.page-head>
            {{ $slot }}
        </section>
    </div>
</div>
