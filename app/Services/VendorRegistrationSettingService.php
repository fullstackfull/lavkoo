<?php

namespace App\Services;

use App\Traits\FileManagerTrait;

class VendorRegistrationSettingService
{
    use FileManagerTrait;

    /**
     * The five parts of the page that invites shops, in the order they stand there, and whether a visitor sees each.
     *
     * @return array<string, bool>
     */
    public function partsOnThePage(): array
    {
        $isOn = static fn (string $setting): bool => (int) (((array) getWebConfig(name: $setting))['status'] ?? 0) === 1;

        return [
            'index' => true,
            'with-us' => $isOn('vendor_registration_sell_with_us'),
            'business-process' => $isOn('business_process_main_section'),
            'download-app' => $isOn('download_vendor_app'),
            'faq' => (int) getWebConfig(name: 'vendor_registration_faq_status') === 1,
        ];
    }

    public function getHeaderAndSellWithUsUpdateData(object $request, $image): array
    {
        return [
            'title' => $request['title'],
            'sub_title' => $request['sub_title'],
            'status' => $request['status'] ?? 0,
            'image' => $this->getImageDataProcess(request: $request, image: $image, requestImageName: 'image'),
        ];
    }

    public function getBusinessProcessUpdateData(object $request): array
    {
        return [
            'title' => $request['title'],
            'sub_title' => $request['sub_title'],
            'status' => $request['status'] ?? 0,
        ];
    }

    public function getBusinessProcessStepUpdateData(object $request, $businessProcessStep): array
    {
        $array = [];
        for ($index = 1; $index <= 3; $index++) {
            $image = (isset($businessProcessStep[$index - 1]) ? $businessProcessStep[$index - 1]?->image : null);
            $array[] = [
                'title' => $request['section_' . $index . '_title'],
                'description' => $request['section_' . $index . '_description'],
                'image' => $this->getImageDataProcess(request: $request, image: $image, requestImageName: 'section_' . $index . '_image'),
            ];
        }
        return $array;
    }

    /** Null while there is no picture: the page that invites shops draws an empty frame for anything else. */
    protected function getImageDataProcess($request, $image, $requestImageName): ?array
    {
        $storage = config('filesystems.disks.default') ?? 'public';

        if (is_string($image)) {
            $imageData = $image;
        } else {
            if (!is_array($image)) {
                $image = (array)$image;
            }
            $imageData = $image['image_name'] ?? '';
        }

        if ($imageData) {
            $imageName = $request->file($requestImageName) ? $this->update(dir: 'vendor-registration-setting/', oldImage: $imageData, format: 'webp', image: $request->file($requestImageName)) : $imageData;
            $storage = $request->file($requestImageName) ? $storage : ($image['storage'] ?? $storage);
        } else {
            $imageName = $request->file($requestImageName) ? $this->upload(dir: 'vendor-registration-setting/', format: 'webp', image: $request->file($requestImageName)) : null;
        }
        return empty($imageName) ? null : [
            'image_name' => $imageName,
            'storage' => $storage
        ];
    }

    public function getVendorRegistrationReasonData(object $request): array
    {
        return [
            'title' => $request['title'],
            'description' => $request['description'],
            'priority' => $request['priority'],
            'status' => $request->get('status', 0),
        ];
    }

    public function getDownloadVendorAppUpdateData(object $request, $data): array
    {
        $result = [
            'title' => $data['title'] ?? '',
            'sub_title' => $data['sub_title'] ?? '',
            'status' => $data['status'] ?? 0,
            'download_google_app' => $data['download_google_app'] ?? '',
            'download_google_app_status' => $data['download_google_app_status'] ?? 0,
            'download_apple_app' => $data['download_apple_app'] ?? '',
            'download_apple_app_status' => $data['download_apple_app_status'] ?? 0,
        ];
        if (isset($request['title']) || isset($request['sub_title'])) {
            $result['title'] = $request['title'];
            $result['sub_title'] = $request['sub_title'];
            $result['status'] = $request['status'] ?? 0;
        }

        if ($request['section_type'] === 'link_section' || isset($request['download_google_app']) || isset($request['download_apple_app'])) {
            $result['download_google_app'] = $request['download_google_app'] ?? '';
            $result['download_google_app_status'] = $request['download_google_app_status'] ?? 0;
            $result['download_apple_app'] = $request['download_apple_app'] ?? '';
            $result['download_apple_app_status'] = $request['download_apple_app_status'] ?? 0;
        }

        $result['image'] = $this->getImageDataProcess(request: $request, image: $data['image'] ?? null, requestImageName: 'image');

        return $result;
    }
}
