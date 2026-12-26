{{-- Every shade of the product in a list: a window on a desktop, a sheet from below on a phone. Choosing one here is choosing it on the page. --}}
<dialog class="lk-choose" id="lk-shades" aria-labelledby="lk-shades-title">
    <form method="dialog" class="lk-choose__box">
        <header class="lk-choose__head">
            <h3 id="lk-shades-title">{{ translate('choose_your_shade') }} <small><bdi>{{ count($shades) }}</bdi></small></h3>
            <button type="submit" class="lk-choose__close" value="" formnovalidate aria-label="{{ translate('close') }}"><i class="fi fi-rr-cross-small" aria-hidden="true"></i></button>
        </header>
        <div class="lk-choose__list" role="radiogroup" aria-labelledby="lk-shades-title">
            @foreach ($shades as $shade)
                <label class="lk-choose__row">
                    <input class="show" type="radio" name="shade" value="{{ $shade['code'] }}">
                    <span class="lk-choose__picture" style="--shade: {{ $shade['code'] }}">
                        @if ($shade['picture'])
                            <img src="{{ $shade['picture'] }}" alt="" loading="lazy" width="64" height="64">
                        @endif
                        <i aria-hidden="true"></i>
                    </span>
                    <span class="lk-choose__words">
                        <b><span class="lk-choose__number"><bdi>{{ $loop->iteration }}</bdi></span> <bdi>{{ $shade['name'] ?: $shade['code'] }}</bdi></b>
                        <small data-there="{{ translate('available_now') }}" data-gone="{{ translate('out_of_stock') }}"></small>
                    </span>
                    <span class="lk-choose__price"><b></b><del></del></span>
                </label>
            @endforeach
        </div>
        <footer class="lk-choose__foot">
            <button type="submit" class="btn btn--primary" value="choose">{{ translate('choose_this_shade') }}</button>
        </footer>
    </form>
</dialog>
