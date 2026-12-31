<?php

use App\Models\Redirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rule a renamed category left behind was written away from `/products?category_id=<word>`, an address no page of the shop has, so the
 * old address of the category went on answering nothing. Such a rule is given the address a category has, `/category/<word>`.
 *
 * Only the rules the system made are changed, and only in the form it made them in: a rule a person wrote stays as it stands. A category
 * whose old address already has a rule in the same market keeps that one, and the rule that never worked stays beside it.
 */
return new class extends Migration {
    private const OLD_FORM = '/products?category_id=';

    private const NEW_FORM = '/category/';

    public function up(): void
    {
        $this->rewrite(from: self::OLD_FORM, to: self::NEW_FORM);
    }

    public function down(): void
    {
        $this->rewrite(from: self::NEW_FORM, to: self::OLD_FORM);
    }

    private function rewrite(string $from, string $to): void
    {
        if (!Schema::hasTable('redirects')) {
            return;
        }

        $byMarket = Schema::hasColumn('redirects', 'storefront_country');
        $rules = DB::table('redirects')->where('created_by_type', 'system')->where('from_path', 'like', $from . '%')->where('to_path', 'like', $from . '%')->orderBy('id')->get();

        foreach ($rules as $rule) {
            $source = $to . substr($rule->from_path, strlen($from));
            $taken = DB::table('redirects')->where('from_path', $source)->when($byMarket, fn ($rows) => $rows->where('storefront_country', $rule->storefront_country))->exists();

            if (!$taken) {
                DB::table('redirects')->where('id', $rule->id)->update(['from_path' => $source, 'to_path' => $to . substr($rule->to_path, strlen($from))]);
            }
        }

        Cache::forget(Redirect::ACTIVE_CACHE_KEY);
    }
};
