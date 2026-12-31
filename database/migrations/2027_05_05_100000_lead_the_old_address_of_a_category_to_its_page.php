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
        foreach ($this->rulesReadingAnew(from: self::OLD_FORM, to: self::NEW_FORM) as $rule => $addresses) {
            DB::table('redirects')->where('id', $rule)->update($addresses);
        }

        Cache::forget(Redirect::ACTIVE_CACHE_KEY);
    }

    public function down(): void
    {
        foreach ($this->rulesReadingAnew(from: self::NEW_FORM, to: self::OLD_FORM) as $rule => $addresses) {
            DB::table('redirects')->where('id', $rule)->update($addresses);
        }

        Cache::forget(Redirect::ACTIVE_CACHE_KEY);
    }

    /** @return array<int, array{from_path: string, to_path: string}> the rules the system made in one form, by their number, with both addresses in the other */
    private function rulesReadingAnew(string $from, string $to): array
    {
        if (!Schema::hasTable('redirects')) {
            return [];
        }

        $byMarket = Schema::hasColumn('redirects', 'storefront_country');
        $rules = DB::table('redirects')->where('created_by_type', 'system')->where('from_path', 'like', $from . '%')->where('to_path', 'like', $from . '%')->orderBy('id')->get();
        $anew = [];
        $given = [];

        foreach ($rules as $rule) {
            $source = $to . substr($rule->from_path, strlen($from));
            $place = ($rule->storefront_country ?? '') . $source;
            $isTaken = isset($given[$place])
                || DB::table('redirects')->where('from_path', $source)->when($byMarket, static fn ($rows) => $rows->where('storefront_country', $rule->storefront_country))->exists();

            if (!$isTaken) {
                $given[$place] = true;
                $anew[$rule->id] = ['from_path' => $source, 'to_path' => $to . substr($rule->to_path, strlen($from))];
            }
        }

        return $anew;
    }
};
