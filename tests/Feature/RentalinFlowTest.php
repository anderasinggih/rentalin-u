<?php

namespace Tests\Feature;

use App\Core\Qris;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\MoneyNote;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentalinFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function staticQris(): string
    {
        $mai = '0014ID.CO.QRIS.WWW'.'0118936009143000000001'.'0215ID1234567890123'.'0303UMI';
        $body = '000201'.'010211'.'26'.str_pad((string) strlen($mai), 2, '0', STR_PAD_LEFT).$mai
            .'52045812'.'5303360'.'5802ID'.'5913TOKO RENTALIN'.'6010PURWOKERTO'.'610553111'.'62070703A01'.'6304';

        return $body.Qris::crc16($body);
    }

    public function test_login_and_logout_flow(): void
    {
        $this->assertSame(43200, config('session.lifetime'));
        $this->assertSame(43200, config('auth.guards.web.remember'));

        $response = $this->post(route('login.attempt'), [
            'email' => 'owner@rentalin.test',
            'password' => 'password',
            'remember' => 'on',
        ]);

        $response->assertRedirect(route('bookings.index'));
        $response->assertCookie(auth('web')->getRecallerName());

        $this->assertAuthenticated();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_owner_can_manage_branches_users_and_switch_recap_scope(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();

        $this->actingAs($owner)->post(route('branches.store'), [
            'name' => 'Solo',
            'code' => 'SLO',
        ])->assertRedirect();

        $solo = Branch::where('code', 'SLO')->firstOrFail();

        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Budi (Admin SLO)',
            'email' => 'slo@rentalin.test',
            'password' => 'secret123',
            'role' => 'admin_toko',
            'branch_id' => $solo->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'slo@rentalin.test', 'branch_id' => $solo->id, 'role' => 'admin_toko']);

        $this->actingAs($owner)->get(route('recap.index', ['branch' => 'all']))
            ->assertOk()
            ->assertSee('Total Semua Cabang')
            ->assertSee('Purwokerto')
            ->assertSee('Yogyakarta');

        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $this->actingAs($owner)->get(route('recap.index', ['branch' => $pwt->id]))
            ->assertOk()
            ->assertSee('Tampilkan Semua Cabang');

        // Admin Toko dilarang menghapus cabang maupun akun
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();
        $this->actingAs($adminPwt)->delete(route('branches.destroy', $solo))->assertForbidden();
        $this->actingAs($adminPwt)->delete(route('users.destroy', $adminPwt))->assertForbidden();

        // Owner bisa edit & nonaktifkan cabang; admin toko dilarang
        $this->actingAs($adminPwt)->put(route('branches.update', $solo), ['name' => 'X', 'code' => 'X'])->assertForbidden();
        $this->actingAs($owner)->put(route('branches.update', $solo), ['name' => 'Solo Baru', 'code' => 'slb'])->assertRedirect();
        $this->assertDatabaseHas('branches', ['id' => $solo->id, 'name' => 'Solo Baru', 'code' => 'SLB']);
        $this->actingAs($owner)->put(route('branches.update', $solo), ['name' => 'Solo', 'code' => 'PWT'])->assertSessionHasErrors('code');

        $this->actingAs($owner)->patch(route('branches.toggle', $pwt))->assertRedirect();
        $this->assertFalse($pwt->fresh()->is_active);
        // Admin cabang nonaktif otomatis ditolak masuk
        $this->post(route('logout'));
        $this->post(route('login.attempt'), ['email' => 'pwt@rentalin.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs(User::find($adminPwt->id))->get(route('bookings.index'))->assertRedirect(route('login'));
        $this->actingAs($owner)->patch(route('branches.toggle', $pwt))->assertRedirect();
        $this->assertTrue($pwt->fresh()->is_active);

        // Owner tidak bisa menghapus akunnya sendiri
        $this->actingAs($owner)->delete(route('users.destroy', $owner))->assertSessionHasErrors('user');

        // Owner bisa menghapus akun Admin Toko yang punya riwayat pesanan (riwayat dialihkan, tidak hilang)
        $this->actingAs($owner)->delete(route('users.destroy', $adminPwt))->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => 'pwt@rentalin.test']);
        $this->assertDatabaseHas('bookings', ['customer_name' => 'Dimas Pratama', 'created_by' => $owner->id]);

        // Owner bisa menghapus cabang beserta data terasosiasi tanpa error FK
        $jog = Branch::where('code', 'JOG')->firstOrFail();
        $this->actingAs($owner)->delete(route('branches.destroy', $jog))->assertRedirect();
        $this->assertDatabaseMissing('branches', ['code' => 'JOG']);
        $this->assertDatabaseMissing('users', ['email' => 'jog@rentalin.test']);

        $this->actingAs($owner)->delete(route('branches.destroy', $solo))->assertRedirect();
        $this->assertDatabaseMissing('branches', ['code' => 'SLO']);
    }

    public function test_owner_and_branch_admin_activity_log_isolation_and_search(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();

        $this->actingAs($owner)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Dimas Pratama')
            ->assertSee('Alya Kusuma');

        $this->actingAs($owner)->get(route('activity.index', ['q' => 'Alya']))
            ->assertOk()
            ->assertSee('Alya Kusuma')
            ->assertDontSee('Dimas Pratama');

        $this->actingAs($adminPwt)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Dimas Pratama')
            ->assertDontSee('Alya Kusuma');
    }

    public function test_unit_and_multi_branch_voucher_crud_with_restrict_integrity(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $jog = Branch::where('code', 'JOG')->firstOrFail();

        $this->actingAs($owner)->post(route('units.store'), [
            'branch_id' => $pwt->id,
            'name' => 'iPhone 16 Pro Test',
            'daily_rate' => 220000,
        ])->assertRedirect();

        $newUnit = Unit::where('name', 'iPhone 16 Pro Test')->firstOrFail();
        $this->actingAs($owner)->patch(route('units.toggle', $newUnit))->assertRedirect();
        $this->assertSame('maintenance', $newUnit->fresh()->status);

        $this->actingAs($owner)->delete(route('units.destroy', $newUnit))->assertRedirect();
        $this->assertDatabaseMissing('units', ['id' => $newUnit->id]);

        $usedUnit = Unit::where('name', 'iPhone 13 Pink #1')->firstOrFail();
        $this->actingAs($owner)->delete(route('units.destroy', $usedUnit))->assertSessionHasErrors('unit');
        $this->assertDatabaseHas('units', ['id' => $usedUnit->id]);

        $this->actingAs($owner)->post(route('vouchers.store'), [
            'code' => 'DUACABANG',
            'name' => 'Promo Dua Cabang',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'max_discount' => 30000,
            'min_duration_hours' => 24,
            'quota' => 25,
            'branch_ids' => [$pwt->id, $jog->id],
        ])->assertRedirect();

        $voucher = Voucher::where('code', 'DUACABANG')->with('branches')->firstOrFail();
        $this->assertEqualsCanonicalizing([$pwt->id, $jog->id], $voucher->branches->pluck('id')->all());

        $this->actingAs($owner)->patch(route('vouchers.toggle', $voucher))->assertRedirect();
        $this->assertFalse($voucher->fresh()->is_active);
        $this->actingAs($owner)->delete(route('vouchers.destroy', $voucher))->assertRedirect();
        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_unit_filter_by_name_status_and_branch(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $jog = Branch::where('code', 'JOG')->firstOrFail();

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'q' => 'Pink']))
            ->assertOk()->assertSee('iPhone 13 Pink #1')->assertDontSee('iPhone 11 128GB Hitam');

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'ustatus' => 'maintenance']))
            ->assertOk()->assertSee('iPhone 12 Putih #1')->assertDontSee('iPhone 13 Pink #1');

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'ubranch' => $jog->id]))
            ->assertOk()->assertSee('iPhone 14 Blue #1')->assertDontSee('iPhone 13 Pink #1');

        // Unit yang sedang disewa (booking active) hanya muncul di filter "rented"
        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'ustatus' => 'rented']))
            ->assertOk()->assertSee('iPhone 15 Pro Natural')->assertDontSee('iPhone 12 Putih #1');
    }

    public function test_static_qris_is_converted_to_valid_dynamic_qris(): void
    {
        $static = $this->staticQris();
        $this->assertTrue(Qris::isValid($static));
        $this->assertSame('TOKO RENTALIN', Qris::merchantName($static));

        $dynamic = Qris::toDynamic($static, 180000);
        $this->assertTrue(Qris::isValid($dynamic));

        $tags = collect(Qris::parse($dynamic))->mapWithKeys(fn ($i) => [$i[0] => $i[1]]);
        $this->assertSame('12', $tags['01']);
        $this->assertSame('180000', $tags['54']);
        $this->assertStringContainsString('530336054061800005802ID', $dynamic);

        $this->assertFalse(Qris::isValid(substr($static, 0, -1).'0'));
        $this->assertFalse(Qris::isValid('bukan-qris'));
    }

    public function test_only_owner_can_manage_qris_settings(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();

        // Admin Toko boleh membuka tab Unit & Voucher di Pengaturan, tetapi dilarang mengakses QRIS & Cabang/Akun
        $this->actingAs($adminPwt)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('iPhone 13 Pink #1')
            ->assertDontSee('Cabang & Akun')
            ->assertDontSee('QRIS Pembayaran');
        $this->actingAs($adminPwt)->get(route('settings.index', ['tab' => 'qris']))->assertForbidden();
        $this->actingAs($adminPwt)->get(route('settings.index', ['tab' => 'cabang']))->assertForbidden();
        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $jog = Branch::where('code', 'JOG')->firstOrFail();
        $this->actingAs($adminPwt)->post(route('settings.qris'), ['branch_id' => $pwt->id, 'qris_payload' => $this->staticQris()])->assertForbidden();

        $this->actingAs($owner)->post(route('settings.qris'), ['branch_id' => $pwt->id, 'qris_payload' => 'sembarang'])
            ->assertSessionHasErrors('qris_payload');
        $this->assertNull($pwt->fresh()->qris_static);

        // QRIS tiap cabang bisa berbeda
        $this->actingAs($owner)->post(route('settings.qris'), ['branch_id' => $pwt->id, 'qris_payload' => $this->staticQris()])->assertRedirect();
        $this->assertSame($this->staticQris(), $pwt->fresh()->qris_static);
        $this->assertNull($jog->fresh()->qris_static);

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'qris']))->assertOk()->assertSee('TOKO RENTALIN');
        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'cabang']))->assertOk()->assertSee('Purwokerto');

        $this->actingAs($owner)->delete(route('settings.qris.destroy', $pwt))->assertRedirect();
        $this->assertNull($pwt->fresh()->qris_static);
    }

    public function test_booking_uses_dynamic_qris_with_owner_approval_and_no_cash_for_admin(): void
    {
        Branch::where('code', 'PWT')->update(['qris_static' => $this->staticQris()]);

        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();
        $unit = Unit::where('name', 'iPhone 13 Pink #2')->firstOrFail();
        $voucher = Voucher::where('code', 'MAHASISWA20')->firstOrFail();

        $pickup = now()->addDays(5)->setTime(10, 0);
        $return = now()->addDays(7)->setTime(10, 0);

        $this->actingAs($adminPwt)->post(route('bookings.store'), [
            'unit_id' => $unit->id,
            'voucher_id' => $voucher->id,
            'customer_name' => 'Rina Amelia',
            'customer_phone' => '081299887766',
            'pickup_at' => $pickup->format('Y-m-d\TH:i'),
            'return_at' => $return->format('Y-m-d\TH:i'),
            'daily_rate' => 100000,
        ]);

        $booking = Booking::where('customer_name', 'Rina Amelia')->firstOrFail();
        $this->assertSame(180000, (int) $booking->total_amount);
        $this->assertSame('unpaid', $booking->payment_status);
        $this->assertDatabaseMissing('money_notes', ['booking_id' => $booking->id]);

        // Halaman bayar memuat QRIS dinamis sesuai total
        $dynamic = Qris::toDynamic($this->staticQris(), 180000);
        $this->actingAs($adminPwt)->get(route('bookings.pay', $booking))
            ->assertOk()
            ->assertSee($dynamic);

        // Invoice publik juga menampilkan QR untuk pelanggan
        $this->get(route('invoice.public', $booking->invoice_token))
            ->assertOk()
            ->assertSee($dynamic)
            ->assertSee('https://wa.me/6281299887766');

        // Sebelum di-ACC Owner, unit TIDAK BOLEH ditandai Diambil (active)
        $this->actingAs($adminPwt)->patch(route('bookings.status', $booking), ['status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertSame('booked', $booking->fresh()->status);

        // Admin toko hanya bisa mengajukan, tidak bisa ACC sendiri
        $this->actingAs($adminPwt)->post(route('bookings.pay.request', $booking))->assertRedirect();
        $this->assertSame('waiting', $booking->fresh()->payment_status);
        $this->actingAs($adminPwt)->post(route('bookings.pay.approve', $booking))->assertForbidden();
        $this->actingAs($owner)->patch(route('bookings.status', $booking), ['status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertDatabaseMissing('money_notes', ['booking_id' => $booking->id]);

        // Owner ACC -> lunas + tercatat di keuangan (sekali saja)
        $this->actingAs($owner)->post(route('bookings.pay.approve', $booking))->assertRedirect(route('bookings.index'));
        $this->actingAs($owner)->post(route('bookings.pay.approve', $booking))->assertRedirect();

        $booking->refresh();
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame($owner->id, (int) $booking->approved_by);
        $this->assertSame(1, MoneyNote::where('booking_id', $booking->id)->where('type', 'income')->count());
        $this->assertDatabaseHas('money_notes', ['booking_id' => $booking->id, 'amount' => 180000, 'payment_method' => 'QRIS']);
        $this->assertTrue(ActivityLog::where('action', 'payment.approved')->exists());

        $this->get(route('invoice.public', $booking->invoice_token))->assertOk()->assertSee('LUNAS');

        // Bentrok jadwal tetap ditolak selama pesanan aktif/booked
        $this->actingAs($adminPwt)->post(route('bookings.store'), [
            'unit_id' => $unit->id,
            'customer_name' => 'Bentrok User',
            'pickup_at' => $pickup->copy()->addHours(2)->format('Y-m-d\TH:i'),
            'return_at' => $return->copy()->subHours(2)->format('Y-m-d\TH:i'),
            'daily_rate' => 100000,
        ])->assertSessionHasErrors('unit_id');

        // Setelah di-ACC (lunas), barulah unit bisa ditandai Diambil -> Kembali secara berurutan
        $this->actingAs($adminPwt)->patch(route('bookings.status', $booking), ['status' => 'returned'])
            ->assertSessionHasErrors('status');
        $this->actingAs($adminPwt)->patch(route('bookings.status', $booking), ['status' => 'active'])->assertRedirect();
        $this->assertSame('active', $booking->fresh()->status);
        $this->actingAs($adminPwt)->patch(route('bookings.status', $booking), ['status' => 'returned'])->assertRedirect();
        $this->assertSame('returned', $booking->fresh()->status);
    }

    public function test_owner_can_reject_waiting_payment_and_branch_isolation_holds(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();
        $alya = Booking::where('customer_name', 'Alya Kusuma')->firstOrFail();

        $this->assertSame('waiting', $alya->payment_status);

        $this->actingAs($owner)->get(route('bookings.index'))->assertOk()->assertSee('menunggu ACC Anda');

        $this->actingAs($adminPwt)->post(route('bookings.pay.request', $alya))->assertForbidden();
        $this->actingAs($adminPwt)->get(route('bookings.pay', $alya))->assertForbidden();

        $this->actingAs($owner)->post(route('bookings.pay.reject', $alya))->assertRedirect();
        $this->assertSame('unpaid', $alya->fresh()->payment_status);
        $this->assertSame(0, MoneyNote::where('booking_id', $alya->id)->count());
    }

    public function test_admin_toko_cannot_record_income_manually(): void
    {
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $jogBooking = Booking::where('customer_name', 'Alya Kusuma')->firstOrFail();

        $this->actingAs($adminPwt)->post(route('finance.store'), [
            'type' => 'income',
            'amount' => 50000,
            'payment_method' => 'Tunai',
            'note' => 'Tunai langsung',
        ])->assertSessionHasErrors('type');
        $this->assertDatabaseMissing('money_notes', ['note' => 'Tunai langsung']);

        // Pengeluaran operasional tetap boleh
        $this->actingAs($adminPwt)->post(route('finance.store'), [
            'type' => 'expense',
            'amount' => 15000,
            'payment_method' => 'Tunai',
            'note' => 'Beli lakban packing',
        ])->assertRedirect();

        $note = MoneyNote::where('note', 'Beli lakban packing')->firstOrFail();
        $this->actingAs($adminPwt)->delete(route('finance.destroy', $note))->assertRedirect();
        $this->assertDatabaseMissing('money_notes', ['id' => $note->id]);

        $jogNote = MoneyNote::where('branch_id', $jogBooking->branch_id)->firstOrFail();
        $this->actingAs($adminPwt)->delete(route('finance.destroy', $jogNote))->assertForbidden();

        // Owner tetap bisa mencatat pemasukan manual
        $this->actingAs($owner)->post(route('finance.store'), [
            'branch_id' => $jogBooking->branch_id,
            'type' => 'income',
            'amount' => 75000,
            'payment_method' => 'Transfer',
            'note' => 'Pemasukan manual owner',
        ])->assertRedirect();
        $this->assertDatabaseHas('money_notes', ['note' => 'Pemasukan manual owner']);
    }

    public function test_notifications_due_endpoint_is_branch_scoped(): void
    {
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();

        $this->actingAs($adminPwt)
            ->getJson(route('notifications.due', ['lead' => 60]))
            ->assertOk()
            ->assertJsonFragment(['customer' => 'Dimas Pratama', 'type' => 'Ambil'])
            ->assertJsonFragment(['customer' => 'Nabila Putri', 'type' => 'Kembali'])
            ->assertJsonMissing(['customer' => 'Alya Kusuma']);
    }

    public function test_pricing_tiers_with_separate_12_hour_rate(): void
    {
        $this->assertSame(70000, \App\Core\Pricing::subtotal(12, 100000, 70000));
        $this->assertSame(70000, \App\Core\Pricing::subtotal(5, 100000, 70000));
        $this->assertSame(100000, \App\Core\Pricing::subtotal(24, 100000, 70000));
        $this->assertSame(170000, \App\Core\Pricing::subtotal(36, 100000, 70000));
        $this->assertSame(200000, \App\Core\Pricing::subtotal(37, 100000, 70000));
        // Tanpa tarif 12 jam: proporsional seperti sebelumnya
        $this->assertSame(50000, \App\Core\Pricing::subtotal(12, 100000, null));
    }

    public function test_unit_filters_edit_and_12_hour_booking(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'uq' => 'Pink']))
            ->assertOk()->assertSee('iPhone 13 Pink #1')->assertDontSee('iPhone 11 128GB');
        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'us' => 'maintenance']))
            ->assertOk()->assertSee('iPhone 12 Putih #1')->assertDontSee('iPhone 13 Pink #1');
        $jog = Branch::where('code', 'JOG')->firstOrFail();
        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'ub' => $jog->id]))
            ->assertOk()->assertSee('iPhone 14 Blue #1')->assertDontSee('iPhone 13 Pink #1');

        $unit = Unit::where('name', 'iPhone 13 Pink #2')->firstOrFail();
        $this->actingAs($adminPwt)->put(route('units.update', $unit), ['name' => $unit->name, 'daily_rate' => 100000, 'half_day_rate' => 70000])->assertRedirect();
        $this->assertSame(70000, (int) $unit->fresh()->half_day_rate);

        $pickup = now()->addDays(20)->setTime(10, 0);
        $this->actingAs($adminPwt)->post(route('bookings.store'), [
            'unit_id' => $unit->id,
            'customer_name' => 'Sewa 12 Jam',
            'pickup_at' => $pickup->format('Y-m-d\TH:i'),
            'return_at' => $pickup->copy()->addHours(12)->format('Y-m-d\TH:i'),
            'daily_rate' => 100000,
            'half_day_rate' => 70000,
        ]);

        $booking = Booking::where('customer_name', 'Sewa 12 Jam')->firstOrFail();
        $this->assertSame(70000, (int) $booking->total_amount);
        $this->assertSame(70000, (int) $booking->half_day_rate);
    }
}
