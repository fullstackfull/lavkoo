<?php

namespace App\Services\Media;

use InvalidArgumentException;

/** What fits one field that takes a picture, a film or a file. A figure that cannot be true is refused here, when it is written. */
final readonly class MediaSpecification
{
    public const KINDS = ['picture', 'film', 'file'];
    public const FITS = ['cover', 'contain'];
    public const TRANSPARENCY = ['no', 'welcome', 'needed'];

    /** Two shapes closer than this are the same shape to an eye, and no warning is worth reading. */
    public const SHAPE_TOLERANCE = 0.04;

    /**
     * @param list<string> $formats the preferred one first
     * @param array{0: int, 1: int}|null $safe the middle part that stays in view, in per cent of the width and the height
     */
    public function __construct(
        public string $key,
        public string $for,
        public int $largest,
        public array $formats,
        public string $kind = 'picture',
        public ?int $width = null,
        public ?int $height = null,
        public ?int $leastWidth = null,
        public ?int $leastHeight = null,
        public ?int $aim = null,
        public string $fit = 'cover',
        public string $transparent = 'no',
        public bool $freeShape = false,
        public ?array $safe = null,
        public ?string $phone = null,
        public ?string $app = null,
        public ?int $seconds = null,
        public bool $crop = false,
    ) {
        $this->mustBe($for !== '' && $largest > 0 && $formats !== [] && array_is_list($formats), 'a purpose, a limit and at least one format');
        $this->mustBe(in_array($kind, self::KINDS, true) && in_array($fit, self::FITS, true) && in_array($transparent, self::TRANSPARENCY, true), 'a known kind, fit and transparency');
        $this->mustBe($kind === 'file' || ($width > 0 && $height > 0 && $leastWidth > 0 && $leastHeight > 0), 'a size and a smallest size for what is drawn');
        $this->mustBe($leastWidth <= $width && $leastHeight <= $height, 'a smallest size that is not above the recommended one');
        $this->mustBe($seconds === null || ($kind === 'film' && $seconds > 0), 'a length only for a film');
        $this->mustBe(!$crop || $kind === 'picture', 'a crop only for a picture');
        $this->mustBe($safe === null || (count($safe) === 2 && min($safe) > 0 && max($safe) <= 100), 'a safe part between nothing and the whole picture');
    }

    /** @param array<string, mixed> $entry one entry of config/media-specifications.php, its limit already worked out */
    public static function fromEntry(string $key, array $entry, int $largest): self
    {
        return new self(
            key: $key,
            for: (string) ($entry['for'] ?? ''),
            largest: $largest,
            formats: $entry['formats'] ?? [],
            kind: $entry['kind'] ?? 'picture',
            width: $entry['size'][0] ?? null,
            height: $entry['size'][1] ?? null,
            leastWidth: $entry['least'][0] ?? null,
            leastHeight: $entry['least'][1] ?? null,
            aim: isset($entry['aim']) ? min($entry['aim'], $largest) : null,
            fit: $entry['fit'] ?? 'cover',
            transparent: $entry['transparent'] ?? 'no',
            freeShape: ($entry['shape'] ?? null) === 'free',
            safe: $entry['safe'] ?? null,
            phone: $entry['phone'] ?? null,
            app: $entry['app'] ?? null,
            seconds: $entry['seconds'] ?? null,
            crop: $entry['crop'] ?? false,
        );
    }

    /** The same field where it is drawn at another size: a component whose height or columns were changed. */
    public function drawnAt(int $width, int $height, int $leastWidth, int $leastHeight, ?string $fit = null, ?array $safe = null, bool $freeShape = false, ?string $for = null, ?int $aim = null): self
    {
        return new self(...array_merge(get_object_vars($this), [
            'width' => $width, 'height' => $height, 'leastWidth' => $leastWidth, 'leastHeight' => $leastHeight,
            'fit' => $fit ?? $this->fit, 'safe' => $safe, 'freeShape' => $freeShape, 'for' => $for ?? $this->for, 'aim' => $aim ?? $this->aim,
        ]));
    }

    public function isDrawn(): bool
    {
        return $this->kind !== 'file';
    }

    /** "1200 x 630", and nothing for a file that is not drawn. */
    public function size(): ?string
    {
        return $this->isDrawn() ? "{$this->width} × {$this->height}" : null;
    }

    public function least(): ?string
    {
        return $this->isDrawn() ? "{$this->leastWidth} × {$this->leastHeight}" : null;
    }

    /** The shape as people say it: 16:9 where the numbers are small, 1.91:1 where they are not. */
    public function ratio(): ?string
    {
        if (!$this->isDrawn() || $this->freeShape) {
            return null;
        }
        $shared = $this->greatestShared($this->width, $this->height);
        [$across, $down] = [intdiv($this->width, $shared), intdiv($this->height, $shared)];

        return max($across, $down) <= 21 ? "{$across}:{$down}" : rtrim(rtrim(number_format($this->width / $this->height, 2, '.', ''), '0'), '.') . ':1';
    }

    /**
     * The shape to look at: across and down in points, the same area for every shape, so that a wide banner and a tall story are told apart at a glance.
     *
     * @return array{0: int, 1: int}
     */
    public function outline(int $side = 16): array
    {
        $turn = sqrt($this->width / $this->height);

        return [(int) round($side * $turn), (int) round($side / $turn)];
    }

    public function largestWords(): string
    {
        return $this->weight($this->largest);
    }

    public function aimWords(): ?string
    {
        return $this->aim === null ? null : $this->weight($this->aim);
    }

    /** "WEBP, JPG, PNG": jpg and jpeg are one format to a reader. */
    public function formatsWords(): string
    {
        return strtoupper(implode(', ', array_values(array_diff($this->formats, in_array('jpg', $this->formats, true) ? ['jpeg'] : []))));
    }

    public function preferred(): string
    {
        return strtoupper($this->formats[0]);
    }

    /** For the `accept` of a field. */
    public function accept(): string
    {
        return implode(',', array_map(static fn(string $format): string => '.' . $format, $this->formats));
    }

    /** @return array<string, mixed> for a script or an app: figures and keys, no sentence */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'for' => $this->for,
            'kind' => $this->kind,
            'width' => $this->width,
            'height' => $this->height,
            'ratio' => $this->ratio(),
            'least_width' => $this->leastWidth,
            'least_height' => $this->leastHeight,
            'largest_kb' => $this->largest,
            'aim_kb' => $this->aim,
            'formats' => $this->formats,
            'preferred' => $this->formats[0],
            'fit' => $this->fit,
            'transparent' => $this->transparent,
            'free_shape' => $this->freeShape,
            'safe' => $this->safe,
            'phone' => $this->phone,
            'app' => $this->app,
        ] + ($this->seconds === null ? [] : ['seconds' => $this->seconds]);
    }

    private function weight(int $kilobytes): string
    {
        return $kilobytes >= 1000 ? rtrim(rtrim(number_format($kilobytes / 1024, 1, '.', ''), '0'), '.') . ' MB' : $kilobytes . ' KB';
    }

    private function greatestShared(int $one, int $other): int
    {
        return $other === 0 ? $one : $this->greatestShared($other, $one % $other);
    }

    private function mustBe(bool $true, string $what): void
    {
        $true ?: throw new InvalidArgumentException(message: "The media specification \"{$this->key}\" needs {$what}.");
    }
}
