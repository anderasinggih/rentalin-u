<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('type', 15); // income | expense
            $table->unsignedBigInteger('amount');
            $table->string('payment_method', 20)->default('QRIS');
            $table->date('trans_date');
            $table->string('note', 255);
            $table->timestamps();

            $table->index(['branch_id', 'trans_date', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_notes');
    }
};
