<?php

namespace App\Repositories;

use App\Enums\PagedList;
use App\Services\Analytics\Analytics;
use App\Services\Orders\NotesOfTheStaff;
use App\Services\Storefront\StorefrontCurrency;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderExpectedDeliveryHistory;
use App\Models\Product;
use App\Services\Fulfillment\FulfillmentHooks;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\GoodsThatCameBack;
use App\Services\Marketplace\RestockBudget;
use App\Services\SalesChannels\Dispatch\ChannelOrderMarker;
use App\Services\Settlement\DeliverySettlement;
use App\Services\Storefront\OrderStorefront;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class OrderRepository implements OrderRepositoryInterface
{

    public function __construct(
        private readonly Order                        $order,
        private readonly OrderExpectedDeliveryHistory $orderExpectedDeliveryHistory,
        private readonly Product                      $product,
        private readonly OrderDetail                  $orderDetail,
    )
    {
    }

    public function add(array $data): string|object
    {
        $order = $this->order->create($data);

        // Analytics. This is the POS funnel: the two point-of-sale screens create orders through
        // here, while the storefront and the customer APIs go through OrderManager::generateOrder,
        // which writes with the query builder and is instrumented separately.
        //
        // NOT every order: the seller app's point of sale (RestAPI\v3\seller\POSController::
        // place_order) and the channel materializer both insert with the query builder and reach
        // neither counter, so a sale made in the seller app is counted nowhere. That is an open
        // gap in the funnel, not a claim this method covers it.
        //
        // Deliberately NOT an Order::created model listener. That would fire here AND nowhere for
        // generateOrder, so it would look like a fix while leaving the same gap — and if
        // generateOrder ever moved to Eloquent it would then double count every storefront sale.
        // Instrumenting the two funnels explicitly keeps each order counted exactly once.
        $this->recordOrderPlaced($order);

        return $order;
    }

    /**
     * A counter-sale is a sale. Best-effort: analytics never fails a transaction at the till.
     */
    private function recordOrderPlaced(object $order): void
    {
        try {
            app(Analytics::class)->orderPlaced(
                orderId: (int) $order->id,
                amount: (float) $order->order_amount,
                vendorId: ($order->seller_is ?? null) === 'seller' ? (int) $order->seller_id : null,
                properties: array_filter([
                    'payment_method' => $order->payment_method ?? null,
                    'payment_status' => $order->payment_status ?? null,
                    'channel' => 'pos',
                ], static fn ($value) => $value !== null && $value !== ''),
            );
        } catch (\Throwable) {
            // A sale that cannot be described is still a sale.
        }
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->order->with($relations)->where($params)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        return $this->order
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(key($orderBy), current($orderBy));
            })->get();
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->order->with($relations);
        $this->applyColumnFilters(query: $query, filters: $filters);
        $query
            ->when(isset($filters['filter']), function ($query) use ($filters) {
                $query->when($filters['filter'] == 'all', function ($query) {
                    return $query;
                })
                    ->when($filters['filter'] == 'POS', function ($query) {
                        return $query->where('order_type', 'POS');
                    })
                    ->when($filters['filter'] == 'default_type', function ($query) {
                        return $query->where('order_type', 'default_type');
                    })
                    ->when($filters['filter'] == 'admin' || $filters['filter'] == 'seller', function ($query) use ($filters) {
                        return $query->whereHas('details', function ($query) use ($filters) {
                            return $query->whereHas('product', function ($query) use ($filters) {
                                return $query->where('added_by', $filters['filter']);
                            });
                        });
                    });
            })
            ->when(isset($filters['date_type']) && $filters['date_type'] == "today", function ($query) {
                return $query->whereDate('created_at', Carbon::today());
            })
            ->when(isset($filters['date_type']) && $filters['date_type'] == "this_year", function ($query) {
                $current_start_year = date('Y-01-01');
                $current_end_year = date('Y-12-31');
                return $query->whereDate('created_at', '>=', $current_start_year)
                    ->whereDate('created_at', '<=', $current_end_year);
            })
            ->when(isset($filters['date_type']) && $filters['date_type'] == "this_month", function ($query) {
                $current_month_start = date('Y-m-01');
                $current_month_end = date('Y-m-t');
                return $query->whereDate('created_at', '>=', $current_month_start)
                    ->whereDate('created_at', '<=', $current_month_end);
            })
            ->when(isset($filters['date_type']) && $filters['date_type'] == "this_week", function ($query) {
                $start_week = Carbon::now()->subDays(7)->startOfWeek()->format('Y-m-d');
                $end_week = Carbon::now()->startOfWeek()->format('Y-m-d');
                return $query->whereDate('created_at', '>=', $start_week)
                    ->whereDate('created_at', '<=', $end_week);
            })
            ->when(isset($filters['date_type']) && $filters['date_type'] == "custom_date" && isset($filters['from']) && isset($filters['to']), function ($query) use ($filters) {
                return $query->whereDate('created_at', '>=', $filters['from'])
                    ->whereDate('created_at', '<=', $filters['to']);
            })
            ->when(isset($filters['delivery_man_id']), function ($query) use ($filters) {
                return $query->where(['delivery_man_id' => $filters['delivery_man_id']]);
            })
            ->when($searchValue, function ($query) use ($searchValue) {
                return $query->where(function ($query) use ($searchValue) {
                    return $query->where('id', 'like', "%{$searchValue}%")
                        ->orWhere('order_status', 'like', "%{$searchValue}%")
                        ->orWhere('transaction_ref', 'like', "%{$searchValue}%");
                });
            })
            ->when(isset($filters['whereHas_deliveryMan']), function ($query) use ($filters) {
                return $query->whereHas('deliveryMan', function ($query) use ($filters) {
                    $query->where('seller_id', $filters['whereHas_deliveryMan']);
                });
            })
            ->when(isset($filters['whereIn_order_status']) && $filters['whereIn_order_status'] != 'all', function ($query) use ($filters) {
                $query->whereIn('order_status', $filters['whereIn_order_status']);
            })
            ->when(isset($filters['whereIn_payment_status']) && $filters['whereIn_payment_status'] != 'all', function ($query) use ($filters) {
                $query->whereIn('payment_status', $filters['whereIn_payment_status']);
            })
            ->tap(function ($query) use ($orderBy) {
                foreach ($orderBy as $column => $direction) {
                    $query->orderBy($column, $direction);
                }
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getOldestMomentIn(string $status): ?Carbon
    {
        $moment = $this->order->where('order_status', $status)->min('created_at');

        return $moment === null ? null : Carbon::parse($moment);
    }

    public function getOrderStatusCounts(?Carbon $startDate, ?Carbon $endDate): array
    {
        $statuses = ['failed', 'pending', 'returned', 'canceled', 'confirmed', 'delivered', 'processing', 'out_for_delivery'];

        $query = $this->order
            ->when($startDate && $endDate, function ($query) use ($startDate, $endDate) {
                $query->whereBetween('created_at', [$startDate, $endDate]);
            })->selectRaw("COUNT(*) as all_orders");

        foreach ($statuses as $status) {
            $query->selectRaw(
                "SUM(CASE WHEN order_status = ? THEN 1 ELSE 0 END) as `{$status}`",
                [$status]
            );
        }

        $result = $query->first();

        return [
            'all' => (int)$result->all_orders,
            'failed' => (int)$result->failed,
            'pending' => (int)$result->pending,
            'returned' => (int)$result->returned,
            'canceled' => (int)$result->canceled,
            'confirmed' => (int)$result->confirmed,
            'delivered' => (int)$result->delivered,
            'processing' => (int)$result->processing,
            'out_for_delivery' => (int)$result->out_for_delivery,
        ];
    }

    /**
     * `$servedBySeller` is the shop whose own screen is asking, as it is in `CustomerRepository`: while
     * {@see CustomersASellerMayServe} is on, its search finds a guest's order by the order and never by the registered customer whose id
     * the guest's happens to equal.
     */
    public function getListWhereIn(
        array      $orderBy = [],
        ?string    $searchValue = null,
        array      $filters = [],
        array      $whereIn = [],
        array      $relations = [],
        array      $nullFields = [],
        int|string $dataLimit = DEFAULT_DATA_LIMIT,
        ?int       $offset = null,
        ?int       $servedBySeller = null,
    ): Collection|LengthAwarePaginator
    {
        $query = $this->order->with($relations)
            ->when(isset($filters['seller_is']) && $filters['seller_is'] !== 'all', function ($query) use ($filters) {
                    $query->where('seller_is', $filters['seller_is']);
                }
            )->when(isset($filters['seller_id']) && $filters['seller_id'] !== 'all', function ($query) use ($filters) {
                    $query->where('seller_id', $filters['seller_id']);
                }
            )->when(isset($filters['order_type']) && $filters['order_type'] !== 'all', function ($query) use ($filters) {
                    $query->where('order_type', $filters['order_type']);
                }
            )->when(isset($filters['order_status']) && $filters['order_status'] !== 'all' && !is_array($filters['order_status']), function ($query) use ($filters) {
                    $query->where('order_status', $filters['order_status']);
                }
            )->when(isset($filters['customer_id']) && $filters['customer_id'] !== 'all', function ($query) use ($filters) {
                    $query->where('customer_id', $filters['customer_id']);
                }
            )->when(isset($filters['customer_id']) && $filters['customer_id'] !== 'all', function ($query) use ($filters) {
                    if ($filters['customer_id'] == 0) {
                        $query->where(function ($q) {
                            $q->where('customer_id', 0)
                                ->orWhereNull('customer_id');
                        });
                    } else {
                        $query->where('customer_id', $filters['customer_id']);
                    }
                }
            )->when(isset($filters['is_guest']), function ($query) use ($filters) {
                    $query->where('is_guest', $filters['is_guest']);
                }
            )->when(isset($filters['customer_type']), function ($query) use ($filters) {
                    $query->where('is_guest', $filters['customer_type']);
                }
            )->when(isset($filters['coupon_code']), function ($query) use ($filters) {
                    $query->where('coupon_code', $filters['coupon_code']);
                }
            )->when(isset($filters['checked']), function ($query) use ($filters) {
                    $query->where('checked', $filters['checked']);
                }
            )->when(isset($filters['filter']), fn ($query) => $this->narrowToTheKind(query: $query, filterType: $filters['filter'])
            )->when(isset($filters['by_phone']), fn ($query) => app(NotesOfTheStaff::class)->narrow(orders: $query, asked: $filters['by_phone'])
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'today', function ($query) {
                    $query->whereDate('created_at', Carbon::today());
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'this_week', function ($query) {
                    $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek(),]);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'this_month', function ($query) {
                    $query->whereMonth('created_at', Carbon::now()->month)
                        ->whereYear('created_at', Carbon::now()->year);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'this_year', function ($query) {
                    $query->whereYear('created_at', Carbon::now()->year);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'custom_date' && isset($filters['from'], $filters['to']), function ($query) use ($filters) {
                    $query->whereDate('created_at', '>=', $filters['from'])
                        ->whereDate('created_at', '<=', $filters['to']);
                }
            )->when(isset($filters['placed_until']), function ($query) use ($filters) {
                    $query->where('created_at', '<=', $filters['placed_until']);
                }
            )->when(isset($filters['delivery_man_id']), function ($query) use ($filters) {
                    $query->where('delivery_man_id', $filters['delivery_man_id']);
                }
            )->when($searchValue, fn ($query) => $this->narrowToTheWords(query: $query, searchValue: $searchValue, servedBySeller: $servedBySeller)
            )->when(isset($filters['whereHas_deliveryMan']), function ($query) use ($filters) {
                    $query->whereHas('deliveryMan', function ($dq) use ($filters) {
                        $dq->where('seller_id', $filters['whereHas_deliveryMan']);
                    });
                }
            )->when(isset($filters['has_order_edit_settlement']), function ($query) use ($filters) {
                $settlements = $filters['has_order_edit_settlement'];
                $hasDue = in_array('due', $settlements, true);
                $hasReturn = in_array('return', $settlements, true);

                $query->where('edited_status', 1)
                    ->when($hasDue && !$hasReturn, function ($query) {
                        $query->where('edit_due_amount', '>', 0);
                    })
                    ->when($hasReturn && !$hasDue, function ($query) {
                        $query->where('edit_return_amount', '>', 0);
                    })
                    ->when($hasDue && $hasReturn, function ($query) {
                        $query->where(function ($query) {
                            $query->where('edit_due_amount', '>', 0)
                                ->orWhere('edit_return_amount', '>', 0);
                        });
                    });
            })->when(isset($filters['whereIn_order_status']) && $filters['whereIn_order_status'] !== 'all', function ($query) use ($filters) {
                    $query->whereIn('order_status', $filters['whereIn_order_status']);
                }
            )->when(isset($filters['whereIn_payment_status']) && $filters['whereIn_payment_status'] !== 'all', function ($query) use ($filters) {
                    $query->whereIn('payment_status', $filters['whereIn_payment_status']);
                }
            )->when(isset($filters['other_than_payment_method']), function ($query) use ($filters) {
                    $query->where('payment_method', '!=', $filters['other_than_payment_method']);
                }
            )->when(isset($filters['storefront_grant']), function ($query) use ($filters) {
                    // The bound first, so a market the list asks for can only narrow inside the grant, never beside it (K-09).
                    app(OrderStorefront::class)->narrowToGrant(orders: $query, grant: $filters['storefront_grant']);
            })->when(isset($filters['storefront_country']), function ($query) use ($filters) {
                    app(OrderStorefront::class)->narrow(orders: $query, country: $filters['storefront_country']);
                }
            )->when(!empty($whereIn), function ($query) use ($whereIn) {
                foreach ($whereIn as $column => $values) {
                    if (is_array($values) && !empty($values)) {
                        $query->whereIn($column, $values);
                    }
                }
            })->when(!empty($nullFields), function ($query) use ($nullFields) {
                $query->whereNull($nullFields);
            })->when(!empty($orderBy), function ($query) use ($orderBy) {
                foreach ($orderBy as $column => $direction) {
                    $query->orderBy($column, $direction);
                }
            });

        $filters['searchValue'] = $searchValue;

        if ($dataLimit == 'all') {
            return $query->get();
        }

        $dataLimit = PagedList::sizeOrTheShopsDefault(asked: $dataLimit);
        $currentPage = $offset ?? (LengthAwarePaginator::resolveCurrentPage() ?? 1);
        $currentPageItems = (clone $query)->forPage(page: $currentPage, perPage: $dataLimit)->get();

        return new LengthAwarePaginator(
            $currentPageItems->values(),
            $query->count(),
            $dataLimit,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query()
            ]
        );
    }

    public function getStatusCounts(array $filters = [], array $whereIn = [], ?string $searchValue = null, ?int $servedBySeller = null): array
    {
        $query = $this->order
            ->when(isset($filters['seller_is']) && $filters['seller_is'] !== 'all', function ($query) use ($filters) {
                    $query->where('seller_is', $filters['seller_is']);
                }
            )->when(isset($filters['seller_id']) && $filters['seller_id'] !== 'all', function ($query) use ($filters) {
                    $query->where('seller_id', $filters['seller_id']);
                }
            )->when(isset($filters['customer_id']) && $filters['customer_id'] !== 'all', function ($query) use ($filters) {
                    $query->where('customer_id', $filters['customer_id']);
                }
            )->when(isset($filters['delivery_man_id']), function ($query) use ($filters) {
                    $query->where('delivery_man_id', $filters['delivery_man_id']);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'today', function ($query) {
                    $query->whereDate('created_at', Carbon::today());
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'this_week', function ($query) {
                    $query->whereBetween('created_at', [
                        Carbon::now()->startOfWeek(),
                        Carbon::now()->endOfWeek(),
                    ]);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'this_month', function ($query) {
                    $query->whereMonth('created_at', Carbon::now()->month)
                        ->whereYear('created_at', Carbon::now()->year);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'this_year', function ($query) {
                    $query->whereYear('created_at', Carbon::now()->year);
                }
            )->when(isset($filters['date_type']) && $filters['date_type'] === 'custom_date' && isset($filters['from'], $filters['to']), function ($query) use ($filters) {
                    $query->whereDate('created_at', '>=', $filters['from'])
                        ->whereDate('created_at', '<=', $filters['to']);
                }
            )->when(isset($filters['storefront_country']), fn ($query) => app(OrderStorefront::class)->narrow(orders: $query, country: $filters['storefront_country'])
            )->when(isset($filters['filter']), fn ($query) => $this->narrowToTheKind(query: $query, filterType: $filters['filter'])
            )->when(isset($filters['by_phone']), fn ($query) => app(NotesOfTheStaff::class)->narrow(orders: $query, asked: $filters['by_phone'])
            )->when($searchValue, fn ($query) => $this->narrowToTheWords(query: $query, searchValue: $searchValue, servedBySeller: $servedBySeller)
            )->when(!empty($whereIn['payment_status']), function ($query) use ($whereIn) {
                    $query->whereIn('payment_status', $whereIn['payment_status']);
                }
            )->when(!empty($whereIn['order_type']), function ($query) use ($whereIn) {
                    $query->whereIn('order_type', $whereIn['order_type']);
                }
            )->when(isset($filters['has_order_edit_settlement']), function ($query) use ($filters) {
                $settlements = $filters['has_order_edit_settlement'];
                $hasDue = in_array('due', $settlements, true);
                $hasReturn = in_array('return', $settlements, true);
                $query->where('edited_status', 1)->when($hasDue && !$hasReturn, function ($query) {
                        $query->where('edit_due_amount', '>', 0);
                    })->when($hasReturn && !$hasDue, function ($query) {
                        $query->where('edit_return_amount', '>', 0);
                    })->when($hasDue && $hasReturn, function ($query) {
                        $query->where(function ($query) {
                            $query->where('edit_due_amount', '>', 0)
                                ->orWhere('edit_return_amount', '>', 0);
                        });
                    });
            });

        return $query
            ->selectRaw('order_status, COUNT(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status')
            ->toArray();
    }

    public function getListWhereDate(array $filters = [], ?string $dateType = null, array $filterDate = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        return $this->order->with($relations)
            ->when($filters['order_status'], function ($query) use ($filters) {
                $query->where('order_status', $filters['order_status']);
            })
            ->when(isset($filters['seller_is']) && $filters['seller_is'] == 'seller', function ($query) use ($filters) {
                $query->where(['seller_is' => 'seller', 'seller_id' => $filters['seller_id']]);
            })
            ->when($dateType == 'today', function ($query) {
                $query->whereDate('created_at', Carbon::today());
            })
            ->when($dateType == 'this_week', function ($query) {
                $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            })
            ->when($dateType == 'this_month', function ($query) {
                $query->whereMonth('created_at', Carbon::now()->month)
                    ->whereYear('created_at', Carbon::now()->year);
            })
            ->when($dateType == 'this_year', function ($query) {
                $query->whereYear('created_at', Carbon::now()->year);
            })
            ->get();
    }

    public function getListWhereCount(?string $searchValue = null, array $filters = [], array $relations = []): int
    {
        $query = $this->order->with($relations);
        $this->applyColumnFilters(query: $query, filters: $filters);

        return $query->count();
    }

    /**
     * The column filters an order list and its count are narrowed by, in ONE place so that the two cannot answer different questions.
     *
     * They did: this count applied `customer_id` and dropped every other key it was handed, while the list beside it read all of them.
     * The three order pages that show "N orders served" beside a SHOP's name hand it `seller_id`, `order_status` and `order_type` and no
     * `customer_id` at all, so not one clause was applied and the badge counted every order on the platform -- a vendor was shown the
     * marketplace's whole volume as their shop's. The three till pages hand it `order_type = POS` and were counting the buyer's website
     * orders into their till count.
     *
     * `customer_type` narrows `is_guest`, which is what the order list has always meant by it.
     *
     * @param Builder<Order> $query
     * @param array<string, mixed> $filters
     */
    private function applyColumnFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['seller_is']) && $filters['seller_is'] != 'all', function ($query) use ($filters) {
                return $query->where('seller_is', $filters['seller_is']);
            })
            ->when(isset($filters['seller_id']) && $filters['seller_id'] != 'all', function ($query) use ($filters) {
                return $query->where('seller_id', $filters['seller_id']);
            })
            ->when(isset($filters['order_type']) && $filters['order_type'] != 'all', function ($query) use ($filters) {
                return $query->where('order_type', $filters['order_type']);
            })
            ->when(isset($filters['order_status']) && $filters['order_status'] != 'all', function ($query) use ($filters) {
                return $query->where('order_status', $filters['order_status']);
            })
            ->when(isset($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                return $query->where('customer_id', $filters['customer_id']);
            })
            ->when(isset($filters['is_guest']), function ($query) use ($filters) {
                return $query->where('is_guest', $filters['is_guest']);
            })
            ->when(isset($filters['customer_type']), function ($query) use ($filters) {
                return $query->where('is_guest', $filters['customer_type']);
            })
            ->when(isset($filters['coupon_code']), function ($query) use ($filters) {
                return $query->where('coupon_code', $filters['coupon_code']);
            })
            ->when(isset($filters['checked']), function ($query) use ($filters) {
                return $query->where('checked', $filters['checked']);
            });
    }

    public function getDeliveryManOrderListWhere(string $addedBy, ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        return $this->order->select('id', 'deliveryman_charge', 'order_status', 'delivery_man_id')->where($filters)
            ->whereHas('deliveryMan', function ($query) use ($addedBy) {
                $query->when($addedBy === 'seller', function ($subQuery) {
                    $subQuery->where(['seller_id' => auth('seller')->id()]);
                });
            })
            ->when($searchValue, function ($query) use ($searchValue) {
                $query->where('id', 'like', "%$searchValue%");
            })
            ->latest()
            ->paginate($dataLimit)
            ->appends(['searchValue' => $searchValue]);
    }

    public function update(string $id, array $data): bool
    {
        $updated = $this->order->where('id', $id)->update($data);

        // A mass update through the query builder fires no Eloquent event, which is why the
        // Order::updated listener never saw a status change made from the admin or vendor panel —
        // this is the path they all take. Recorded here instead, where the change actually happens.
        if ($updated && isset($data['order_status'])) {
            $this->recordStatusChange((int) $id, (string) $data['order_status']);
        }

        // Same reasoning: this is the path the panels take, so it is where provider fulfillment hears
        // that an order was confirmed, paid or cancelled. Best-effort; the scheduled sweep is the net.
        if ($updated) {
            app(FulfillmentHooks::class)->orderChanged(orderId: $id, changes: $data);
        }

        return $updated;
    }

    private function recordStatusChange(int $orderId, string $status): void
    {
        try {
            $amount = $this->order->where('id', $orderId)->value('order_amount');

            app(Analytics::class)->orderStatusChanged(
                orderId: $orderId,
                status: $status,
                amount: $amount !== null ? (float) $amount : null,
            );
        } catch (\Throwable) {
            // Never block an order status change.
        }
    }

    public function updateWhere(array $params, array $data): bool
    {
        return $this->order->where($params)->update($data);
    }

    public function delete(array $params): bool
    {
        $this->order->where($params)->delete();
        return true;
    }

    public function getListWhereNotIn(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], array $nullFields = [], array $whereNotIn = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->order->where($filters)
            ->when(!empty($searchValue), function ($query) use ($searchValue) {
                $query->whereHas('order', function ($query) use ($searchValue) {
                    $query->where('id', 'like', "%{$searchValue}%");
                });
            })
            ->when(!empty($whereNotIn), function ($query) use ($whereNotIn) {
                foreach ($whereNotIn as $key => $whereNotInIndex) {
                    $query->whereNotIn($key, $whereNotInIndex);
                }
            })
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
            });

        $filters += ['searchValue' => $searchValue];
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function updateAmountDate(object $request, string|int $userId, string $userType): bool
    {
        // The column to write is taken from the request, so it MUST be whitelisted: without this a
        // caller could set field_name to any orders column (payment_status, order_amount, customer_id,
        // order_status) and field_val to anything, turning this endpoint into an arbitrary order rewrite.
        // These are the only two fields the amount/date UI ever edits.
        $allowedFields = ['expected_delivery_date', 'deliveryman_charge'];
        $fieldName = $request['field_name'];
        if (!in_array($fieldName, $allowedFields, true)) {
            return false;
        }

        $fieldValues = $request['field_val'];
        $cause = $request['cause'] ?? null;

        // Scope the target order to the actor. A seller may only touch orders that belong to them;
        // without this seller_id filter the raw order_id let one seller edit any order in the system, and the
        // in-house shop's orders carry seller_id 1 too, so a seller's order is also one with seller_is 'seller'.
        // Admin (userType 'admin') is unscoped by design.
        $orderWhere = ['id' => $request['order_id']];
        if ($userType === 'seller') {
            $orderWhere['seller_id'] = $userId;
            $orderWhere['seller_is'] = 'seller';
        }

        try {
            DB::beginTransaction();

            // Only proceed for an order the actor is actually allowed to touch, so neither the write
            // below nor the history row is created for someone else's order.
            $order = $this->order->where($orderWhere)->first();

            if ($order === null) {
                DB::rollback();
                return false;
            }

            if ($fieldName == 'deliveryman_charge') {
                // The number an operator typed is in the money the screen quoted it in, which is that order's own: every other figure on
                // the screen is, and the courier's own history already prints this charge with `orderMoney()`. `currencyConverter()` reads
                // the PLATFORM's default rate straight out of the database and knows nothing of the currency in force, and the request that
                // posts this field carries no order with it -- so a 20 typed against a Kuwaiti order was divided by the Saudi rate and kept
                // as 5.333 dinars. The field redisplayed 20.00 because the read was the same conversion backwards, which is why only the
                // courier's history ever showed the figure that had been recorded.
                //
                // Converted here rather than above, from the order this write is already scoped to, so a seller cannot have the rate of an
                // order that is not theirs decide what their own order records.
                $fieldValues = app(StorefrontCurrency::class)->withinOrderCurrency(
                    order: $order,
                    callback: fn (): float|int => currencyConverter(amount: (float) $fieldValues),
                );
            }

            if ($fieldName == 'expected_delivery_date') {
                $this->orderExpectedDeliveryHistory->create([
                    'order_id' => $request['order_id'],
                    'user_id' => $userId,
                    'user_type' => $userType,
                    'expected_delivery_date' => $fieldValues,
                    'cause' => $cause
                ]);
            }

            $this->order->where($orderWhere)->update([$fieldName => $fieldValues]);

            DB::commit();
        } catch (Exception $ex) {
            DB::rollback();
            return false;
        }
        return true;
    }

    public function updateStockOnOrderStatusChange(string|int $orderId, string $status, bool $goodsAreFitForSale = false): bool
    {
        $cameBack = app(GoodsThatCameBack::class);
        $budget = app(RestockBudget::class);
        $order = $this->order->with('details.product')->find($orderId);
        if (!$order) {
            return false;
        }

        // See OrderManager::getStockUpdateOnOrderStatusChange — same discipline: per-detail transaction,
        // a conditional is_stock_decreased flip as the idempotency guard (so a double status-change can
        // never restock/re-deduct twice), the product row locked, and atomic increment/decrement instead
        // of an unlocked absolute write that could lose a concurrent update or go negative.
        $restoring = in_array($status, ['returned', 'failed', 'canceled'], true);
        // An order made for a channel order took nothing from the store's stock and has nothing to give back: its lines only follow the status.
        $holdsNoStock = ChannelOrderMarker::holdsNoStock($order);

        foreach ($order['details'] as $detail) {
            if ($holdsNoStock) {
                $this->orderDetail->where('id', $detail['id'])->update(['delivery_status' => $status]);
                continue;
            }

            DB::transaction(function () use ($detail, $status, $restoring, $cameBack, $budget, $goodsAreFitForSale) {
                $fromFlag = $restoring ? 1 : 0;
                $toFlag = $restoring ? 0 : 1;

                // The line is locked before the budget is read so a return receipt cannot spend the same
                // units between the reading and the claim; the receipt takes the same locks in the same order.
                // The query builder, not the model: see OrderManager::getStockUpdateOnOrderStatusChange.
                $line = DB::table('order_details')->where('id', $detail['id'])->lockForUpdate()->first();
                if (!$line) {
                    return;
                }

                // Restoring puts back only what a return has not already put back; re-taking takes the whole
                // line, because a re-opened line is live for all of its units again. See
                // OrderManager::getStockUpdateOnOrderStatusChange. This is the copy the admin and vendor
                // panels run, so the fix has to be here too or the panel keeps the defect.
                $takenUpAgain = $restoring ? null : $cameBack->unitsTakenUpAgain(line: $line);
                $units = $takenUpAgain ?? ($restoring
                    ? $cameBack->unitsForTheShelf(line: $line, status: $status, isFitForSale: $goodsAreFitForSale)
                    : max(0, (int) $detail['qty']));

                // A restore that puts nothing back must not take the line's claim with it: the flag said the
                // units were on the shelf while they were still with the customer, so the next re-open took
                // them off a second time and the shelf lost the line's quantity every cycle. Same as
                // OrderManager::getStockUpdateOnOrderStatusChange.
                if ($restoring && $units === 0) {
                    $this->orderDetail->where('id', $detail['id'])->update(['delivery_status' => $status]);

                    return;
                }

                $flipped = $this->orderDetail->where(['id' => $detail['id'], 'is_stock_decreased' => $fromFlag])
                    ->update(['is_stock_decreased' => $toFlag, 'delivery_status' => $status]);

                // A line whose goods were still waited for never gave its claim back: it only follows the status.
                if ($takenUpAgain !== null) {
                    $this->orderDetail->where('id', $detail['id'])->update(['delivery_status' => $status]);
                } elseif (!$flipped) {
                    return;
                }

                if (!$restoring) {
                    $budget->beginANewRoundOf([$line->id]);
                }

                $product = $this->product->where('id', $detail['product_id'])->lockForUpdate()->first();
                if (!$product) {
                    return;
                }

                if ($units === 0) {
                    return;   // a line of no units to re-take
                }

                // The options keep their own keys: see OrderManager::getStockUpdateOnOrderStatusChange.
                $type = $detail['variant'];
                $variations = [];
                foreach (json_decode($product['variation'], true) ?? [] as $key => $variation) {
                    if ($type == $variation['type']) {
                        $variation['qty'] = $restoring ? ($variation['qty'] + $units) : max(0, $variation['qty'] - $units);
                    }
                    $variations[$key] = $variation;
                }
                $this->product->where(['id' => $product['id']])->update(['variation' => json_encode($variations)]);

                if ($restoring) {
                    $this->product->where(['id' => $product['id']])->increment('current_stock', $units);
                } else {
                    $taken = $this->product->where('id', $product['id'])
                        ->where('current_stock', '>=', $units)
                        ->decrement('current_stock', $units);
                    if ($taken === 0) {
                        $this->product->where(['id' => $product['id']])->update(['current_stock' => 0]);
                    }
                }
                app(InventoryService::class)->recordWhatAStatusMoved(before: $product, orderId: $detail['order_id'], units: $units, status: $status, variant: $detail['variant']);
            });
        }

        return true;
    }

    /**
     * What a delivered order moves in the platform's and the shop's books.
     *
     * The whole of it lives in {@see DeliverySettlement}, which the seller APIs and the delivery man's app reach through
     * `OrderManager::getWalletManageOnOrderStatusChange()`. Kept as the name the admin and vendor panels already call.
     */
    public function manageWalletOnOrderStatusChange(object $order, string $receivedBy): bool
    {
        app(DeliverySettlement::class)->settle(order: $order, receivedBy: $receivedBy);

        return true;
    }

    public function getListWhereBetween(array $filters = [], ?string $selectColumn = null, ?string $whereBetween = null, array $whereBetweenFilters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        return $this->order->with($relations)->where($filters)
            ->when($selectColumn == 'order_amount', function ($query) {
                /*
                 * One query feeds all three of the admin dashboard's order charts and the caller picks its rows out of
                 * the one answer. The YEAR and WEEK charts add up whole groups; the MONTH chart looks a row up BY DAY.
                 *
                 * `day` used not to be one of the grouped expressions, so each date of a weekday shared one group:
                 * the month chart put that whole weekday's takings under one date and read zero on every other --
                 * 10.00 on Sunday the 4th and 30.00 on Sunday the 11th came back as 40.00 and 0.00. The month TOTAL
                 * was right, which is why nobody reported it. The same statement was also error 1055 on a server with
                 * ONLY_FULL_GROUP_BY, and the strict-SQL repair made it `MIN(DAY(created_at))` -- deterministic, and
                 * deliberately still wrong, because correcting a figure a reader is shown was the owner's to decide.
                 *
                 * Decided on 2026-11-30 (option 8A of docs/gcc/OPEN-FINANCIAL-DECISIONS.md): group by the day as well.
                 * Each date now carries its own takings. `DAY(created_at)` is a grouped expression, so the aggregate
                 * is gone and the statement is legal under strict mode for the plain reason rather than the clever
                 * one. The YEAR and WEEK charts are arithmetically unchanged -- they sum whole groups, and finer
                 * groups sum to the same figure.
                 */
                $query->select(
                    DB::raw('IFNULL(sum(order_amount),0) as sums'),
                    DB::raw('YEAR(created_at) year, MONTH(created_at) month,DAY(created_at) day,DAYNAME(created_at) day_of_week')
                );
            })
            ->whereBetween($whereBetween, $whereBetweenFilters)
            ->groupby('year', 'month', 'day', 'day_of_week')
            ->get();
    }

    public function getTopCustomerList(array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->order
            ->with($relations)
            ->where($filters)
            ->select('customer_id', DB::raw('COUNT(customer_id) as count'))
            ->whereHas('customer', function ($query) {
                $query->where('id', '!=', 0)->withoutTheTillsOwnAccount();
            })
            ->groupBy('customer_id')
            ->orderBy("count", 'desc');

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getTopVendorListByOrderReceived(array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->order
            ->with($relations)
            ->whereHas('seller', function ($query) {
                return $query;
            })
            ->where('seller_is', 'seller')
            ->select('seller_id', DB::raw('COUNT(id) as count'))
            ->groupBy('seller_id')
            ->orderBy("count", 'desc');

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends($filters);
    }

    public function getPreviousFirstOrderWhere(int $id, array $params = [], array $relations = []): ?Model
    {
        return $this->order->with($relations)->where($params)->where('id', '<', $id)
            ->orderBy('id', 'desc')->first();
    }

    public function getNextFirstOrderWhere(int $id, array $params = [], array $relations = []): ?Model
    {
        return $this->order->with($relations)->where($params)->where('id', '>', $id)
            ->orderBy('id', 'asc')->first();
    }

    private function narrowToTheKind(mixed $query, string $filterType): mixed
    {
        if ($filterType === 'POS') {
            return $query->where('order_type', 'POS');
        }
        if ($filterType === 'default_type') {
            return $query->where('order_type', 'default_type');
        }
        if (in_array($filterType, ['admin', 'seller'], true)) {
            return $query->whereHas('details', function ($query) use ($filterType) {
                $query->whereHas('product', function ($productQuery) use ($filterType) {
                    $productQuery->where('added_by', $filterType);
                });
            });
        }

        return $query;
    }

    private function narrowToTheWords(mixed $query, string $searchValue, ?int $servedBySeller): mixed
    {
        $keywords = explode(' ', trim($searchValue));

        return $query->where(function ($query) use ($keywords, $searchValue, $servedBySeller) {
            foreach ($keywords as $word) {
                $query->orWhere('id', 'like', "%{$word}%")
                    ->orWhere('order_status', 'like', "%{$word}%")
                    ->orWhere('transaction_ref', 'like', "%{$word}%");
            }
            $isNamedAsSearched = function ($cq) use ($keywords, $searchValue) {
                $cq->where(function ($inner) use ($keywords) {
                    foreach ($keywords as $word) {
                        $inner->orWhere('f_name', 'like', "%{$word}%")
                            ->orWhere('l_name', 'like', "%{$word}%")
                            ->orWhere('phone', 'like', "%{$word}%");
                    }
                })->orWhereRaw(
                    "CONCAT(f_name, ' ', l_name) LIKE ?",
                    ["%{$searchValue}%"]
                );
            };
            if (app(CustomersASellerMayServe::class)->searchesBuyersOnly(sellerId: $servedBySeller)) {
                $query->orWhere(fn ($order) => $order->where('is_guest', 0)->whereHas('customer', $isNamedAsSearched));
            } else {
                $query->orWhereHas('customer', $isNamedAsSearched);
            }
            $query->orWhereHas('seller.shop', function ($sq) use ($keywords) {
                foreach ($keywords as $word) {
                    $sq->where('name', 'like', "%{$word}%");
                }
            });
        });
    }
}
