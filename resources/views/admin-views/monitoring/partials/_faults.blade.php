{{-- Said once at the head of the room: an instrument that could not answer leaves two dozen empty readings behind it, and two dozen copies of one fault read as two dozen faults. --}}
@foreach ($panel['collectors'] ?? [] as $fault)
    <x-mon.missing :state="$fault['state']" :title="strtr(translate('the_instrument_for_:part_did_not_answer'), [':part' => translate($fault['collector'])])" :note="$fault['note'] ?? null" :remedy="$fault['remedy'] ?? null" />
@endforeach
