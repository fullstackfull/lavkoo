<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\OdooDomain;
use App\Models\Product;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\Step;
use App\Services\Odoo\Trade\TellsInSteps;
use App\Services\Odoo\Trade\TradeDoor;
use App\Traits\FileManagerTrait;
use Generator;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

/**
 * The chief picture of an article, both ways. Behind a setting of its own, for every look at it is a whole file.
 *
 * Odoo scales what it is given, so the two files are never equal: what is kept is which file stood on each side when they were last the same picture.
 */
final class Pictures
{
    use FileManagerTrait;
    use TellsInSteps;

    private const FOLDER = 'product/thumbnail/';

    private const NONE = 'def.png';

    private const MOST_BYTES = 8 * 1024 * 1024;

    private const KINDS = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

    public function __construct(private readonly TradeDoor $door)
    {
    }

    /** @return Generator<int, OdooWrite> */
    public function tell(OdooScope $scope, Product $product, RemoteRef $template): Generator
    {
        $file = $this->fileOf($product);
        $agreed = $this->agreed(scope: $scope, product: $product);
        if ($file === null || ($agreed['picture_here'] ?? null) === $file || !$this->isOn($scope) || !$this->door->tells(scope: $scope, domain: OdooDomain::Catalogue, field: 'product.picture')) {
            return;
        }
        $there = $this->read(scope: $scope, template: $template);
        $merged = FieldMerge::into(
            here: ['picture' => $there === null ? null : sha1($there)], there: ['picture' => $file], agreed: ['picture' => $agreed['picture_there'] ?? null],
            decides: $this->door->decides(scope: $scope, domain: OdooDomain::Catalogue, group: 'product', offers: 'shop', remote: $template),
        );
        $bytes = $merged->take === [] ? null : Storage::disk($product->thumbnail_storage_type ?: 'public')->get(self::FOLDER . $file);
        if ($bytes === null || strlen($bytes) > self::MOST_BYTES) {
            return;
        }
        // Under a name of its own: what is written of a record that is tied is kept with the link, and a picture is no value to keep there.
        $done = yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.picture_product', of: new LocalRef(type: 'product_picture', id: (string) $product->id), on: $template, values: ['image_1920' => base64_encode($bytes)]));
        if ($done !== null) {
            $this->remember(scope: $scope, product: $product, template: $template, there: $this->read(scope: $scope, template: $template));
        }
    }

    /** Takes the picture of Odoo where only that one changed. True when the product has another picture now. */
    public function hear(OdooScope $scope, Product $product, RemoteRef $template): bool
    {
        if (!$this->isOn($scope) || !$this->door->hears(scope: $scope, domain: OdooDomain::Catalogue, field: 'product.picture')) {
            return false;
        }
        $there = $this->read(scope: $scope, template: $template);
        $agreed = $this->agreed(scope: $scope, product: $product);
        if ($there === null || ($agreed['picture_there'] ?? null) === sha1($there)) {
            return false;
        }
        $file = $this->fileOf($product);
        $isOursToKeep = $file !== null && ($agreed['picture_here'] ?? null) !== $file
            && $this->door->policy->decidesOn(scope: $scope, domain: OdooDomain::Catalogue, field: 'product.picture') !== 'odoo';
        $kind = $isOursToKeep || strlen($there) > self::MOST_BYTES ? null : (self::KINDS[(int) (@getimagesizefromstring($there)[2] ?? 0)] ?? null);
        if ($kind === null) {
            return false;
        }
        $path = tempnam(sys_get_temp_dir(), 'odoo');
        file_put_contents($path, $there);
        try {
            $product->thumbnail = $this->fileUpload(dir: self::FOLDER, format: $kind, file: new File($path));
            $product->thumbnail_storage_type = $this->storageDisk();
            $product->save();
        } finally {
            unlink($path);
        }
        $this->remember(scope: $scope, product: $product, template: $template, there: $there);

        return true;
    }

    private function isOn(OdooScope $scope): bool
    {
        return $this->door->isOn(scope: $scope, domain: OdooDomain::Catalogue, setting: 'pictures');
    }

    private function fileOf(Product $product): ?string
    {
        $file = trim((string) $product->getRawOriginal('thumbnail'));

        return $file === '' || $file === self::NONE ? null : $file;
    }

    private function read(OdooScope $scope, RemoteRef $template): ?string
    {
        $record = $this->door->odoo->one(scope: $scope, ref: $template, fields: ['image_1920']);
        $bytes = $record === null ? false : base64_decode((string) RemoteValue::text(record: $record, field: 'image_1920'), true);

        return $bytes === false || $bytes === '' ? null : $bytes;
    }

    /** @return array<string, mixed> */
    private function agreed(OdooScope $scope, Product $product): array
    {
        return $this->door->links->lastAgreed(scope: $scope, local: TellsCatalogue::ref($product->id), model: OdooTemplates::TEMPLATE);
    }

    private function remember(OdooScope $scope, Product $product, RemoteRef $template, ?string $there): void
    {
        $this->door->agree(scope: $scope, local: TellsCatalogue::ref($product->id), remote: $template, agreed: ['picture_here' => (string) $product->thumbnail, 'picture_there' => $there === null ? null : sha1($there)]);
    }
}
