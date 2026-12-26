<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_status', 20)->default('unpaid')->after('status'); // unpaid | waiting | paid
            $table->timestamp('payment_requested_at')->nullable()->after('payment_status');
            $table->timestamp('paid_at')->nullable()->after('payment_requested_at');
            $table->foreignId('approved_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
        });

        // Pesanan lama yang sudah punya catatan pemasukan dianggap lunas.
        $paidIds = DB::table('money_notes')
            ->where('type', 'income')
            ->whereNotNull('booking_id')
            ->pluck('booking_id');

        if ($paidIds->isNotEmpty()) {
            DB::table('bookings')->whereIn('id', $paidIds)->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['payment_status', 'payment_requested_at', 'paid_at']);
        });

        Schema::dropIfExists('settings');
    }
};
