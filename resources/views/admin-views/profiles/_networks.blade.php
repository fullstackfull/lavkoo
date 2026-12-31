{{-- The accounts of somebody on social networks, one field for each network the shop shows. Pass $networks (network => address). --}}
@php use App\Services\Profiles\SocialNetworks; @endphp
@foreach (app(SocialNetworks::class)->allowed() as $network)
    <x-k.line :label="SocialNetworks::called($network)" :for="'network-' . $network" :hint="$loop->first ? translate('write_the_address_or_the_name_there') : null">
        <div class="k-people__network"><x-k.icon :name="$network" :size="20" /><input @class(['form-control', 'is-invalid' => $errors->has("networks.$network")]) type="text" inputmode="url" id="network-{{ $network }}" name="networks[{{ $network }}]" maxlength="300" dir="ltr" autocomplete="off" autocapitalize="none" spellcheck="false" value="{{ old("networks.$network", $networks[$network] ?? '') }}"></div>
    </x-k.line>
@endforeach
