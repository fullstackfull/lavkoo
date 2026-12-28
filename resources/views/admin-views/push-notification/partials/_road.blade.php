@php
    use App\Services\Notification\RoadOfMessages;

    $chapters = app(RoadOfMessages::class)->of(userType: $userType, messages: $platformMessages);
@endphp
{{-- The messages as the road of an order: every stop has its message, one stands open at a time, and the parcel lies where you are.
     $stop is the view that writes the fields of one stop: the platform's own text, or that of one market. --}}
<div class="k-route" data-k-route="{{ $userType }}"
     data-k-unwritten="{{ translate('no_text_of_its_own_yet') }}" data-k-untold="{{ translate('not_written_in_this_language_yet') }}"
     data-k-follows="{{ translate('follows_the_text_of_all_markets') }}" data-k-braces="{{ translate('braces_nobody_fills') }}">
    <i class="k-route__parcel" aria-hidden="true"><x-k.scene name="parcel" :height="40" /></i>
    @foreach ($chapters as $chapter => $told)
        <section class="k-route__chapter k-route__chapter--{{ $chapter }}">
            <header class="k-route__head"><h2>{{ $told['name'] }}</h2><p>{{ $told['lead'] }}</p></header>
            <ol class="k-route__stops">
                @foreach ($told['stops'] as $one)
                    @include($stop, ['one' => $one, 'value' => $one['message'], 'isFirst' => $loop->parent->first && $loop->first])
                @endforeach
            </ol>
        </section>
    @endforeach
</div>
