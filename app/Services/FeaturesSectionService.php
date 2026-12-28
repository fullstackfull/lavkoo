<?php

namespace App\Services;

use App\Traits\FileManagerTrait;

class FeaturesSectionService
{
    use FileManagerTrait;

    public function getBottomSectionData(object $request, object|null $featuresBottomSection = null): array
    {
        $bottomSectionData = [];
        if($featuresBottomSection) {
            $bottomSectionData = json_decode($featuresBottomSection['value']);
        }
        foreach($request['features_section_bottom']['title'] as $key => $value) {
            $iconArray = null;
            if (!empty($request['features_section_bottom_icon']) && isset($request['features_section_bottom_icon'][$key])) {
                $image = $this->upload(dir: 'banner/', format: 'webp', image: $request['features_section_bottom_icon'][$key]);
                $iconArray = [
                    'image_name' =>  $image,
                    'storage' => config('filesystems.disks.default') ?? 'public'
                ];
            }
            $bottomSectionData[] = [
                'title' => $request['features_section_bottom']['title'][$key],
                'subtitle' => $request['features_section_bottom']['subtitle'][$key],
                'icon' => $iconArray,
            ];
        }
        return $bottomSectionData;
    }

    public function getDeleteData(object $request, object|null $data): array
    {
        $newArray = [];
        $isFound = false;
        foreach (settingRowList($data) as $item) {
            if ($isFound || $request->title != ($item['title'] ?? null) || $request->subtitle != ($item['subtitle'] ?? null)) {
                $newArray[] = $item;
            } else {
                $isFound = true;
                $icon = $item['icon'] ?? null;
                $this->delete(filePath: "/banner/" . (is_array($icon) ? ($icon['image_name'] ?? '') : $icon));
            }
        }
        return $newArray;
    }

    /** What the shop came with is said in the language of the visitor; anything a person has written is said as it is. */
    public function saidOf(string $title): string
    {
        return preg_match('/^[a-z0-9]+(_[a-z0-9]+)+$/i', $title) ? translate($title) : $title;
    }

    /** The panel shows such a title in words; sent back unchanged it must go on speaking every language. */
    private function titleToKeep(string $kept, string $sent): string
    {
        return $sent === $this->saidOf(title: $kept) ? $kept : $sent;
    }

    public function getReliabilityUpdateData(object $request, object|null $data): array
    {
        $items = [];
        $storage = config('filesystems.disks.default', 'public');

        foreach (settingRowList($data) as $key => $itemData) {
            $index = $key + 1;

            $itemKey = 'item_' . $index;
            $titleKey = 'title_' . $index;
            $statusKey = 'status_' . $index;
            $imageKey = 'image_' . $index;

            $imageArray = null;

            if ($request->hasFile($imageKey) && $itemData['item'] == $request->input($itemKey)) {
                $imageArray = [
                    'image_name' => $this->update(
                        dir: 'company-reliability/',
                        oldImage: is_array($itemData['image']) ? $itemData['image']['image_name'] : $itemData['image'],
                        format: 'webp',
                        image: $request->file($imageKey)
                    ),
                    'storage' => $storage
                ];
            }

            if ($itemData['item'] == $request->input($itemKey)) {
                $updatedItem = [
                    'item' => $request->input($itemKey),
                    'title' => $this->titleToKeep(kept: $itemData['title'] ?? '', sent: $request->input($titleKey) ?? ''),
                    'image' => $imageArray ?? $itemData['image'],
                    'status' => $request->input($statusKey) ?? 0,
                ];
            } else {
                $updatedItem = [
                    'item' => $itemData['item'],
                    'title' => $itemData['title'],
                    'image' => $itemData['image'],
                    'status' => $itemData['status'] ?? 0,
                ];
            }

            $items[] = $updatedItem;
        }

        return $items;
    }

}
