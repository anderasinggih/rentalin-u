<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\MoneyNote;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $pwt = Branch::create(['code' => 'PWT', 'name' => 'Purwokerto', 'is_active' => true]);
        $jog = Branch::create(['code' => 'JOG', 'name' => 'Yogyakarta', 'is_active' => true]);
        $smg = Branch::create(['code' => 'SMG', 'name' => 'Semarang', 'is_active' => true]);

        User::updateOrCreate(['email' => 'anderasinggih1@gmail.com'], [
            'branch_id' => null,
            'name' => 'Andera (Administrator)',
            'password' => 'Lalalaisa12345',
            'role' => 'administrator',
            'all_branches' => true,
        ]);

        $owner = User::create([
            'branch_id' => null,
            'name' => 'Andera (Owner)',
            'email' => 'owner@rentalin.test',
            'password' => 'password',
            'role' => 'owner',
            'all_branches' => true,
        ]);

        $adminPwt = User::create([
            'branch_id' => $pwt->id,
            'name' => 'Rizky (Admin PWT)',
            'email' => 'pwt@rentalin.test',
            'password' => 'password',
            'role' => 'admin_toko',
        ]);

        $adminJog = User::create([
            'branch_id' => $jog->id,
            'name' => 'Nadya (Admin JOG)',
            'email' => 'jog@rentalin.test',
            'password' => 'password',
            'role' => 'admin_toko',
        ]);

        $u1 = Unit::create(['branch_id' => $pwt->id, 'name' => 'iPhone 11 128GB Hitam #1', 'daily_rate' => 70000, 'status' => 'ready']);
        $u2 = Unit::create(['branch_id' => $pwt->id, 'name' => 'iPhone 13 Pink #1', 'daily_rate' => 100000, 'status' => 'ready']);
        Unit::create(['branch_id' => $pwt->id, 'name' => 'iPhone 13 Pink #2', 'daily_rate' => 100000, 'status' => 'ready']);
        $u4 = Unit::create(['branch_id' => $pwt->id, 'name' => 'iPhone 15 Pro Natural', 'daily_rate' => 180000, 'status' => 'ready']);
        Unit::create(['branch_id' => $pwt->id, 'name' => 'iPhone 12 Putih #1', 'daily_rate' => 85000, 'status' => 'maintenance']);

        $u6 = Unit::create(['branch_id' => $jog->id, 'name' => 'iPhone 13 Midnight #1', 'daily_rate' => 100000, 'status' => 'ready']);
        Unit::create(['branch_id' => $jog->id, 'name' => 'iPhone 14 Blue #1', 'daily_rate' => 120000, 'status' => 'ready']);
        $u8 = Unit::create(['branch_id' => $jog->id, 'name' => 'iPhone 15 Pink #1', 'daily_rate' => 150000, 'status' => 'ready']);
        Unit::create(['branch_id' => $smg->id, 'name' => 'iPhone 14 Pro Ungu #1', 'daily_rate' => 150000, 'status' => 'ready']);

        $vAll = Voucher::create([
            'code' => 'SEWA2GRATIS1',
            'name' => 'Sewa 2 Hari Gratis 1 Hari',
            'discount_type' => 'free_duration',
            'discount_value' => 24,
            'min_duration_hours' => 48,
            'quota' => 100,
            'used_count' => 14,
            'starts_at' => now()->startOfMonth()->toDateString(),
            'ends_at' => now()->addMonths(2)->toDateString(),
            'apply_all_branches' => true,
            'is_active' => true,
        ]);

        $vMhs = Voucher::create([
            'code' => 'MAHASISWA20',
            'name' => 'Potongan Mahasiswa',
            'discount_type' => 'fixed',
            'discount_value' => 20000,
            'min_duration_hours' => 24,
            'quota' => 50,
            'used_count' => 19,
            'starts_at' => now()->startOfMonth()->toDateString(),
            'ends_at' => now()->endOfMonth()->toDateString(),
            'apply_all_branches' => false,
            'is_active' => true,
        ]);
        $vMhs->branches()->sync([$pwt->id, $jog->id]);

        $vDes = Voucher::create([
            'code' => 'AKHIRTAHUN15',
            'name' => 'Diskon 15% Akhir Tahun',
            'discount_type' => 'percent',
            'discount_value' => 15,
            'max_discount' => 45000,
            'min_duration_hours' => 24,
            'quota' => 30,
            'used_count' => 8,
            'starts_at' => now()->startOfMonth()->toDateString(),
            'ends_at' => now()->endOfMonth()->toDateString(),
            'apply_all_branches' => false,
            'is_active' => true,
        ]);
        $vDes->branches()->sync([$jog->id, $smg->id]);

        // Seed bookings with live pickup & return reminders relative to now()
        $b1 = Booking::create([
            'invoice_token' => 'inv-pwt-1001',
            'branch_id' => $pwt->id,
            'unit_id' => $u2->id,
            'voucher_id' => $vMhs->id,
            'created_by' => $adminPwt->id,
            'customer_name' => 'Dimas Pratama',
            'customer_phone' => '081234567801',
            'pickup_at' => now()->addMinutes(20),
            'return_at' => now()->addDays(2)->addMinutes(20),
            'daily_rate' => 100000,
            'subtotal' => 200000,
            'discount_amount' => 20000,
            'total_amount' => 180000,
            'status' => 'booked',
        ]);

        $b2 = Booking::create([
            'invoice_token' => 'inv-pwt-1002',
            'branch_id' => $pwt->id,
            'unit_id' => $u4->id,
            'voucher_id' => null,
            'created_by' => $adminPwt->id,
            'customer_name' => 'Nabila Putri',
            'customer_phone' => '081234567802',
            'pickup_at' => now()->subDay()->addMinutes(35),
            'return_at' => now()->addMinutes(35),
            'daily_rate' => 180000,
            'subtotal' => 180000,
            'discount_amount' => 0,
            'total_amount' => 180000,
            'status' => 'active',
        ]);

        Booking::create([
            'invoice_token' => 'inv-pwt-1003',
            'branch_id' => $pwt->id,
            'unit_id' => $u1->id,
            'voucher_id' => $vAll->id,
            'created_by' => $adminPwt->id,
            'customer_name' => 'Fajar Nugroho',
            'customer_phone' => '081234567803',
            'pickup_at' => now()->addDay()->setTime(9, 0),
            'return_at' => now()->addDays(4)->setTime(15, 0),
            'daily_rate' => 70000,
            'subtotal' => 227500,
            'discount_amount' => 70000,
            'total_amount' => 157500,
            'status' => 'booked',
        ]);

        $b4 = Booking::create([
            'invoice_token' => 'inv-jog-1004',
            'branch_id' => $jog->id,
            'unit_id' => $u6->id,
            'voucher_id' => $vDes->id,
            'created_by' => $adminJog->id,
            'customer_name' => 'Alya Kusuma',
            'customer_phone' => '081234567804',
            'pickup_at' => now()->addMinutes(40),
            'return_at' => now()->addDays(2)->addHours(4),
            'daily_rate' => 100000,
            'subtotal' => 216500,
            'discount_amount' => 32475,
            'total_amount' => 184025,
            'status' => 'booked',
        ]);

        $b5 = Booking::create([
            'invoice_token' => 'inv-jog-1005',
            'branch_id' => $jog->id,
            'unit_id' => $u8->id,
            'voucher_id' => null,
            'created_by' => $adminJog->id,
            'customer_name' => 'Bagas Saputra',
            'customer_phone' => '081234567805',
            'pickup_at' => now()->subDays(2)->setTime(14, 0),
            'return_at' => now()->subHours(2),
            'daily_rate' => 150000,
            'subtotal' => 268750,
            'discount_amount' => 0,
            'total_amount' => 268750,
            'status' => 'returned',
        ]);

        MoneyNote::create(['branch_id' => $pwt->id, 'booking_id' => $b2->id, 'created_by' => $adminPwt->id, 'type' => 'income', 'amount' => 180000, 'payment_method' => 'QRIS', 'trans_date' => now()->subDay()->toDateString(), 'note' => 'Sewa iPhone 15 Pro - Nabila Putri']);
        MoneyNote::create(['branch_id' => $pwt->id, 'booking_id' => $b1->id, 'created_by' => $adminPwt->id, 'type' => 'income', 'amount' => 180000, 'payment_method' => 'QRIS', 'trans_date' => now()->toDateString(), 'note' => 'Sewa iPhone 13 Pink - Dimas Pratama (MAHASISWA20)']);
        MoneyNote::create(['branch_id' => $pwt->id, 'booking_id' => null, 'created_by' => $adminPwt->id, 'type' => 'expense', 'amount' => 35000, 'payment_method' => 'Tunai', 'trans_date' => now()->toDateString(), 'note' => 'Beli tempered glass cadangan']);
        MoneyNote::create(['branch_id' => $jog->id, 'booking_id' => $b5->id, 'created_by' => $owner->id, 'type' => 'income', 'amount' => 268750, 'payment_method' => 'QRIS', 'trans_date' => now()->toDateString(), 'note' => 'Pembayaran QRIS iPhone 15 Pink #1 - Bagas Saputra']);

        // Status pembayaran: b1, b2, b5 sudah di-ACC Owner, b4 menunggu ACC, b3 belum bayar.
        foreach ([$b1, $b2, $b5] as $paidBooking) {
            $paidBooking->update(['payment_status' => 'paid', 'paid_at' => now(), 'approved_by' => $owner->id]);
        }
        $b4->update(['payment_status' => 'waiting', 'payment_requested_at' => now()]);
        MoneyNote::create(['branch_id' => $jog->id, 'booking_id' => null, 'created_by' => $adminJog->id, 'type' => 'expense', 'amount' => 25000, 'payment_method' => 'Tunai', 'trans_date' => now()->toDateString(), 'note' => 'Ongkos kurir antar unit']);

        ActivityLog::create(['branch_id' => $pwt->id, 'user_id' => $adminPwt->id, 'action' => 'booking.created', 'description' => 'Membuat pesanan Dimas Pratama (iPhone 13 Pink #1) total Rp 180.000', 'created_at' => now()->subMinutes(45)]);
        ActivityLog::create(['branch_id' => $pwt->id, 'user_id' => $adminPwt->id, 'action' => 'money.created', 'description' => 'Mencatat Pengeluaran Rp 35.000 (Tunai) - Beli tempered glass cadangan', 'created_at' => now()->subMinutes(30)]);
        ActivityLog::create(['branch_id' => $jog->id, 'user_id' => $adminJog->id, 'action' => 'booking.created', 'description' => 'Membuat pesanan Alya Kusuma (iPhone 13 Midnight #1) total Rp 184.025', 'created_at' => now()->subMinutes(20)]);
        ActivityLog::create(['branch_id' => null, 'user_id' => $owner->id, 'action' => 'voucher.created', 'description' => 'Membuat voucher SEWA2GRATIS1 (Sewa 2 Hari Gratis 1 Hari) untuk Semua Cabang', 'created_at' => now()->subMinutes(10)]);
    }
}
