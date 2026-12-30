<?php

namespace App\Services;

use App\Models\Color;
use App\Services\Seo\RulesForSearchEngines;
use App\Traits\FileManagerTrait;

class SeoMetaInfoService
{
    use FileManagerTrait;

    public function __construct(private readonly Color $color)
    {
    }

    public function getModelSEOData(object $request, object|null $seoMetaInfo = null, string $type = '', int $modelId = null, ?string $action = null): array
    {
        if ($seoMetaInfo) {
            if ($request->file('meta_image')) {
                $metaImage = $this->update(dir: 'seo-meta-info/', oldImage: $seoMetaInfo['image'], format: 'png', image: $request['meta_image']);
            } elseif (!$request->file('meta_image') && $request->file('image') && $action == 'add') {
                $metaImage = $this->upload(dir: 'seo-meta-info/', format: 'webp', image: $request['image']);
            } else {
                $metaImage = $seoMetaInfo?->image ?? $seoMetaInfo['image'];
            }
        } else {
            if ($request->file('meta_image')) {
                $metaImage = $this->upload(dir: 'seo-meta-info/', format: 'webp', image: $request['meta_image']);
            } elseif (!$request->file('meta_image') && $request->file('image') && $action == 'add') {
                $metaImage = $this->upload(dir: 'seo-meta-info/', format: 'webp', image: $request['image']);
            }
        }
        return [
            "seoable_type" => $type,
            "seoable_id" => $modelId,
            "title" => $request->has('meta_title') ? $request['meta_title'] : $seoMetaInfo?->title,
            "description" => $request->has('meta_description') ? $request['meta_description'] : $seoMetaInfo?->description,
            ...RulesForSearchEngines::sentIn(request: $request, kept: $seoMetaInfo),
            "image" => $metaImage ?? ($seoMetaInfo ? $seoMetaInfo['image'] : null),
            "created_at" => now(),
            "updated_at" => now(),
        ];
    }
}
