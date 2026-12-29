<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('attendance_in_time', 5)->nullable()->after('all_branches');
            $table->string('attendance_out_time', 5)->nullable()->after('attendance_in_time');
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->date('work_date');
            $table->string('type', 10); // in | out
            $table->string('scheduled_time', 5);
            $table->string('actual_time', 8);
            $table->string('status', 30); // tepat_waktu | telat | pulang_awal
            $table->unsignedInteger('diff_minutes')->default(0);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('location_text', 255)->nullable();
            $table->string('photo_url', 500)->nullable();
            $table->boolean('sheet_synced')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'work_date', 'type']);
            $table->index(['branch_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['attendance_in_time', 'attendance_out_time']);
        });
    }
};
