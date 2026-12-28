<?php

declare(strict_types=1);

namespace App\Packages\AdvanceSearch;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

/** A row the search of the panel found, said to its reader: what it is called, the line that tells it from its neighbours, its picture and the pages that hold it. */
final class FoundRow
{
    private const LEVELS_OF_A_CATEGORY = ['category', 'sub-category', 'sub-sub-category'];

    private const NAMES_OF_THE_LEVELS = ['main_Category', 'Sub_Category', 'sub_Sub_Category'];

    private const LISTS_OF_THE_LEVELS = ['category_list', 'sub_category_list', 'sub_Sub_Categories'];

    /** The kinds whose second line tells how the row stands at the moment, which is no longer true when the search is remembered. */
    private const KINDS_THAT_CHANGE = ['orders', 'refund_requests'];

    /** @param array<string, mixed> $kind a kind of `ModelsWithRoutesTrait::getModels()` */
    public function __construct(private readonly string $type, private readonly array $kind, private readonly Model $row)
    {
    }

    public function isCalled(): string
    {
        $name = match ($this->type) {
            'users', 'delivery_men' => $this->person() ?: $this->row->name,
            'sellers' => $this->row->shop?->name ?: $this->person(),
            'categories', 'brands' => $this->row->default_name,
            'products' => $this->row->translations->firstWhere('key', 'name')?->value ?? $this->row->name,
            'orders' => translate('order') . ' ' . $this->row->id,
            'refund_requests' => translate('refund_request') . ' ' . $this->row->id,
            'contacts', 'auctions' => $this->row->name,
            'subscriptions' => $this->row->email,
            default => $this->row->title,
        };

        return trim((string) $name) ?: '# ' . $this->row->id;
    }

    /** What stands under the name: a telephone number, a code, the state of an order. */
    public function besideItsName(): ?string
    {
        $said = match ($this->type) {
            'users' => [$this->telephone() ?: $this->row->email],
            'sellers' => [$this->row->shop?->name ? $this->person() : null, $this->telephone()],
            'delivery_men' => [$this->telephone()],
            'categories' => [translate(self::NAMES_OF_THE_LEVELS[(int) $this->row->position] ?? 'category')],
            'products', 'coupons' => [$this->row->code],
            'orders' => [translate((string) $this->row->order_status), orderMoney(order: $this->row, amount: $this->row->order_amount)],
            'refund_requests' => [translate((string) $this->row->status), translate('order') . ' ' . $this->row->order_id],
            'contacts' => [$this->row->subject],
            default => [],
        };

        return implode(Session::get('direction') === 'rtl' ? '، ' : ', ', array_filter(array_map(trim(...), array_map(strval(...), $said)))) ?: null;
    }

    public function standsBesideItOnlyNow(): bool
    {
        return in_array($this->type, self::KINDS_THAT_CHANGE, true);
    }

    public function picture(): ?string
    {
        $picture = match ($this->type) {
            'users', 'delivery_men', 'brands' => $this->row->image_full_url,
            'sellers' => $this->row->shop?->image_full_url,
            'categories' => $this->row->icon_full_url,
            'products', 'blogs' => $this->row->thumbnail_full_url,
            default => null,
        };

        return is_array($picture) ? $picture['path'] : $picture;
    }

    /** The page of the row alone, or null for a kind whose rows have no page of their own. */
    public function itsPage(): ?string
    {
        return $this->addressed(address: $this->kind['page']);
    }

    /** The page that lists the rows of its kind. */
    public function itsList(): ?string
    {
        return $this->addressed(address: $this->kind['list']);
    }

    public function itsListIsCalled(): string
    {
        return match ($this->type) {
            'categories' => translate(self::LISTS_OF_THE_LEVELS[(int) $this->row->position] ?? 'category_list'),
            'products' => translate($this->row->added_by === 'admin' ? 'in_House_Products' : 'vendor_Products'),
            'refund_requests' => translate('refund_requests') . ' (' . translate((string) $this->row->status) . ')',
            default => translate($this->kind['list_name']),
        };
    }

    private function person(): string
    {
        return trim($this->row->f_name . ' ' . $this->row->l_name);
    }

    /** The number kept from left to right, or the plus before it would end up behind it in an Arabic line. */
    private function telephone(): ?string
    {
        return $this->row->phone ? "\u{2066}{$this->row->phone}\u{2069}" : null;
    }

    private function addressed(?string $address): ?string
    {
        return $address === null ? null : preg_replace_callback('/\{(\w+)}/', fn (array $part): string => match ($part[1]) {
            'panel' => $this->row->added_by === 'admin' ? 'in-house' : 'vendor',
            'level' => self::LEVELS_OF_A_CATEGORY[(int) $this->row->position] ?? self::LEVELS_OF_A_CATEGORY[0],
            default => rawurlencode((string) $this->row->{$part[1]}),
        }, $address);
    }
}
