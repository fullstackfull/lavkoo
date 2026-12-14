<?php

namespace App\Enums;

/**
 * What a caller may ask for when it asks for one page of a list.
 *
 * Nine rule sets in the REST API asked `'limit' => 'required'` and `'offset' => 'required'` and nothing else -- the field must BE there,
 * and nothing at all about what it may hold -- and handed both straight to `->paginate($request['limit'], ['*'], 'page', $request['offset'])`.
 * In this application `offset` is the fourth argument, so it is the page NUMBER and not a row count.
 *
 * Measured end to end on `/api/v1/customer/wallet/list`, as a signed-in customer, before these rules existed:
 *
 * | what the caller sent | what the customer's app was answered |
 * | --- | --- |
 * | `limit=banana` | `TypeError: Unsupported operand types: string * int` -- a 500 |
 * | `limit=-5` | `QueryException: near "offset": syntax error` -- a 500 |
 * | `offset=banana` | `TypeError: Unsupported operand types: string - int` -- a 500 |
 * | `limit=0` | 200, and the answer says `"limit":0` while the query pages by the model's own default |
 * | `offset=-3` | 200, and the answer says `"offset":-3` while the query answers page 1 |
 *
 * The two 500s are a TypeError and a QueryException raised inside the paginator: `LengthAwarePaginator` works out
 * `($page - 1) * $perPage`, which PHP 8 refuses for a non-numeric string, and `Builder::limit()` drops a negative value instead of
 * applying it, which leaves `select * from ... offset 0` -- a statement neither MySQL nor SQLite will parse. A TypeError is an `Error`
 * and not an `Exception`, so no `catch (Exception)` in the controller sees it.
 *
 * `integer` and `min:1` and no maximum, which is what this application already asks for the same two fields where it asks anything at all:
 * {@see \App\Http\Controllers\Address\AddressCatalogController} asks `['nullable', 'integer', 'min:1']` and the tax module's V1 controller
 * asks `'nullable|numeric'`. A ceiling on a page is a product decision about how much of a list a device may pull at once, and it is not
 * one of these: both Flutter apps send 1 to 100, so a bound they already respect refuses nothing they send, and a bound invented here
 * would.
 *
 * `required` stays because it is the question these nine routes already answered: a list asked for with no paging at all is refused today
 * and goes on being refused.
 */
enum PagedList
{
    /** How many rows one page holds: a whole number of rows, and at least one. A zero is the answer that says `"limit":0` and pages by 15. */
    const SIZE_RULES = ['required', 'integer', 'min:1'];

    /** Which page is wanted, counted from one, as both apps count it. Page zero reaches the paginator as the offset `-1 * limit`. */
    const PAGE_RULES = ['required', 'integer', 'min:1'];

    /**
     * The same two questions where the route has never asked them at all.
     *
     * Fourteen more methods hand `$request['limit']` and `$request['offset']` straight to `->paginate()` with no rule set anywhere: no
     * inline validator, no FormRequest, nothing on the route. The two above cannot be used on them, because `required` would REFUSE a call
     * that works today. `Builder::paginate($perPage = null, ..., $page = null)` reads `$perPage = value($perPage, $total) ?:
     * $this->model->getPerPage()` and `$page = $page ?: Paginator::resolveCurrentPage($pageName)`, so a caller that sends neither field
     * gets fifteen rows of page one, 200, and has done since the first commit. Turning that into a 403 is not a bound on a figure, it is a
     * new requirement on every device already calling those routes.
     *
     * So `nullable` where the nine say `required`, and `integer` and `min:1` unchanged -- the half that stops the 500s. Absent is still
     * absent and still answers; a word, a zero and a figure below zero are refused where each used to be a TypeError, a bare `OFFSET` no
     * engine parses, or a 200 echoing a figure the query had not used.
     */
    const SIZE_RULES_WHERE_PAGING_IS_OPTIONAL = ['nullable', 'integer', 'min:1'];

    /** Which page is wanted, on a route that has never required one. {@see self::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL} for why not `required`. */
    const PAGE_RULES_WHERE_PAGING_IS_OPTIONAL = ['nullable', 'integer', 'min:1'];

    /**
     * Which page is wanted, where the FIRST page is numbered zero.
     *
     * Two conventions live in this application under the one field name, and the floor is the only thing that tells them apart:
     *
     * | how the site pages | what `offset=0` means | the floor it needs |
     * | --- | --- | --- |
     * | `->paginate(..., 'page', $request['offset'])` -- the nine REST routes | page zero, which is `-1 * limit` | 1 |
     * | `->paginate(..., 'page', $request['offset'] + 1)` -- the two web review routes | the FIRST page | 0 |
     *
     * Giving the one-based floor to a zero-based route refuses the first page of the list. That is not a hypothetical: both web review
     * routes were given `min:1` when these rules were written, and `/review-list-product` answered
     * `{"message":"The offset must be at least 1."}` to `offset=0` -- which in that method is page one.
     *
     * `min:0` and not `min:-1`: a zero-based route still has to refuse -1, because that is the value which reaches the paginator as
     * `'page', 0` and leaves `select * from ... offset 0`, the statement neither MySQL nor SQLite will parse. The floor moves by one
     * with the convention; what each floor refuses does not.
     *
     * The name says the convention rather than the route, because the mistake is invisible when reading the rule line alone --
     * `tests/Feature/Api/AnOptionalPageIsStillAskedForInNumbersTest` holds the census that pairs each site's arithmetic with its rule.
     */
    const PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO = ['nullable', 'integer', 'min:0'];

    /**
     * How many rows one page holds when the caller named none.
     *
     * The rules above refuse a bad figure; this answers the other half of the same question, which five sites answered with
     * `$request['limit'] ?? getWebConfig(name: 'pagination_limit')` and the shop's setting is not guaranteed to be there.
     * `getWebConfig()` reads `business_settings` and returns NULL for a key the row for which has never been written, so:
     *
     * | site | what `null` did |
     * | --- | --- |
     * | `RestAPI/v3/seller/ProductController::getRestockRequestList` and `ClearanceSaleController::list` | handed `null` to
     *   `int\|string $dataLimit`, which is not nullable: a TypeError, so a 500 |
     * | `RestAPI/v3/seller/ProductController::most_popular_products` | `(int) null` is 0, and `getTopRatedList()` builds a
     *   `LengthAwarePaginator` with a page size of 0, which divides the total by it: a DivisionByZeroError, so a 500 |
     *
     * A configured zero is the same answer as no setting at all -- a page of no rows is not a page -- so both fall back to
     * `DEFAULT_DATA_LIMIT`, which is the default every repository in this application already declares for the parameter.
     *
     * `$asked` defaults to null because most sites that page name no size of their own: they read the setting and
     * nothing else, so `sizeOrTheShopsDefault()` with no argument IS their whole question. Round 20 measured 63 such
     * sites -- 61 handing the raw setting to a non-nullable `int|string $dataLimit`, one handing it to Eloquent's
     * `perPage`, which answers a page of the model's own 15 rather than refusing, and one applying a floor of 20 of
     * its own while the read three lines below it in the same method applied none.
     */
    public static function sizeOrTheShopsDefault(mixed $asked = null): int
    {
        $size = (int) ($asked ?? getWebConfig(name: 'pagination_limit'));

        return $size > 0 ? $size : DEFAULT_DATA_LIMIT;
    }

    /**
     * Which page is wanted, on a site that numbers the first page ONE. {@see self::PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO}
     * for the other convention, which this must not be used on.
     *
     * `most_popular_products` asked for it as `(int)$request['offset'] ?? 1`, where the cast binds first: `(int) null` is 0
     * and `0 ?? 1` is 0, because `??` tests for null and 0 is not null. `getTopRatedList()` then reads
     * `$result->slice(($page - 1) * $perPage, $perPage)`, so page 0 is `slice(-$perPage)` -- the LAST page of the list
     * answered to a caller that asked for no page at all.
     */
    public static function pageCountedFromOne(mixed $asked): int
    {
        $page = (int) ($asked ?? 1);

        return $page > 0 ? $page : 1;
    }
}
