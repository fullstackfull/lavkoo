<?php

namespace Tests\Feature\Geography\Matching;

use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Data\CarrierScope;
use RuntimeException;

/** A carrier that lists what a test hands it, page by page, and can be made to fail the ways real ones did. It calls nobody. */
final class ScriptedCarrier implements ListsPlacesOfACarrier
{
    /** @var array<string, list<array<string, mixed>>> by level, from the top down */
    public array $places = ['city' => []];

    public int $pageSize = 3;

    public bool $provesTheEnd = true;

    public ?int $repeatsPage = null;

    public ?int $breaksOnPage = null;

    public int $breaksTimes = PHP_INT_MAX;

    /** @var array<int, int> what it declares on a page; nothing where it declares nothing */
    public array $totals = [];

    public int $asked = 0;

    public function __construct(private readonly string $name = 'example')
    {
    }

    public function carrier(): string
    {
        return $this->name;
    }

    public function levels(CarrierScope $scope): array
    {
        return array_keys($this->places);
    }

    public function page(CarrierScope $scope, string $level, ?string $after = null): array
    {
        $this->asked++;
        $page = (int) ($after ?? 1);
        if ($page === $this->breaksOnPage && $this->breaksTimes-- > 0) {
            throw new RuntimeException('The answer was cut off.');
        }

        $sent = $page === $this->repeatsPage ? $page - 1 : $page;
        $isTheLast = $page * $this->pageSize >= count($this->places[$level]);

        return [
            'rows' => array_slice($this->places[$level], ($sent - 1) * $this->pageSize, $this->pageSize),
            'next' => $isTheLast ? null : (string) ($page + 1),
            'total' => $this->totals[$page] ?? null,
            'proves_the_end' => $isTheLast && $this->provesTheEnd,
        ];
    }

    /** @return array<string, mixed> */
    public static function city(?string $id, string $arabic, string $english, ?string $parent = null, array $more = []): array
    {
        return $more + ['id' => $id, 'level' => 'city', 'name' => $english, 'names' => ['ar' => $arabic, 'en' => $english], 'parent' => $parent, 'coverage' => 'served', 'fields' => array_filter(['city_code' => $id, 'city_name' => $english])];
    }

    /** @return array<string, mixed> */
    public static function region(string $id, string $arabic, string $english): array
    {
        return ['id' => $id, 'level' => 'region', 'name' => $english, 'names' => ['ar' => $arabic, 'en' => $english], 'parent' => null, 'fields' => []];
    }
}
