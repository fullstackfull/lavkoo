{{-- Which places take a layout and which can only lead to their own kind of page: said by the server, so that the form and the server agree. --}}
<script>
    window.bannerGridTypes = {!! json_encode(\App\Services\BannerService::GRID_TYPES) !!};
    window.bannerLeadsOnlyTo = {!! json_encode(\App\Services\BannerService::REQUIRED_RESOURCE_TYPES) !!};
</script>
<script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/promotion/banner.js') }}"></script>
