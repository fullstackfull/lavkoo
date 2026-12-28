<?php

namespace App\Services\Documents;

use PhpOffice\PhpSpreadsheet\Worksheet\BaseDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;

/** The picture of one row of a sheet: the stored one, or the one that stands in for it. */
final class SheetPicture
{
    private const HEIGHT = 54;

    /** @param array{key?: ?string, path?: ?string}|null $stored */
    public function __construct(private readonly ?string $name, private readonly ?array $stored, private readonly string $folder, private readonly string $otherwise)
    {
    }

    public function drawn(): BaseDrawing
    {
        $drawing = $this->fromItsFile();
        $drawing->setName((string) $this->name);
        $drawing->setDescription((string) $this->name);
        $drawing->setResizeProportional(true);
        $drawing->setHeight(self::HEIGHT);
        $drawing->setOffsetX(24);
        $drawing->setOffsetY(8);

        return $drawing;
    }

    private function fromItsFile(): BaseDrawing
    {
        $file = $this->folder . '/' . ($this->stored['key'] ?? '');

        if (($this->stored['path'] ?? null) && !fileCheck(disk: 'public', path: $file)) {
            return (new MemoryDrawing())->setImageResource(getImageForExport($this->stored['path']));
        }

        $path = storage_path('app/public/' . $file);

        return (new Drawing())->setPath(is_file($path) ? $path : public_path($this->otherwise));
    }
}
