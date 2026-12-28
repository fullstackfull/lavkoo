{{-- The photographs of the customer at their full size. Expects $refund. --}}
<x-k.gallery id="imgViewModal" :name="translate('photographs_from_the_customer')"
             :pictures="array_map(static fn (mixed $photo): string => getStorageImages(path: $photo, type: 'backend-basic'), $refund->images_full_url)" />
