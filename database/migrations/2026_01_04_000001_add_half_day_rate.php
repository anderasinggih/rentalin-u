<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->unsignedBigInteger('half_day_rate')->nullable()->after('daily_rate');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('half_day_rate')->nullable()->after('daily_rate');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn('half_day_rate'));
        Schema::table('units', fn (Blueprint $t) => $t->dropColumn('half_day_rate'));
    }
};
