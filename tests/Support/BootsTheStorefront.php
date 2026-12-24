<?php

namespace Tests\Support;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use ReflectionProperty;

/** The real boot of the application for a request of the website, over the tables it reads on top of {@see BuildsFulfillmentSchema}. */
trait BootsTheStorefront
{
    protected function bootForAWebRequestAt(string $url, array $server = []): void
    {
        app()->instance('request', Request::create(uri: $url, server: $server));
        Facade::clearResolvedInstance('request');
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

        (new AppServiceProvider($this->app))->boot();
    }

    /** What the boot of a storefront request reads on top of the core store tables. */
    protected function createTablesTheBootReads(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->text('comment')->nullable());
        Schema::create('publishing_houses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('digital_product_publishing_houses', function (Blueprint $table) {
            $table->id();
            $table->integer('publishing_house_id')->nullable();
            $table->integer('product_id')->nullable();
            $table->timestamps();
        });
        Schema::table('categories', fn (Blueprint $table) => $table->integer('priority')->default(0));
        Schema::create('business_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->longText('description')->nullable();
            $table->boolean('status')->default(true);
            $table->boolean('default_status')->default(false);
            $table->timestamps();
        });
        Schema::create('flash_deals', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('deal_type')->default('flash_deal');
            $table->boolean('status')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
        });
        Schema::create('flash_deal_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('flash_deal_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->timestamps();
        });
        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('addon_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->string('settings_type')->nullable();
            $table->integer('is_active')->default(1);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
        Schema::create('login_setups', function (Blueprint $table) {
            $table->id();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_clearance_setups', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(false);
            $table->date('duration_start_date')->nullable();
            $table->date('duration_end_date')->nullable();
            $table->string('offer_active_time')->nullable();
            $table->time('offer_active_range_start')->nullable();
            $table->time('offer_active_range_end')->nullable();
            $table->integer('shop_id')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_clearance_products', function (Blueprint $table) {
            $table->id();
            $table->string('added_by')->nullable();
            $table->boolean('is_active')->default(false);
            $table->integer('product_id')->nullable();
            $table->integer('setup_id')->nullable();
            $table->integer('shop_id')->nullable();
            $table->timestamps();
        });
        Schema::create('social_medias', function (Blueprint $table) {
            $table->id();
            $table->boolean('active_status')->default(true);
            $table->timestamps();
        });
        Schema::create('analytic_scripts', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('banner_type')->nullable();
            $table->string('theme')->nullable();
            $table->boolean('published')->default(true);
            $table->timestamps();
        });
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->boolean('status')->default(true);
            $table->integer('priority')->default(0);
            $table->timestamps();
        });
        Schema::create('robots_meta_contents', function (Blueprint $table) {
            $table->id();
            $table->string('page_name')->nullable();
            $table->timestamps();
        });
    }
}
