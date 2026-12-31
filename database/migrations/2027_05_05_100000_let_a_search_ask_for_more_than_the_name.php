<?php

use App\Jobs\RebuildProductSearchIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a product is also looked for by: its brand, its categories, its tags, its code and barcode, and its name in the other languages.
 *
 * Empty until the product is indexed again, which is asked of the queue here, and a search reads the old columns until then. The full-text index is for MySQL and MariaDB,
 * which find a word in it without reading every row; SQLite has none and reads the rows.
 */
return new class extends Migration
{
    private const TABLE = 'product_search_index';

    private const FULLTEXT = 'psi_words_fulltext';

    private const TAGS = 'product_tag_product_id_index';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, 'words_normalized')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->text('words_normalized')->nullable()->after('name_normalized');
            });
        }

        if (Schema::hasTable(self::TABLE) && !Schema::hasIndex(self::TABLE, self::FULLTEXT) && $this->findsWordsByIndex()) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->fullText(['name_normalized', 'words_normalized', 'text_normalized'], self::FULLTEXT);
            });
        }

        if (Schema::hasTable('product_tag') && !Schema::hasIndex('product_tag', ['product_id'])) {
            Schema::table('product_tag', static function (Blueprint $table): void {
                $table->index('product_id', self::TAGS);
            });
        }

        if (Schema::hasTable(self::TABLE) && Schema::hasTable('products') && DB::table('products')->exists()) {
            rescue(static fn () => RebuildProductSearchIndex::dispatch());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_tag') && Schema::hasIndex('product_tag', self::TAGS)) {
            Schema::table('product_tag', static function (Blueprint $table): void {
                $table->dropIndex(self::TAGS);
            });
        }

        if (Schema::hasTable(self::TABLE) && Schema::hasIndex(self::TABLE, self::FULLTEXT)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropFullText(self::FULLTEXT);
            });
        }

        if (Schema::hasColumn(self::TABLE, 'words_normalized')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropColumn('words_normalized');
            });
        }
    }

    private function findsWordsByIndex(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
