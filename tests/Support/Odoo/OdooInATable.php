<?php

namespace Tests\Support\Odoo;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The same Odoo for several processes at once: its partners are rows, and a second one of the same reference is a second row that a test can count. */
class OdooInATable extends OdooInMemory
{
    public const TABLE = 'test_odoo_partners';

    public static function build(): void
    {
        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->longText('held')->nullable();
        });
    }

    protected function answer(Request $request): mixed
    {
        $this->records['res.partner'] = DB::table(self::TABLE)->whereNotNull('held')->pluck('held', 'id')->map(static fn (string $held): array => json_decode($held, true))->all();

        return parent::answer($request);
    }

    public function put(string $model, array $values, ?int $id = null): int
    {
        $id = parent::put($model, $values, $id);
        DB::table(self::TABLE)->where('id', $id)->update(['held' => json_encode($this->records[$model][$id])]);

        return $id;
    }

    protected function nextId(): int
    {
        return DB::table(self::TABLE)->insertGetId([]);
    }
}
