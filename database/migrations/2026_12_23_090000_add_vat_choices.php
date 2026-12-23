<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** VAT per programme, and the VAT rate each order was charged at. Safe to run again. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courses', 'vat_mode')) {
            Schema::table('courses', fn (Blueprint $t) => $t->string('vat_mode', 12)->nullable()->after('price_cents')); // empty = the website setting
        }
        if (! Schema::hasColumn('orders', 'vat_rate')) {
            Schema::table('orders', fn (Blueprint $t) => $t->decimal('vat_rate', 5, 2)->nullable()->after('vat_cents'));
        }
        if (! Schema::hasColumn('orders', 'vat_added_cents')) {
            Schema::table('orders', fn (Blueprint $t) => $t->integer('vat_added_cents')->default(0)->after('vat_rate')); // VAT added on top of the prices
        }
    }

    public function down(): void
    {
        foreach (['courses' => ['vat_mode'], 'orders' => ['vat_rate', 'vat_added_cents']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};
