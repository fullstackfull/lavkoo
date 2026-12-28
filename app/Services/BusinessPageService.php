<?php

namespace App\Services;

use App\Traits\FileManagerTrait;
use Illuminate\Support\Str;

class BusinessPageService
{
    use FileManagerTrait;

    private const DEFAULT_PAGES = [
        'about-us',
        'terms-and-conditions',
        'privacy-policy',
        'refund-policy',
        'return-policy',
        'cancellation-policy',
        'shipping-policy',
    ];

    /** A page of the platform keeps its address whatever its title becomes; any other page takes the address of its title. */
    public function getPageSlug(string $title, ?string $currentSlug = null): string
    {
        return $this->keepsItsAddress(slug: $currentSlug) ? $currentSlug : Str::slug($title);
    }

    public function keepsItsAddress(?string $slug): bool
    {
        return in_array($slug, self::DEFAULT_PAGES, true);
    }

    public function getPageAddData(object|array $request): array
    {
        return [
            'title' => $request['title'],
            'slug' => $this->getPageSlug(title: $request['title']),
            'description' => $request['description'],
            'status' => $request['status'] ?? 0,
        ];
    }

    public function getPageUpdateData(object|array $request): array
    {
        if (in_array(Str::slug($request['title']), ['terms-and-conditions', 'about-us', 'privacy-policy'])) {
            $request->merge(['status' => 1]);
        }

        $slug = $this->getPageSlug(title: $request['title'], currentSlug: $request['slug']);

        $status = $request['status'] ?? 0;
        if (in_array($request['slug'], ['terms-and-conditions', 'about-us', 'privacy-policy'])) {
            $status = 1;
        }
        return [
            'title' => $request['title'],
            'slug' => $slug,
            'description' => $request['description'],
            'status' => $status,
        ];
    }

    public function getPageAttachmentAddData(object|array $request, object|array $page): array
    {
        $banner = $this->upload(dir: 'business-pages/', format: 'webp', image: $request['banner']);
        $storage = config('filesystems.disks.default') ?? 'public';
        return [
            'attachable_type' => 'App\Models\BusinessPage',
            'attachable_id' => $page->id,
            'file_type' => 'banner',
            'file_name' => $banner,
            'storage_disk' => $storage,
        ];
    }

}
