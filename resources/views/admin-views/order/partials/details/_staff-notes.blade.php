{{-- What the staff tell each other about the order. The customer never sees it: it is on no invoice, no letter and no answer of the apps. Expects $order. --}}
@inject('notesOfTheStaff', 'App\Services\Orders\NotesOfTheStaff')
@use('App\Models\OrderStaffNote')
@if ($notesOfTheStaff->areKept())
    @php
        $said = [
            OrderStaffNote::NOTE => ['message', translate('note'), null],
            OrderStaffNote::CONFIRMED => ['phone', translate('confirmed_by_phone'), 'now'],
            OrderStaffNote::NO_ANSWER => ['phone', translate('the_customer_did_not_answer'), 'bad'],
        ];
        $notes = $notesOfTheStaff->of(orderId: $order['id']);
        $kindAsked = old('kind', OrderStaffNote::NOTE);
    @endphp
    <section class="k-order__story k-order__notes" id="staff-notes" aria-labelledby="k-notes-title">
        <h2 class="k-order__title" id="k-notes-title">{{ translate('notes_of_the_staff') }}</h2>
        <p class="k-note">{{ translate('only_the_staff_reads_this') }}</p>
        <form action="{{ route('admin.orders.staff-note') }}" method="post">
            @csrf
            <input type="hidden" name="order_id" value="{{ $order['id'] }}">
            <div class="k-segments k-segments--fields" role="radiogroup" data-k-segments aria-label="{{ translate('what_happened') }}">
                @foreach ($said as $kind => [$icon, $label])
                    <label><input class="visually-hidden" type="radio" name="kind" value="{{ $kind }}" @checked($kindAsked === $kind)>{{ $label }}</label>
                @endforeach
            </div>
            <x-k.field :label="translate('note')" for="staff-note" :error="$errors->first('note')">
                <textarea class="k-input" id="staff-note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
            </x-k.field>
            <x-k.button type="submit" variant="secondary" size="sm">{{ translate('add_the_note') }}</x-k.button>
        </form>
        @if ($notes->isNotEmpty())
            <x-k.story>
                @foreach ($notes as $note)
                    @php([$icon, $name, $state] = $said[$note->kind] ?? $said[OrderStaffNote::NOTE])
                    <x-k.moment :name="$name" :icon="$icon" :state="$state" :when="dateForItsReaders($note->created_at, 'j F Y, g:i A') . translate('list_comma') . $note->admin_name">
                        @if ($note->note)<q dir="auto">{{ $note->note }}</q>@endif
                    </x-k.moment>
                @endforeach
            </x-k.story>
        @endif
    </section>
@endif
