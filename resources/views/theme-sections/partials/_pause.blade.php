{{-- Stops what goes on by itself in the section it stands in, and lets it go on again. It is seen where the look asks for it. --}}
<button type="button" class="lk-pause {{ $place ?? '' }}" data-lk-pause data-stop="{{ translate('stop_the_movement') }}" data-go-on="{{ translate('let_it_move_again') }}" aria-label="{{ translate('stop_the_movement') }}"></button>
