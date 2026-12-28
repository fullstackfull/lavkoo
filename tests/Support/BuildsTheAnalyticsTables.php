<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The tables the visits are written down in, for a test that reads them. */
trait BuildsTheAnalyticsTables
{
    /** The columns the rollup and the reading name. The real tables come with the platform's own database, which is not in the repository. */
    private function buildTheAnalyticsTables(): void
    {
        $this->tearDownTheAnalyticsTables();

        Schema::create('analytics_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 48);
            $table->string('category', 24)->nullable();
            $table->string('channel', 8)->nullable();
            $table->string('visitor_id', 64)->nullable();
            $table->string('session_id', 64)->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('entity_type', 24)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->string('path')->nullable();
            $table->decimal('value', 24, 4)->nullable();
            $table->string('currency', 16)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_internal')->default(false);
            $table->dateTime('occurred_at');
        });
        Schema::create('analytics_sessions', static function (Blueprint $table): void {
            $table->id();
            $table->string('session_id', 64);
            $table->string('visitor_id', 64);
            $table->unsignedBigInteger('campaign_id')->nullable();
            foreach (['source', 'medium', 'campaign', 'device', 'device_type', 'os', 'browser', 'country', 'language', 'app_version', 'landing_path', 'exit_path', 'attribution_basis', 'identity_basis', 'channel'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['is_new_visitor', 'is_bounce', 'is_engaged', 'is_bot', 'is_internal'] as $column) {
                $table->boolean($column)->default(false);
            }
            foreach (['pageviews', 'events', 'duration_seconds', 'cart_adds', 'checkouts', 'orders'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->decimal('revenue', 24, 4)->default(0);
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('last_activity_at')->nullable();
        });
        Schema::create('analytics_daily', static function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('dimension', 32);
            $table->string('dimension_key', 191);
            foreach (['sessions', 'visitors', 'new_visitors', 'pageviews', 'events', 'bounces', 'engaged_sessions', 'duration_seconds', 'cart_adds', 'checkouts', 'orders'] as $column) {
                $table->unsignedInteger($column)->nullable();
            }
            $table->decimal('revenue', 24, 4)->default(0);
            $table->dateTime('computed_at')->nullable();
        });
        Schema::create('analytics_visitors', static function (Blueprint $table): void {
            $table->id();
            $table->string('visitor_id', 64);
            $table->decimal('revenue', 24, 4)->default(0);
        });
        Schema::create('analytics_campaigns', static function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('analytics_health', static function (Blueprint $table): void {
            $table->id();
            $table->string('signal', 48)->unique();
            $table->unsignedInteger('count')->default(0);
            $table->string('detail')->nullable();
            $table->dateTime('occurred_at')->nullable();
            $table->timestamps();
        });
    }

    private function tearDownTheAnalyticsTables(): void
    {
        array_map(Schema::dropIfExists(...), ['analytics_events', 'analytics_daily', 'analytics_sessions', 'analytics_visitors', 'analytics_campaigns', 'analytics_health']);
    }
}
