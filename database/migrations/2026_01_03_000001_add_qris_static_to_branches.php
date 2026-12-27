<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->text('qris_static')->nullable()->after('name');
        });

        // QRIS global lama dipakai sebagai nilai awal tiap cabang (bisa diganti per cabang).
        $global = DB::table('settings')->where('key', 'qris_static')->value('value');
        if ($global) {
            DB::table('branches')->update(['qris_static' => $global]);
        }
        DB::table('settings')->where('key', 'qris_static')->delete();
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('qris_static');
        });
    }
};
