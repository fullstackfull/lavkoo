<?php

namespace Tests\Unit\Architecture;

use Tests\Support\FeaturePreservation;
use Tests\Support\PageInventory;
use Tests\Support\RouteInventory;
use Tests\TestCase;

/**
 * The redesign of the panels and the shop moves controls and loses none.
 *
 * The owner's instruction is that no button, menu, field, filter, setting, report, tab or action goes without their word, not even an old
 * one and not one that the demo data leaves empty. A page can only be looked at in the state it happens to be in, so what stood on every
 * page before the first change is committed as a baseline and compared here with the templates in hand ({@see PageInventory} says what is
 * read and what cannot be). The routes are compared with the middleware they are declared with: a panel address that lost its permission
 * still answers, and nothing else would say so.
 *
 * When this fails, put the control back. If the owner agreed that it goes, or it was replaced by another that does the same, write the
 * line it names below with the reason.
 */
final class TheRedesignLosesNoFunctionTest extends TestCase
{
    /** @var array<string, string> "page :: what is gone" => why, and what does its work now */
    private const GONE_ON_PURPOSE = [
        'resources/themes/default/web-views/pages/help-topics.blade.php :: opens #collapseTwo{{ $helps[$i][\'id\'] }}' => 'every question still opens its answer; the two columns are one list, so the target is written with $help',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-file' => 'it stands on the page still; the script that uses it is now media.js, which finds it by its bare name',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-media' => 'it stands on the page still; the script that uses it is now media.js, which finds it by its bare name',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-media-grid' => 'it stands on the page still; the script that uses it is now media.js, which finds it by its bare name',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-delete' => 'media.js reads the address from the data of the page (data.urls); the attribute still stands and nothing reads it',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-library' => 'media.js reads the address from the data of the page (data.urls); the attribute still stands and nothing reads it',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-upload' => 'media.js reads the address from the data of the page (data.urls); the attribute still stands and nothing reads it',
        'resources/views/admin-views/theme/partials/_storefront-field.blade.php :: the whole page' => 'a new theme is made for the storefront chosen at the top of the theme page, so the form does not ask for it a second time',
        'resources/views/theme-sections/types/banner_strip.blade.php :: address {{ $image ?: $placeholder }}' => 'the picture is drawn by one partial for every section (partials/picture), which also carries the frame, the phone and the dark picture',
        'resources/views/theme-sections/types/coupon_strip.blade.php :: when $coupon->discount_type === \'percent\'' => 'the condition reads both words a coupon stores for a percentage',
        'resources/views/theme-sections/types/hero_banner.blade.php :: when $picture = ExperienceStyles::picture(card: $slide, section: $settings)' => 'the picture is drawn by one partial for every section (partials/picture), which also carries the frame, the phone and the dark picture',
        'resources/views/theme-sections/types/split_banner.blade.php :: .ml-split' => 'signature.js marks what enters by [data-lk-enter]; the class still stands on the panel',
        'resources/views/theme-sections/types/split_banner.blade.php :: when $picture = ExperienceStyles::picture(card: $card, section: $settings)' => 'the picture is drawn by one partial for every section (partials/picture), which also carries the frame, the phone and the dark picture',
        'resources/views/theme-sections/types/store_banner.blade.php :: .ml-split' => 'signature.js marks what enters by [data-lk-enter]; the class still stands on the panel',
        'resources/views/theme-sections/types/store_banner.blade.php :: address {{ $image ?: $placeholder }}' => 'the picture is drawn by one partial for every section (partials/picture), which also carries the frame, the phone and the dark picture',
        'resources/views/theme-sections/types/store_banner.blade.php :: when $picture = ExperienceStyles::picture(card: $slide, section: $settings)' => 'the picture is drawn by one partial for every section (partials/picture), which also carries the frame, the phone and the dark picture',
        'resources/views/admin-views/report/admin-earning.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/report/order-index.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/report/seller-earning.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/system/dashboard.blade.php :: .apex-legends' => 'the legend of the users chart is a list of names and numbers, coloured by the stylesheet',
        'resources/views/admin-views/system/dashboard.blade.php :: .get-view-by-onclick' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/admin-views/system/dashboard.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/system/dashboard.blade.php :: data-link' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/admin-views/transaction/order-list.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-file' => 'the picture manager of the studio stands in partials/_studio-media, opened from every picture field; its own script takes the element by its id',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-media' => 'the picture manager of the studio stands in partials/_studio-media, opened from every picture field; its own script takes the element by its id',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-media-grid' => 'the picture manager of the studio stands in partials/_studio-media, opened from every picture field; its own script takes the element by its id',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-delete' => 'the picture manager reads the same address from the data of the studio (partials/_studio-data)',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-library' => 'the picture manager reads the same address from the data of the studio (partials/_studio-data)',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-upload' => 'the picture manager reads the same address from the data of the studio (partials/_studio-data)',
        'resources/views/admin-views/theme/partials/_storefront-field.blade.php :: the whole page' => 'a new theme is made for the market chosen at the top of the page of themes, which is the one its list shows',
        'resources/views/theme-sections/types/banner_strip.blade.php :: address {{ $image ?: $placeholder }}' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/theme-sections/types/coupon_strip.blade.php :: when $coupon->discount_type === \'percent\'' => 'the condition is kept and also knows `percentage`, the word the coupon form stores, so a percentage coupon reads as one',
        'resources/views/theme-sections/types/hero_banner.blade.php :: when $picture = ExperienceStyles::picture(card: $slide, section: $settings)' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/theme-sections/types/split_banner.blade.php :: .ml-split' => 'the class is still on the banner; the script moved it into view by that name and now moves the section it stands in',
        'resources/views/theme-sections/types/split_banner.blade.php :: when $picture = ExperienceStyles::picture(card: $card, section: $settings)' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/theme-sections/types/store_banner.blade.php :: .ml-split' => 'the class is still on the banner; the script moved it into view by that name and now moves the section it stands in',
        'resources/views/theme-sections/types/store_banner.blade.php :: address {{ $image ?: $placeholder }}' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/theme-sections/types/store_banner.blade.php :: when $picture = ExperienceStyles::picture(card: $slide, section: $settings)' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: .title' => 'the slogan beside the form is written by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: address {{ dynamicAsset(path: ' => 'the picture behind the slogan is the monogram, drawn by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: when $web_config[\'primary_color\']' => 'the colours of the pages of entry are those of the panels',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php :: .title' => 'the slogan beside the form is written by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php :: address {{ dynamicAsset(path: ' => 'the picture behind the slogan is the monogram, drawn by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php :: when $web_config[\'primary_color\']' => 'the colours of the pages of entry are those of the panels',
        'resources/views/vendor-views/dashboard/index.blade.php :: .get-view-by-onclick' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/vendor-views/dashboard/index.blade.php :: data-link' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/vendor-views/order/list.blade.php :: when $status ==\'failed\'' => 'the title of the page is written in one expression with the same words for the same status',
        'resources/views/vendor-views/order/list.blade.php :: when $status ==\'processing\'' => 'the title of the page is written in one expression with the same words for the same status',
    ];

    /** @var array<string, string> a line of the route baseline => why it is gone or guarded differently */
    private const ROUTES_CHANGED_ON_PURPOSE = [
    ];

    public function test_no_page_loses_a_control(): void
    {
        $lost = PageInventory::lost(before: FeaturePreservation::pagesBefore(), now: PageInventory::of(root: base_path()));

        $this->assertSame([], array_values(array_diff($lost, array_keys(self::GONE_ON_PURPOSE))), 'a page can do less than before the redesign');
        $this->assertSame([], array_values(array_diff(array_keys(self::GONE_ON_PURPOSE), $lost)), 'declared as gone and still there; take it off the list');
    }

    public function test_no_route_is_lost_or_guarded_differently(): void
    {
        $lost = array_values(array_diff(FeaturePreservation::routesBefore(), RouteInventory::lines()));

        $this->assertSame([], array_values(array_diff($lost, array_keys(self::ROUTES_CHANGED_ON_PURPOSE))), 'a route is gone, renamed or has other middleware');
    }

    public function test_the_baseline_is_the_whole_of_the_panels_and_the_shop(): void
    {
        $before = FeaturePreservation::pagesBefore();
        $orders = PageInventory::holds(inventory: $before, page: 'resources/views/admin-views/order/list.blade.php');

        $this->assertGreaterThan(1500, count($before));
        $this->assertGreaterThan(2400, count(FeaturePreservation::routesBefore()));
        foreach (['route admin.orders.export-excel', 'route admin.orders.bulk-status', 'field payment_status[]', 'opens #offcanvasOrderFilter', '#from_date'] as $control) {
            $this->assertContains($control, $orders);
        }
    }

    public function test_a_control_that_moves_within_its_page_is_kept_and_one_that_goes_is_named(): void
    {
        $page = 'resources/views/admin-views/a.blade.php';
        $part = 'resources/views/admin-views/partials/b.blade.php';
        $before = [$page => ['in' => [$part], 'has' => ['field name']], $part => ['in' => [], 'has' => ['route admin.a.export']]];

        $this->assertSame([], PageInventory::lost(before: $before, now: [$page => ['in' => [], 'has' => ['field name', 'route admin.a.export']]]));
        $this->assertSame(
            [$page . ' :: route admin.a.export'],
            PageInventory::lost(before: $before, now: [$page => ['in' => [], 'has' => ['field name']], $part => $before[$part]]),
        );
        $this->assertSame([$page . ' :: the whole page'], PageInventory::lost(before: $before, now: [$part => $before[$part]]));
    }

    public function test_the_matrix_has_a_line_for_every_page(): void
    {
        $matrix = (string) file_get_contents(base_path(FeaturePreservation::MATRIX));

        foreach (PageInventory::pages(FeaturePreservation::pagesBefore()) as $page) {
            $this->assertStringContainsString('| `' . str_replace(['resources/views/', 'resources/themes/default/', '.blade.php'], '', $page) . '` |', $matrix);
        }
    }
}
