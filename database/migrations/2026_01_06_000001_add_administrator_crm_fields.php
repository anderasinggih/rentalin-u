<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('pic_name', 120)->nullable()->after('qris_static');
            $table->string('pic_phone', 30)->nullable()->after('pic_name');
            $table->unsignedBigInteger('monthly_fee')->default(0)->after('pic_phone');
            $table->string('billing_status', 20)->default('active')->after('monthly_fee'); // trial | active | due | suspended
            $table->date('next_billing_at')->nullable()->after('billing_status');
            $table->text('crm_notes')->nullable()->after('next_billing_at');
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('identifier', 160)->unique();
            $table->string('display_name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('segment', 20)->default('reguler'); // reguler | vip | watchlist
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Buat atau pastikan akun Administrator utama tersedia di database.
        $exists = DB::table('users')->where('email', 'anderasinggih1@gmail.com')->exists();
        if ($exists) {
            DB::table('users')->where('email', 'anderasinggih1@gmail.com')->update([
                'role' => 'administrator',
                'branch_id' => null,
                'all_branches' => true,
                'password' => Hash::make('Lalalaisa12345'),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('users')->insert([
                'branch_id' => null,
                'name' => 'Andera (Administrator)',
                'email' => 'anderasinggih1@gmail.com',
                'password' => Hash::make('Lalalaisa12345'),
                'role' => 'administrator',
                'all_branches' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_profiles');

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['pic_name', 'pic_phone', 'monthly_fee', 'billing_status', 'next_billing_at', 'crm_notes']);
        });
    }
};
