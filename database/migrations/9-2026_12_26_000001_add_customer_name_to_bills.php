<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An optional customer name on a bill that is not paid yet.
 *
 * - `bills.customerName` is the name as the shop wrote it, and `bills.customerKey` the same
 *   name for a comparison (App\Support\CustomerName).
 * - Both columns are INVISIBLE in MySQL: SELECT * does not read them. Only the accounts of
 *   the business can see a name, and the receipt page of an older version (the old container
 *   of a rolling deploy, or a rollback) sends the complete row of the bill to each visitor.
 *   So a query must ask for the name (Bill::scopeWithCustomerName, Bill::readCustomerName).
 * - The key has a binary collation: for the default collation, all emoji are equal.
 *
 * Safe to run again after a partial failure (MySQL DDL is not transactional).
 */
return new class extends Migration
{
    private const INDEX = 'bills_customer_index';

    public function up(): void
    {
        if (!Schema::hasColumn('bills', 'customerName'))
            Schema::table('bills', fn (Blueprint $table) => $table->string('customerName', 100)->nullable()->invisible());
        if (!Schema::hasColumn('bills', 'customerKey'))
            Schema::table('bills', function (Blueprint $table) {
                $key = $table->string('customerKey', 100)->nullable()->invisible();
                if (Schema::getConnection()->getDriverName() === 'mysql')
                    $key->collation('utf8mb4_bin');
            });
        if (!Schema::hasIndex('bills', self::INDEX))
            Schema::table('bills', fn (Blueprint $table) => $table->index(['business_id', 'customerKey'], self::INDEX));
    }

    /** The names are lost. */
    public function down(): void
    {
        if (Schema::hasIndex('bills', self::INDEX))
            Schema::table('bills', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        foreach (['customerName', 'customerKey'] as $column)
            if (Schema::hasColumn('bills', $column))
                Schema::table('bills', fn (Blueprint $table) => $table->dropColumn($column));
    }
};
