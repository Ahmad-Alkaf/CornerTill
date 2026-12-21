<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The money columns had the default size, decimal(8, 2):
 *
 * - A price or a cash amount of 1,000,000 or more (Iraqi dinar, Lebanese pound,
 *   and other currencies with large amounts) gave a server error, but the
 *   validation permits 999,999,999.
 * - A price that the owner entered with the tax included (12.00 at 15%) is kept
 *   without the tax: 10.434782.... With 2 decimals it became 10.43, and the
 *   checkout and the receipt showed 11.99. With 4 decimals they show 12.00.
 * - A tax rate such as 7.5% (0.075) became 8% (0.08).
 *
 * The new sizes: unit prices decimal(13, 4), the cash received decimal(11, 2),
 * and the tax rate of the business decimal(8, 4), the same as bills.taxPercent.
 * The run order is the file name: this file runs after the migrations that make
 * the tables (6-, 7-, 8-, 9-2026_11_13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->decimal('price', 13, 4)->nullable()->change());
        Schema::table('bill_details', fn (Blueprint $table) => $table->decimal('price', 13, 4)->nullable()->change());
        Schema::table('bills', fn (Blueprint $table) => $table->decimal('cashReceived', 11, 2)->nullable()->change());
        Schema::table('business', fn (Blueprint $table) => $table->decimal('taxPercent', 8, 4)->change());
    }

    /**
     * Back to the old sizes. The values are rounded to 2 decimals, and a value of
     * 1,000,000 or more stops the rollback on MySQL (out of range).
     */
    public function down(): void
    {
        Schema::table('business', fn (Blueprint $table) => $table->decimal('taxPercent')->change());
        Schema::table('bills', fn (Blueprint $table) => $table->decimal('cashReceived')->nullable()->change());
        Schema::table('bill_details', fn (Blueprint $table) => $table->decimal('price', 12, 2)->nullable()->change());
        Schema::table('products', fn (Blueprint $table) => $table->decimal('price')->nullable()->change());
    }
};
