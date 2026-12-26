<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_token', 36)->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 30)->nullable();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->unsignedBigInteger('daily_rate')->default(0);
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 20)->default('booked'); // booked | active | returned | cancelled
            $table->text('raw_text')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'pickup_at', 'return_at'], 'idx_bookings_branch_sched');
            $table->index(['unit_id', 'status', 'pickup_at', 'return_at'], 'idx_bookings_unit_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
