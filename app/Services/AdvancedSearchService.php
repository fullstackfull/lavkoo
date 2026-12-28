<?php

namespace App\Services;

use App\Packages\AdvanceSearch\AdvanceSearch;
use Illuminate\Support\Arr;

class AdvancedSearchService
{
    public function getSortRecentSearchByType(object|array $searchData): array
    {
        $fallbackResults = collect();
        $resultTypes = (new AdvanceSearch(type: 'admin', keyword: ''))->getResultTypes();

        foreach ($searchData as $search) {
            $response = is_string($search->response) ? json_decode($search->response, true) : $search->response;

            if ($this->isHitOfTheSearch(response: $response, resultTypes: $resultTypes)) {
                $fallbackResults->push($response);
            }
        }

        $fallbackResults = $fallbackResults->sortBy('priority')->values();
       return $fallbackResults->groupBy('type')->toArray();

    }

    /** The address a hit opens: the typed words go with it, and a list the search leads to is opened searched for them. */
    public function addressOfAHit(string $address, string $uri, ?string $keyword): string
    {
        if ($keyword === null || trim($keyword) === '') {
            return $address;
        }

        $fieldOfTheList = (new AdvanceSearch(type: 'admin'))->fieldThatSearches(uri: $uri);

        return $address . (str_contains($address, '?') ? '&' : '?')
            . Arr::query(['keyword' => $keyword] + ($fieldOfTheList === null ? [] : [$fieldOfTheList => $keyword]));
    }

    /** A recent search holds what the employee's browser posted, so a hit is kept only if the search itself could have given it. */
    private function isHitOfTheSearch(mixed $response, array $resultTypes): bool
    {
        return is_array($response)
            && is_string($response['type'] ?? null)
            && in_array($response['type'], $resultTypes, true)
            && is_string($response['uri'] ?? null)
            && is_string($response['page_title_value'] ?? null)
            && $this->isPriorityOfTheSearch(priority: $response['priority'] ?? null)
            && is_string($response['image'] ?? '')
            && is_string($response['about'] ?? $response['now'] ?? '');
    }

    private function isPriorityOfTheSearch(mixed $priority): bool
    {
        return is_int($priority) || (is_string($priority) && is_numeric($priority));
    }
}
