<?php

namespace App\Services\Staff;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * The customers and the products a select of the panel offers.
 *
 * A page carries the first few and the one that is chosen, and the select asks the same address for the others while a name is typed
 * (`data-choices`, select-2-init.js). It is the address of the page itself, so whoever may not open the page may not ask it for names either,
 * and the names are narrowed as the page is.
 */
final class PickerChoices
{
    public const SHOWN = 30;

    public function __construct(private readonly StaffCustomerPickers $customerPickers)
    {
    }

    /**
     * @param class-string|null $list the rows a filter is of, whose customers alone a market's employee reads; null for a form, which offers everybody
     * @param array{id: int|string, text: string}|null $everybody the choice that stands for all of them
     * @return list<array{id: int|string, text: string}>
     */
    public function customers(Request $request, ?string $list = null, mixed $chosen = null, ?array $everybody = null): array
    {
        $known = $list === null ? null : $this->customerPickers->idsOf(request: $request, list: $list);
        $customers = User::query()->where('id', '!=', 0)
            ->when($known !== null, static fn (Builder $query): Builder => $query->whereIntegerInRaw('id', $known));

        return $this->offered(
            request: $request,
            of: 'customers',
            query: $customers,
            searchedIn: ['f_name', 'l_name', 'phone'],
            chosen: $chosen,
            everybody: $everybody,
            text: static fn (User $customer): string => trim("$customer->f_name $customer->l_name") . ($customer->phone ? " ($customer->phone)" : ''),
        );
    }

    /** @return list<array{id: int|string, text: string}> */
    public function products(Request $request, mixed $chosen = null): array
    {
        return $this->offered(
            request: $request,
            of: 'products',
            query: Product::query()->active(),
            searchedIn: ['name', 'code'],
            chosen: $chosen,
            everybody: null,
            text: static fn (Product $product): string => (string) $product->name,
        );
    }

    /** @param list<string> $searchedIn */
    private function offered(Request $request, string $of, Builder $query, array $searchedIn, mixed $chosen, ?array $everybody, callable $text): array
    {
        $isAsked = $request->query('choices') === $of;
        $words = $isAsked ? searchTerms($request->query('choices_search')) : [];
        $chosenRow = !$isAsked && is_numeric($chosen) ? (clone $query)->find((int) $chosen) : null;
        foreach ($words as $word) {
            $query->where(static function (Builder $matches) use ($searchedIn, $word): void {
                foreach ($searchedIn as $column) {
                    $matches->orWhere($column, 'like', "%$word%");
                }
            });
        }
        $choices = $query->orderBy('id')->limit(self::SHOWN)->get()
            ->when($chosenRow, static fn ($rows) => $rows->prepend($chosenRow)->unique('id'))
            ->map(static fn ($row): array => ['id' => $row->id, 'text' => $text($row)])
            ->when($everybody !== null && $words === [], static fn ($rows) => $rows->prepend($everybody))
            ->values()->all();
        if ($isAsked) {
            throw new HttpResponseException(response()->json(['results' => $choices]));
        }

        return $choices;
    }
}
