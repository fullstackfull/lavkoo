@use('App\Services\Catalog\FilmOfAProduct')
<x-k.dialog id="video-view-modal" class="imgViewModal" :title="translate('product_video')" size="wide">
    <div class="modal-body k-film">
        <iframe
            src="{{ FilmOfAProduct::addressOf($product['video_url'] ?? null) }}"
            title="{{ translate('product_video') }}"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
            referrerpolicy="strict-origin-when-cross-origin"
            loading="lazy"
            allowfullscreen
        ></iframe>
    </div>
</x-k.dialog>
