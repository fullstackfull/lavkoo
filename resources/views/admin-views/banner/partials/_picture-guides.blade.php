{{-- What fits a banner is decided by the place it was given, so every place has its guide here and media-guide.js shows the one that is chosen.
     $phone: for the version of a phone. --}}
@inject('specifications', 'App\Services\Media\MediaSpecifications')
<div data-media-by="banner_type_select">
    @foreach (collect(array_keys(\App\Services\BannerService::PLACEMENT_TAGS))->groupBy(fn ($type) => $phone ? $specifications->forBannerType($type)->phone : $specifications->forBannerType($type)->key) as $purpose => $types)
        <x-media-guide :for="$purpose" :when="$types->all()" :hidden="!$loop->first" />
    @endforeach
</div>
