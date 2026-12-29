<?php

namespace App\Packages\AdvanceSearch\Traits;

use App\Models\Brand;
use App\Models\BusinessPage;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Coupon;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\User;
use App\Packages\AdvanceSearch\FoundRow;
use Modules\Auction\app\Models\AuctionProduct;
use Modules\Blog\app\Models\Blog;

trait ModelsWithRoutesTrait
{
    /**
     * The kinds of row the search looks through, by the name of the group their hits come back in.
     *
     * `column` is asked for the typed words, `whole` only for a value that equals what was typed, and `names` are the keys of the row in the
     * table of translations, so that a thing is found by its name in every language. `through` are the rows that lead to the one looked for:
     * a vendor is found by the name of their shop and a customer by the number of an order of theirs. `page` opens one row and `list` is the
     * page of its kind, whose own search field is `asks`; what stands in braces is read from the row ({@see FoundRow}).
     *
     * @return array<string, array<string, mixed>>
     */
    public function getModels(): array
    {
        $models = [
            'users' => [
                'model' => User::class,
                'column' => ['name', 'f_name', 'l_name', 'phone', 'email'],
                'through' => [['model' => Order::class, 'leads_by' => 'customer_id', 'whole' => ['id', 'order_group_id'], 'only' => ['is_guest' => 0]]],
                'page' => 'admin/customer/view/{id}',
                'list' => 'admin/customer/list',
                'list_name' => 'customer_List',
            ],
            'sellers' => [
                'model' => Seller::class,
                'column' => ['f_name', 'l_name', 'phone', 'email'],
                'through' => [['model' => Shop::class, 'leads_by' => 'seller_id', 'column' => ['name'], 'names' => ['name']]],
                'page' => 'admin/vendors/view/{id}',
                'list' => 'admin/vendors/list',
                'list_name' => 'vendor_List',
            ],
            'categories' => [
                'model' => Category::class,
                'column' => ['name', 'slug'],
                'names' => ['name'],
                'page' => null,
                'list' => 'admin/{level}/view',
            ],
            'brands' => [
                'model' => Brand::class,
                'column' => ['name'],
                'names' => ['name'],
                'page' => 'admin/brand/update/{id}',
                'list' => 'admin/brand/list',
                'list_name' => 'brand_List',
            ],
            'coupons' => [
                'model' => Coupon::class,
                'column' => ['title', 'code'],
                'page' => 'admin/coupon/update/{id}',
                'list' => 'admin/coupon/add',
                'list_name' => 'coupon_list',
            ],
            'products' => [
                'model' => Product::class,
                'column' => ['name', 'slug', 'code', 'meta_title', 'meta_description'],
                'names' => ['name'],
                'page' => 'admin/products/view/{panel}/{id}',
                'list' => 'admin/products/list/{panel}',
            ],
            'blogs' => [
                'model' => Blog::class,
                'column' => ['title', 'slug'],
                'page' => 'admin/blog/edit?id={id}',
                'list' => 'admin/blog/view',
                'list_name' => 'blog_list',
            ],
            'delivery_men' => [
                'model' => DeliveryMan::class,
                'column' => ['f_name', 'l_name', 'phone'],
                'page' => 'admin/delivery-man/earning-statement-overview/{id}',
                'list' => 'admin/delivery-man/list',
                'list_name' => 'delivery_men',
            ],
            'orders' => [
                'model' => Order::class,
                'column' => ['order_group_id'],
                'whole' => ['order_amount', 'payment_status', 'order_status'],
                'page' => 'admin/orders/details/{id}',
                'list' => 'admin/orders/list/all',
                'list_name' => 'order_List',
            ],
            'refund_requests' => [
                'model' => RefundRequest::class,
                'column' => ['refund_reason'],
                'whole' => ['status', 'order_id'],
                'page' => 'admin/refund-section/refund/details/{id}',
                'list' => 'admin/refund-section/refund/list/{status}',
            ],
            'contacts' => [
                'model' => Contact::class,
                'column' => ['name', 'email', 'subject', 'message'],
                'page' => 'admin/contact/view/{id}',
                'list' => 'admin/contact/list',
                'list_name' => 'messages',
            ],
            'subscriptions' => [
                'model' => Subscription::class,
                'column' => ['email'],
                'page' => null,
                'list' => 'admin/customer/subscriber-list',
                'list_name' => 'subscribers',
            ],
            'business_pages' => [
                'model' => BusinessPage::class,
                'column' => ['title', 'slug'],
                'page' => 'admin/pages-and-media/update?slug={slug}',
                'list' => 'admin/pages-and-media/list',
                'list_name' => 'business_pages',
                'asks' => 'search',
            ],
        ];

        if (getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            $models['auctions'] = [
                'model' => AuctionProduct::class,
                'column' => ['name'],
                'page' => 'admin/auction/products/view?id={id}',
                'list' => null,
                'list_name' => null,
            ];
        }

        return $models;
    }
}
