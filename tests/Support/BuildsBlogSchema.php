<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The four tables of `Modules/Blog`, in production's own shape.
 *
 * Two test classes declared these inline and disagreed about five of them, which is how the pair came to be read side by side:
 * `blog_categories.name`, `blogs.readable_id` and `blog_translations.locale` were nullable in one copy and NOT NULL in the other,
 * and `blog_translations.key` and `.is_draft` the other way about. ae8d685b corrected one copy against the migrations and left the
 * other, which the nullability census carried as an allowance of five rather than a fix. One declaration now serves both, so there
 * is nothing left for a third copy to disagree with.
 *
 * Reading the shape off `Modules/Blog/database/migrations/` is what {@see ColumnTypeFidelity} does too: the installation dump is not
 * in this repository, so the four create migrations are the whole of what the platform declares, and there is no ALTER on any of
 * them. Two differences from the copies this replaces are therefore corrections rather than preferences:
 *
 *   - `blog_categories.slug` is `mediumText` NOT NULL with no default, and neither copy declared it at all. A column MySQL would
 *     refuse to leave empty is one a fixture must state, or a test writes a row the live database rejects -- the #209 family.
 *   - `blog_categories.priority` is in neither migration. "Priority" in this module is the `blog_category_list_priority` business
 *     setting that `BlogCategoryTrait::getPriorityWiseBlogCategoryQuery()` reads, not a column, and nothing in the module names one.
 *
 * `blog_seos` is declared whole here. The copies carried `id`, `blog_id` and the timestamps, which is enough to satisfy a foreign
 * read and not enough to write the row `BlogController::getBlogSeoData()` builds.
 */
trait BuildsBlogSchema
{
    /** @see \Modules\Blog\database\migrations (2024_12_26_210457, 2024_12_26_210615, 2025_01_02_180849, 2025_01_12_104824) */
    protected function buildBlogSchema(): void
    {
        Schema::create('blog_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->mediumText('slug');
            $table->tinyInteger('status')->default(1);
            $table->integer('click_count')->default(0);
            $table->timestamps();
        });
        Schema::create('blogs', function (Blueprint $table): void {
            $table->id();
            $table->mediumText('slug');
            $table->string('readable_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('writer')->nullable();
            $table->string('title');
            $table->longText('description');
            $table->string('image')->nullable();
            $table->string('image_storage_type', 15)->default('public')->nullable();
            $table->string('draft_image')->nullable();
            $table->string('draft_image_storage_type', 15)->default('public')->nullable();
            $table->datetime('publish_date')->default(now());
            $table->tinyInteger('is_published')->default(0);
            $table->tinyInteger('status')->default(0);
            $table->tinyInteger('is_draft')->default(0);
            $table->text('draft_data')->nullable();
            $table->integer('click_count')->default(0);
            $table->timestamps();
        });
        Schema::create('blog_translations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('translation_type');
            $table->unsignedBigInteger('translation_id')->index();
            $table->string('locale')->index();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
            $table->tinyInteger('is_draft')->default(0)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
        Schema::create('blog_seos', function (Blueprint $table): void {
            $table->id();
            $table->integer('blog_id');
            $table->string('title')->nullable();
            $table->string('description')->nullable();
            $table->string('index')->nullable();
            $table->string('no_follow')->nullable();
            $table->string('no_image_index')->nullable();
            $table->string('no_archive')->nullable();
            $table->string('no_snippet')->nullable();
            $table->string('max_snippet')->nullable();
            $table->string('max_snippet_value')->nullable();
            $table->string('max_video_preview')->nullable();
            $table->string('max_video_preview_value')->nullable();
            $table->string('max_image_preview')->nullable();
            $table->string('max_image_preview_value')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();
        });
    }

    protected function dropBlogSchema(): void
    {
        Schema::dropIfExists('blog_seos');
        Schema::dropIfExists('blog_translations');
        Schema::dropIfExists('blogs');
        Schema::dropIfExists('blog_categories');
    }

    /** A post, stated whole: every column production refuses to leave empty is given a value here rather than by a default. */
    protected function insertBlogPost(
        string  $slug,
        int     $status,
        int     $isPublished,
        string  $title,
        ?string $draftData = null,
        ?int    $categoryId = null,
        int     $isDraft = 0,
        ?string $image = null,
        ?string $draftImage = null,
    ): int
    {
        return DB::table('blogs')->insertGetId([
            'slug' => $slug,
            'readable_id' => $slug,
            'category_id' => $categoryId,
            'writer' => 'Writer',
            'title' => $title,
            'description' => '<p>Live body</p>',
            'image' => $image,
            'draft_image' => $draftImage,
            'publish_date' => now()->subDay(),
            'is_published' => $isPublished,
            'status' => $status,
            'is_draft' => $isDraft,
            'draft_data' => $draftData,
            'click_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function insertBlogCategory(int $id, string $name, int $status = 1): void
    {
        DB::table('blog_categories')->insert([
            'id' => $id,
            'name' => $name,
            'slug' => str_replace(' ', '-', strtolower($name)),
            'status' => $status,
            'click_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
