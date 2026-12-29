@props(['from', 'by' => 'whatsapp'])      {{-- by: whatsapp | sms --}}
{{-- A message as it arrives on the phone of a customer: who it is from over the talk, and the bubble in the slot. --}}
<div {{ $attributes->merge(['class' => 'k-phone k-texted is-' . $by]) }}>
    <div class="k-phone__screen">
        <header class="k-texted__from"><x-k.avatar :name="$from" /><b><bdi>{{ $from }}</bdi></b></header>
        <div class="k-texted__talk">{{ $slot }}</div>
    </div>
</div>
