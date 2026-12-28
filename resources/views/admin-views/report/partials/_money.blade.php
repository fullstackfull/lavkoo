{{-- Which of the currencies of this page is open: every figure, drawing and line of the page follows. --}}
@if ($money->isMany())
    <div class="k-segments k-money" data-k-segments data-k-money role="group" aria-label="{{ translate('currency') }}">
        @foreach ($money->codes() as $key => $code)
            <button type="button" value="{{ $key }}" aria-pressed="{{ $key === $money->opened ? 'true' : 'false' }}">{{ $code }}</button>
        @endforeach
    </div>
@endif
