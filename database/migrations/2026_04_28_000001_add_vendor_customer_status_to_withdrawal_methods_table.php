<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['vendor_status' => 'is_active', 'customer_status' => 'vendor_status'] as $column => $previous) {
            if (!Schema::hasColumn('withdrawal_methods', $column)) {
                Schema::table('withdrawal_methods', static function (Blueprint $table) use ($column, $previous): void {
                    $table->tinyInteger($column)->default(0)->after($previous);
                });
            }
        }
    }

    public function down(): void
    {
        Schema::table('withdrawal_methods', function (Blueprint $table) {
            $table->dropColumn(['vendor_status', 'customer_status']);
        });
    }
};
