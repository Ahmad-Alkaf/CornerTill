<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sign-up form asks only for the business name. The city, address, and phone
 * are optional, and the owner adds them later in the business settings.
 * The unique index of `phone` stays: it permits more than one NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business', function (Blueprint $table) {
            $table->string('city', 50)->nullable()->change();
            $table->string('address')->nullable()->change();
            $table->string('phone', 15)->nullable()->change();
        });
    }

    /**
     * Back to required columns. An empty value replaces NULL; a business with no
     * phone gets the end of its ID, because the phone must be unique.
     */
    public function down(): void
    {
        DB::table('business')->whereNull('city')->update(['city' => '']);
        DB::table('business')->whereNull('address')->update(['address' => '']);
        DB::table('business')->whereNull('phone')->update(['phone' => DB::raw('SUBSTR(id, -15)')]);

        Schema::table('business', function (Blueprint $table) {
            $table->string('city', 50)->nullable(false)->change();
            $table->string('address')->nullable(false)->change();
            $table->string('phone', 15)->nullable(false)->change();
        });
    }
};
