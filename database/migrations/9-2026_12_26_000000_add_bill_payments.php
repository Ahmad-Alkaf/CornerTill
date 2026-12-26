<?php

use App\Support\SaleValues;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales on credit: a customer can pay a bill later, in one or more payments.
 *
 * - `bill_payments` has the payments after the sale. The payment at the sale stays in
 *   bills.cashReceived (NULL: all paid digitally), so no old bill changes.
 * - `bills.total` is the amount that the customer had to pay, tax included. The database
 *   can then sum what is owed without a cent of difference to the receipt
 *   (App\Support\SaleValues::total). NULL means "not stored yet", as for taxPercent.
 * - `bills.paidAtSale` is the money for the bill on the day of the sale, without the change.
 *   An edit stores it, because the total is another one after it. NULL: never edited.
 * - `bills.editId` is the ID of the last edit: an edit that is sent again is not saved two
 *   times, and a page that shows the bill before the edit cannot overwrite it.
 * - The index lets the list, the unpaid bills, and the dashboard of a shop read only the
 *   index, and not each of its bills.
 *
 * The foreign key does not cascade: code that does not know this table (the old container
 * of a rolling deploy) cannot delete a bill that has payments.
 *
 * Safe to run again after a partial failure (MySQL DDL is not transactional). The file
 * name starts with "9-" so that it runs after the other bill migrations.
 */
return new class extends Migration
{
    private const INDEX = 'bills_sales_index';
    private const FOREIGN = 'bills_business_id_foreign';

    public function up(): void
    {
        // Each column, key, and index alone: a stop can come between any two statements.
        if (!Schema::hasColumn('bills', 'total'))
            Schema::table('bills', fn (Blueprint $table) => $table->decimal('total', 20, 2)->nullable()->after('cashReceived'));
        if (!Schema::hasColumn('bills', 'paidAtSale'))
            Schema::table('bills', fn (Blueprint $table) => $table->decimal('paidAtSale', 20, 2)->nullable()->after('total'));
        if (!Schema::hasColumn('bills', 'editId'))
            Schema::table('bills', fn (Blueprint $table) => $table->ulid('editId')->nullable()->after('paidAtSale'));

        if (!Schema::hasTable('bill_payments'))
            Schema::create('bill_payments', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->ulid('bill_id');
                $table->decimal('amount', 20, 2); // below 0: money that the shop gave back
                $table->string('method', 10); // cash, digital
                $table->timestamps();
            });
        if (Schema::getForeignKeys('bill_payments') === [])
            Schema::table('bill_payments', fn (Blueprint $table) => $table->foreign('bill_id')->references('id')->on('bills')->restrictOnDelete());
        if (!Schema::hasIndex('bill_payments', ['bill_id']))
            Schema::table('bill_payments', fn (Blueprint $table) => $table->index('bill_id'));
        if (!Schema::hasIndex('bill_payments', ['created_at']))
            Schema::table('bill_payments', fn (Blueprint $table) => $table->index('created_at'));

        SaleValues::fillMissing();

        // After the fill: it changes the total of each bill.
        if (!Schema::hasIndex('bills', self::INDEX))
            Schema::table('bills', fn (Blueprint $table) => $table->index(['business_id', 'created_at', 'cashReceived', 'total', 'paidAtSale'], self::INDEX));
    }

    /** The payments after the sale are lost. */
    public function down(): void
    {
        Schema::dropIfExists('bill_payments');
        // MySQL removed its own index of the foreign key when the new index came: put it back first.
        if (Schema::getConnection()->getDriverName() === 'mysql' && !Schema::hasIndex('bills', self::FOREIGN))
            Schema::table('bills', fn (Blueprint $table) => $table->index('business_id', self::FOREIGN));
        if (Schema::hasIndex('bills', self::INDEX))
            Schema::table('bills', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        foreach (['total', 'paidAtSale', 'editId'] as $column)
            if (Schema::hasColumn('bills', $column))
                Schema::table('bills', fn (Blueprint $table) => $table->dropColumn($column));
    }
};
