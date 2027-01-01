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
        $admin = User::where('email', 'anderasinggih1@gmail.com')->firstOrFail();
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();

        // Klien (Owner) dilarang menambah, menonaktifkan, atau menghapus cabang
        $this->actingAs($owner)->post(route('branches.store'), ['name' => 'Solo', 'code' => 'SLO'])->assertForbidden();

        // Hanya Administrator yang dapat menambah cabang
        $this->actingAs($admin)->post(route('branches.store'), [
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

        // Owner bisa edit cabang; admin toko dilarang; nonaktifkan/hapus cabang hanya Administrator
        $this->actingAs($adminPwt)->put(route('branches.update', $solo), ['name' => 'X', 'code' => 'X'])->assertForbidden();
        $this->actingAs($owner)->put(route('branches.update', $solo), ['name' => 'Solo Baru', 'code' => 'slb'])->assertRedirect();
        $this->assertDatabaseHas('branches', ['id' => $solo->id, 'name' => 'Solo Baru', 'code' => 'SLB']);
        $this->actingAs($owner)->put(route('branches.update', $solo), ['name' => 'Solo', 'code' => 'PWT'])->assertSessionHasErrors('code');

        $this->actingAs($owner)->patch(route('branches.toggle', $pwt))->assertForbidden();
        $this->actingAs($owner)->delete(route('branches.destroy', $solo))->assertForbidden();

        // Administrator menonaktifkan cabang -> admin cabang otomatis ditolak masuk
        $this->actingAs($admin)->patch(route('branches.toggle', $pwt))->assertRedirect();
        $this->assertFalse($pwt->fresh()->is_active);
        $this->post(route('logout'));
        $this->post(route('login.attempt'), ['email' => 'pwt@rentalin.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs(User::find($adminPwt->id))->get(route('bookings.index'))->assertRedirect(route('login'));
        $this->actingAs($admin)->patch(route('branches.toggle', $pwt))->assertRedirect();
        $this->assertTrue($pwt->fresh()->is_active);

        // Owner tidak bisa menghapus akunnya sendiri
        $this->actingAs($owner)->delete(route('users.destroy', $owner))->assertSessionHasErrors('user');

        // Owner bisa menghapus akun Admin Toko yang punya riwayat pesanan (riwayat dialihkan, tidak hilang)
        $this->actingAs($owner)->delete(route('users.destroy', $adminPwt))->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => 'pwt@rentalin.test']);
        $this->assertDatabaseHas('bookings', ['customer_name' => 'Dimas Pratama', 'created_by' => $owner->id]);

        // Hanya Administrator yang bisa menghapus cabang beserta data terasosiasi tanpa error FK
        $jog = Branch::where('code', 'JOG')->firstOrFail();
        $this->actingAs($admin)->delete(route('branches.destroy', $jog))->assertRedirect();
        $this->assertDatabaseMissing('branches', ['code' => 'JOG']);
        $this->assertDatabaseMissing('users', ['email' => 'jog@rentalin.test']);

        $this->actingAs($admin)->delete(route('branches.destroy', $solo))->assertRedirect();
        $this->assertDatabaseMissing('branches', ['code' => 'SLB']);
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

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'uq' => 'Pink']))
            ->assertOk()->assertSee('iPhone 13 Pink #1')->assertDontSee('iPhone 11 128GB Hitam');

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'us' => 'maintenance']))
            ->assertOk()->assertSee('iPhone 12 Putih #1')->assertDontSee('iPhone 13 Pink #1');

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'ub' => $jog->id]))
            ->assertOk()->assertSee('iPhone 14 Blue #1')->assertDontSee('iPhone 13 Pink #1');

        // Unit yang sedang disewa (booking active) hanya muncul di filter "rented"
        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'unit', 'us' => 'rented']))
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

    public function test_scoped_owner_branch_isolation_and_multi_branch_assignment(): void
    {
        $superOwner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $jog = Branch::where('code', 'JOG')->firstOrFail();
        $smg = Branch::where('code', 'SMG')->firstOrFail();

        // Buat akun Owner khusus PWT + JOG (bukan Semua Cabang)
        $this->actingAs($superOwner)->post(route('users.store'), [
            'name' => 'Owner PWT-JOG',
            'email' => 'owner2@rentalin.test',
            'password' => 'password123',
            'role' => 'owner',
            'branch_ids' => [$pwt->id, $jog->id],
        ])->assertRedirect();

        $scopedOwner = User::where('email', 'owner2@rentalin.test')->firstOrFail();
        $this->assertTrue($scopedOwner->isOwner());
        $this->assertFalse($scopedOwner->hasAllBranches());
        $this->assertTrue($scopedOwner->canAccessBranch($pwt->id));
        $this->assertTrue($scopedOwner->canAccessBranch($jog->id));
        $this->assertFalse($scopedOwner->canAccessBranch($smg->id));

        // Hanya melihat PWT & JOG di Pesanan & Rekap, SMG tidak muncul
        $this->actingAs($scopedOwner)->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('iPhone 13 Pink #1')
            ->assertSee('iPhone 15 Pink #1')
            ->assertDontSee('iPhone 14 Pro Ungu #1');

        $this->actingAs($scopedOwner)->get(route('recap.index'))
            ->assertOk()
            ->assertSee('Purwokerto')
            ->assertSee('Yogyakarta')
            ->assertDontSee('Semarang');

        // Switch / akses QRIS / Rekap / Aktivitas ke SMG ditolak (403)
        $this->actingAs($scopedOwner)->post(route('owner.switch-branch'), ['branch_id' => $smg->id])->assertForbidden();
        $this->actingAs($scopedOwner)->get(route('recap.index', ['branch' => $smg->id]))->assertForbidden();
        $this->actingAs($scopedOwner)->get(route('activity.index', ['branch' => $smg->id]))->assertForbidden();
        $this->actingAs($scopedOwner)->post(route('settings.qris'), ['branch_id' => $smg->id, 'qris_payload' => $this->staticQris()])->assertForbidden();

        // Tetapi boleh mengatur QRIS & ACC pembayaran untuk PWT
        $this->actingAs($scopedOwner)->post(route('settings.qris'), ['branch_id' => $pwt->id, 'qris_payload' => $this->staticQris()])->assertRedirect();
        $this->assertSame($this->staticQris(), $pwt->fresh()->qris_static);

        // Tidak boleh tambah/hapus cabang global atau membuat Owner lain
        $this->actingAs($scopedOwner)->post(route('branches.store'), ['name' => 'Bali', 'code' => 'DPS'])->assertForbidden();
        $this->actingAs($scopedOwner)->delete(route('branches.destroy', $pwt))->assertForbidden();
        $this->actingAs($scopedOwner)->post(route('users.store'), [
            'name' => 'Owner Gelap',
            'email' => 'rogue@rentalin.test',
            'password' => 'password123',
            'role' => 'owner',
            'all_branches' => '1',
        ])->assertForbidden();

        // Super Owner bisa mengubah asosiasi cabang Owner PWT-JOG lewat PUT /users/{user}
        $this->actingAs($superOwner)->put(route('users.update', $scopedOwner), [
            'name' => 'Owner PWT Only',
            'role' => 'owner',
            'branch_ids' => [$pwt->id],
        ])->assertRedirect();

        $scopedOwner->refresh();
        $this->assertTrue($scopedOwner->canAccessBranch($pwt->id));
        $this->assertFalse($scopedOwner->canAccessBranch($jog->id));
    }

    public function test_multiple_voucher_calculation(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();
        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $unit = Unit::where('name', 'iPhone 13 Pink #2')->firstOrFail();

        // 1. Voucher Potongan Harga kelipatan per 24 jam (Rp 20.000 x hari)
        $this->actingAs($owner)->post(route('vouchers.store'), [
            'code' => 'LIPAT20',
            'name' => 'Potongan Kelipatan 24j',
            'discount_type' => 'fixed',
            'discount_value' => 20000,
            'min_duration_hours' => 24,
            'is_multiple' => '1',
            'branch_ids' => [$pwt->id],
        ])->assertRedirect();

        $vFixed = Voucher::where('code', 'LIPAT20')->firstOrFail();
        $this->assertTrue($vFixed->is_multiple);
        $this->assertSame(20000, $vFixed->calculateDiscount(100000, 100000, 24));
        $this->assertSame(40000, $vFixed->calculateDiscount(200000, 100000, 48));
        $this->assertSame(60000, $vFixed->calculateDiscount(300000, 100000, 72));

        // 2. Voucher Gratis Durasi kelipatan (Sewa 2 Hari Gratis 1 Hari: siklus 48+24 = 72 jam)
        $this->actingAs($owner)->post(route('vouchers.store'), [
            'code' => 'S2G1LIPAT',
            'name' => 'Sewa 2 Gratis 1 Kelipatan',
            'discount_type' => 'free_duration',
            'discount_value' => 24,
            'min_duration_hours' => 48,
            'is_multiple' => '1',
            'branch_ids' => [$pwt->id],
        ])->assertRedirect();

        $vFree = Voucher::where('code', 'S2G1LIPAT')->firstOrFail();
        $this->assertSame(100000, $vFree->calculateDiscount(200000, 100000, 48)); // 1x
        $this->assertSame(100000, $vFree->calculateDiscount(300000, 100000, 72)); // 1x
        $this->assertSame(200000, $vFree->calculateDiscount(600000, 100000, 144)); // 2x (6 hari -> bayar 4, gratis 2)

        // 3. Simpan pesanan 3 hari pakai LIPAT20 -> subtotal 300.000 - diskon 60.000 = 240.000
        $pickup = now()->addDays(25)->setTime(10, 0);
        $this->actingAs($adminPwt)->post(route('bookings.store'), [
            'unit_id' => $unit->id,
            'voucher_id' => $vFixed->id,
            'customer_name' => 'Pelanggan Kelipatan',
            'pickup_at' => $pickup->format('Y-m-d\TH:i'),
            'return_at' => $pickup->copy()->addHours(72)->format('Y-m-d\TH:i'),
            'daily_rate' => 100000,
        ]);

        $booking = Booking::where('customer_name', 'Pelanggan Kelipatan')->firstOrFail();
        $this->assertSame(300000, (int) $booking->subtotal);
        $this->assertSame(60000, (int) $booking->discount_amount);
        $this->assertSame(240000, (int) $booking->total_amount);
    }

    public function test_booking_calendar_date_filter_and_sticky_mobile_unit_column(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $targetDate = now()->addDays(10)->toDateString();

        $this->actingAs($owner)->get(route('bookings.index', ['start' => $targetDate]))
            ->assertOk()
            ->assertSee('type="date" name="start" value="'.$targetDate.'"', false)
            ->assertSee('sticky left-0 z-20', false)
            ->assertSee('w-28 sm:w-44 md:w-56', false);
    }

    public function test_administrator_analytics_crm_and_client_isolation(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();
        $pwt = Branch::where('code', 'PWT')->firstOrFail();

        // Klien (Owner) & Admin Toko tidak bisa melihat atau mengakses menu Analisis & CRM, maupun membuat role administrator
        $this->actingAs($owner)->get(route('admin.analytics'))->assertForbidden();
        $this->actingAs($adminPwt)->get(route('admin.analytics'))->assertForbidden();

        $this->actingAs($owner)->get(route('bookings.index'))
            ->assertOk()
            ->assertDontSee('Analisis &amp; CRM', false);

        $this->actingAs($owner)->get(route('settings.index', ['tab' => 'cabang']))
            ->assertOk()
            ->assertDontSee('anderasinggih1@gmail.com')
            ->assertDontSee('value="administrator"', false);

        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Fake Admin',
            'email' => 'fakeadmin@rentalin.test',
            'password' => 'password123',
            'role' => 'administrator',
        ])->assertForbidden();

        $admin = User::where('email', 'anderasinggih1@gmail.com')->firstOrFail();
        $this->actingAs($owner)->delete(route('users.destroy', $admin))->assertForbidden();

        // Login sebagai Administrator utama dengan password yang ditentukan user
        $this->post(route('logout'));
        $this->post(route('login.attempt'), [
            'email' => 'anderasinggih1@gmail.com',
            'password' => 'Lalalaisa12345',
        ])->assertRedirect(route('bookings.index'));

        $this->actingAs($admin)->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('Analisis &amp; CRM', false);

        $this->actingAs($admin)->get(route('admin.analytics'))
            ->assertOk()
            ->assertSee('CRM Klien &amp; Cabang', false)
            ->assertSee('CRM Profiling Penyewa')
            ->assertSee('Dimas Pratama');

        // Administrator mengisi CRM B2B cabang & perpanjang +1 bulan
        $this->actingAs($admin)->put(route('admin.branch.crm', $pwt), [
            'pic_name' => 'Mas Andera Klien',
            'pic_phone' => '081234567890',
            'monthly_fee' => 150000,
            'billing_status' => 'active',
            'next_billing_at' => now()->addDays(5)->toDateString(),
            'crm_notes' => 'Langganan paket standar',
        ])->assertRedirect(route('admin.analytics'));

        $this->assertDatabaseHas('branches', [
            'id' => $pwt->id,
            'pic_name' => 'Mas Andera Klien',
            'monthly_fee' => 150000,
        ]);

        $this->actingAs($admin)->post(route('admin.branch.renew', $pwt))->assertRedirect(route('admin.analytics'));
        $this->assertTrue($pwt->fresh()->next_billing_at->greaterThan(now()->addDays(25)));

        // Administrator mengisi CRM Profiling penyewa
        $this->actingAs($admin)->put(route('admin.customer.upsert'), [
            'identifier' => 'tel:6281234567801',
            'display_name' => 'Dimas Pratama',
            'phone' => '081234567801',
            'segment' => 'vip',
            'notes' => 'Langganan tetap tiap akhir pekan',
        ])->assertRedirect(route('admin.analytics'));

        $this->actingAs($admin)->get(route('admin.analytics', ['cs' => 'vip']))
            ->assertOk()
            ->assertSee('Dimas Pratama')
            ->assertSee('Langganan tetap tiap akhir pekan');
    }

    public function test_supervisor_read_only_and_multi_branch_assignment(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $jog = Branch::where('code', 'JOG')->firstOrFail();
        $smg = Branch::where('code', 'SMG')->firstOrFail();

        // Owner bisa membuat akun Supervisor untuk Semua Cabang & beberapa cabang tertentu
        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Sup All',
            'email' => 'supall@rentalin.test',
            'password' => 'password',
            'role' => 'supervisor',
            'all_branches' => '1',
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Sup PWT-JOG',
            'email' => 'suppwtjog@rentalin.test',
            'password' => 'password',
            'role' => 'supervisor',
            'branch_ids' => [$pwt->id, $jog->id],
        ])->assertRedirect();

        $supAll = User::where('email', 'supall@rentalin.test')->firstOrFail();
        $supScoped = User::where('email', 'suppwtjog@rentalin.test')->firstOrFail();

        $this->assertTrue($supAll->isSupervisor());
        $this->assertTrue($supAll->hasAllBranches());
        $this->assertFalse($supScoped->hasAllBranches());
        $this->assertTrue($supScoped->canAccessBranch($pwt->id));
        $this->assertTrue($supScoped->canAccessBranch($jog->id));
        $this->assertFalse($supScoped->canAccessBranch($smg->id));

        // Supervisor bisa melihat semua halaman operasional (read-only) & branch scope sesuai asosiasinya
        $this->actingAs($supAll)->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('iPhone 14 Pro Ungu #1')
            ->assertDontSee('Tambah Pesanan')
            ->assertDontSee('Analisis &amp; CRM', false);

        $this->actingAs($supScoped)->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('iPhone 13 Pink #1')
            ->assertSee('iPhone 15 Pink #1')
            ->assertDontSee('iPhone 14 Pro Ungu #1');

        $this->actingAs($supScoped)->get(route('finance.index'))
            ->assertOk()
            ->assertSee('Pemasukan')
            ->assertDontSee('Tulis catatan keuangan');

        $this->actingAs($supScoped)->get(route('recap.index'))
            ->assertOk()
            ->assertSee('Purwokerto')
            ->assertSee('Yogyakarta')
            ->assertDontSee('Semarang');

        $this->actingAs($supScoped)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Dimas Pratama')
            ->assertSee('Alya Kusuma');

        // Pengaturan: hanya boleh Unit & Voucher (read-only); Cabang & Akun dan QRIS dilarang (403)
        $this->actingAs($supScoped)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('iPhone 13 Pink #1')
            ->assertDontSee('Tambah Unit')
            ->assertDontSee('Cabang &amp; Akun', false)
            ->assertDontSee('QRIS Pembayaran');
        $this->actingAs($supScoped)->get(route('settings.index', ['tab' => 'voucher']))
            ->assertOk()
            ->assertSee('MAHASISWA20')
            ->assertDontSee('Buat Voucher');
        $this->actingAs($supScoped)->get(route('settings.index', ['tab' => 'cabang']))->assertForbidden();
        $this->actingAs($supScoped)->get(route('settings.index', ['tab' => 'qris']))->assertForbidden();
        $this->actingAs($supScoped)->get(route('admin.analytics'))->assertForbidden();

        // Switch branch boleh ke cabang miliknya, ditolak ke SMG
        $this->actingAs($supScoped)->post(route('owner.switch-branch'), ['branch_id' => $pwt->id])->assertRedirect();
        $this->actingAs($supScoped)->post(route('owner.switch-branch'), ['branch_id' => $smg->id])->assertForbidden();

        // Semua aksi tulis (POST/PUT/PATCH/DELETE) diblokir 403 untuk Supervisor
        $unit = Unit::where('name', 'iPhone 13 Pink #2')->firstOrFail();
        $booking = Booking::where('customer_name', 'Dimas Pratama')->firstOrFail();
        $voucher = Voucher::where('code', 'MAHASISWA20')->firstOrFail();
        $note = MoneyNote::firstOrFail();

        $this->actingAs($supAll)->post(route('bookings.store'), ['unit_id' => $unit->id, 'customer_name' => 'X'])->assertForbidden();
        $this->actingAs($supAll)->patch(route('bookings.status', $booking), ['status' => 'active'])->assertForbidden();
        $this->actingAs($supAll)->delete(route('bookings.destroy', $booking))->assertForbidden();
        $this->actingAs($supAll)->post(route('bookings.pay.request', $booking))->assertForbidden();
        $this->actingAs($supAll)->post(route('bookings.pay.approve', $booking))->assertForbidden();
        $this->actingAs($supAll)->post(route('units.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($supAll)->put(route('units.update', $unit), ['name' => 'X', 'daily_rate' => 1])->assertForbidden();
        $this->actingAs($supAll)->patch(route('units.toggle', $unit))->assertForbidden();
        $this->actingAs($supAll)->delete(route('units.destroy', $unit))->assertForbidden();
        $this->actingAs($supAll)->post(route('vouchers.store'), ['code' => 'X'])->assertForbidden();
        $this->actingAs($supAll)->patch(route('vouchers.toggle', $voucher))->assertForbidden();
        $this->actingAs($supAll)->delete(route('vouchers.destroy', $voucher))->assertForbidden();
        $this->actingAs($supAll)->post(route('finance.store'), ['type' => 'expense', 'amount' => 1000, 'payment_method' => 'Tunai', 'note' => 'X'])->assertForbidden();
        $this->actingAs($supAll)->delete(route('finance.destroy', $note))->assertForbidden();
        $this->actingAs($supAll)->post(route('users.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($supAll)->post(route('settings.qris'), ['branch_id' => $pwt->id, 'qris_payload' => 'x'])->assertForbidden();

        // Scoped Owner hanya bisa membuat Supervisor di cabangnya sendiri, ditolak jika pilih cabang lain
        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Owner Scoped PWT',
            'email' => 'scopedowner@rentalin.test',
            'password' => 'password',
            'role' => 'owner',
            'branch_ids' => [$pwt->id],
        ])->assertRedirect();
        $scopedOwner = User::where('email', 'scopedowner@rentalin.test')->firstOrFail();

        $this->actingAs($scopedOwner)->post(route('users.store'), [
            'name' => 'Sup Dari Scoped',
            'email' => 'supfromscoped@rentalin.test',
            'password' => 'password',
            'role' => 'supervisor',
            'branch_ids' => [$pwt->id],
        ])->assertRedirect();

        $this->actingAs($scopedOwner)->post(route('users.store'), [
            'name' => 'Sup Lintas Terlarang',
            'email' => 'supbad@rentalin.test',
            'password' => 'password',
            'role' => 'supervisor',
            'branch_ids' => [$smg->id],
        ])->assertForbidden();
    }

    public function test_blacklist_cross_role_permissions_and_rentspace_api(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        config()->set('services.vercel_blob.token', null);

        $branch = \App\Models\Branch::create(['name' => 'Solo', 'code' => 'SLO', 'is_active' => true]);

        $owner = \App\Models\User::create([
            'name' => 'Owner Solo',
            'email' => 'owner-bl@rentalin.test',
            'password' => 'password',
            'role' => 'owner',
        ]);
        $supervisor = \App\Models\User::create([
            'name' => 'Supervisor Solo',
            'email' => 'sup-bl@rentalin.test',
            'password' => 'password',
            'role' => 'supervisor',
        ]);
        $supervisor->branches()->sync([$branch->id]);

        $adminToko = \App\Models\User::create([
            'name' => 'Admin Solo',
            'email' => 'admin-bl@rentalin.test',
            'password' => 'password',
            'role' => 'admin_toko',
            'branch_id' => $branch->id,
        ]);

        // All roles including supervisor can access Feed (/feed) and /blacklist redirects to /feed
        $this->actingAs($supervisor)->get(route('blacklist.index'))->assertRedirect(route('feed.index'));
        $this->actingAs($supervisor)->get(route('feed.index'))->assertOk()->assertSee('Feed');

        $file = \Illuminate\Http\UploadedFile::fake()->image('ktp-bukti.jpg');
        $this->actingAs($supervisor)->post(route('feed.store'), [
            'subject_name' => 'Terlapor Test',
            'subject_phone' => '08123456789',
            'body' => 'Kabur bawa unit tanpa kabar',
            'files' => [$file],
        ])->assertRedirect(route('feed.index'));

        $supPost = \App\Models\BlacklistPost::where('subject_name', 'Terlapor Test')->firstOrFail();
        $this->assertCount(1, $supPost->attachments);
        $this->assertSame('Supervisor Solo', $supPost->author_name);

        $att = $supPost->attachments->first();
        $this->actingAs($adminToko)->get(route('feed.attachment', $att))->assertOk();

        // Admin Toko can post caption-only and comment on supervisor post
        $this->actingAs($adminToko)->post(route('feed.store'), [
            'body' => 'Catatan singkat tanpa lampiran',
        ])->assertRedirect(route('feed.index'));
        $adminPost = \App\Models\BlacklistPost::where('body', 'Catatan singkat tanpa lampiran')->firstOrFail();

        $this->actingAs($adminToko)->post(route('feed.comments.store', $supPost), [
            'body' => 'Komentar dari admin toko',
        ])->assertRedirect();
        $adminComment = $supPost->comments()->firstOrFail();

        // Non-owner cannot delete someone else's post or comment
        $this->actingAs($adminToko)->delete(route('feed.destroy', $supPost))->assertForbidden();
        $this->actingAs($supervisor)->delete(route('feed.comments.destroy', $adminComment))->assertForbidden();

        // Non-owner CAN delete their own post/comment
        $this->actingAs($adminToko)->delete(route('feed.destroy', $adminPost))->assertRedirect();
        $this->assertDatabaseMissing('blacklist_posts', ['id' => $adminPost->id]);

        // Owner CAN delete anyone's comment and post
        $this->actingAs($owner)->delete(route('feed.comments.destroy', $adminComment))->assertRedirect();
        $this->actingAs($owner)->delete(route('feed.destroy', $supPost))->assertRedirect();
        $this->assertDatabaseMissing('blacklist_posts', ['id' => $supPost->id]);

        // RentSpace REST API checks (supports both /api/blacklist and /api/feed)
        $this->getJson('/api/feed')->assertUnauthorized();
        $this->getJson('/api/blacklist')->assertUnauthorized();

        $apiCreate = $this->withHeaders(['X-Api-Key' => 'test-blacklist-token'])
            ->postJson('/api/feed', [
                'subject_name' => 'Penipu RentSpace',
                'subject_phone' => '0899999999',
                'body' => 'Diposting dari website RentSpace',
                'author_name' => 'Admin RentSpace',
                'author_role' => 'Partner',
                'author_branch' => 'RentSpace Pusat',
                'source' => 'rentspace',
            ]);
        $apiCreate->assertCreated()->assertJsonPath('data.source', 'rentspace');
        $apiPostId = $apiCreate->json('data.id');

        $this->actingAs($supervisor)->get(route('feed.index'))
            ->assertOk()
            ->assertSee('Penipu RentSpace')
            ->assertSee('RentSpace');

        $this->withHeaders(['Authorization' => 'Bearer test-blacklist-token'])
            ->postJson("/api/blacklist/{$apiPostId}/comments", [
                'body' => 'Update dari RentSpace',
                'author_name' => 'CS RentSpace',
                'source' => 'rentspace',
            ])
            ->assertCreated();

        $this->withHeaders(['Authorization' => 'Bearer test-blacklist-token'])
            ->getJson('/api/blacklist')
            ->assertOk()
            ->assertJsonFragment(['subject_name' => 'Penipu RentSpace']);

        $this->withHeaders(['Authorization' => 'Bearer test-blacklist-token'])
            ->deleteJson("/api/blacklist/{$apiPostId}")
            ->assertOk();
        $this->assertDatabaseMissing('blacklist_posts', ['id' => $apiPostId]);

        // RentSpace external media upload & delete relay
        config()->set('services.rentspace_media.upload_url', 'https://rentspace.example/api/rentalin-media/upload');
        config()->set('services.rentspace_media.delete_url', 'https://rentspace.example/api/rentalin-media/delete');
        config()->set('services.rentspace_media.token', 'test-blacklist-token');

        \Illuminate\Support\Facades\Http::fake([
            'https://rentspace.example/api/rentalin-media/upload' => \Illuminate\Support\Facades\Http::response([
                'url' => 'https://cdn.rentspace.example/blacklist/foto-bukti.jpg',
                'filename' => 'foto-bukti.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 2048,
            ], 201),
            'https://rentspace.example/api/rentalin-media/delete' => \Illuminate\Support\Facades\Http::response(['deleted' => true], 200),
        ]);

        $remoteFile = \Illuminate\Http\UploadedFile::fake()->image('foto-bukti.jpg');
        $this->actingAs($adminToko)->post(route('blacklist.store'), [
            'subject_name' => 'Media RentSpace',
            'body' => 'File tersimpan di RentSpace',
            'files' => [$remoteFile],
        ])->assertRedirect();

        $remotePost = \App\Models\BlacklistPost::where('subject_name', 'Media RentSpace')->firstOrFail();
        $remoteAtt = $remotePost->attachments()->firstOrFail();
        $this->assertSame('rentspace', $remoteAtt->disk);
        $this->assertSame('https://cdn.rentspace.example/blacklist/foto-bukti.jpg', $remoteAtt->url);
        $this->actingAs($adminToko)->get(route('blacklist.attachment', $remoteAtt))
            ->assertRedirect('https://cdn.rentspace.example/blacklist/foto-bukti.jpg');

        $this->actingAs($owner)->delete(route('blacklist.destroy', $remotePost))->assertRedirect();
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://rentspace.example/api/rentalin-media/delete');
    }

    public function test_attendance_schedule_zero_tolerance_and_apps_script_sync(): void
    {
        $branch = \App\Models\Branch::create(['name' => 'Kroya', 'code' => 'KRY', 'is_active' => true]);

        $owner = \App\Models\User::create([
            'name' => 'Owner Kroya',
            'email' => 'owner-att@rentalin.test',
            'password' => 'password',
            'role' => 'owner',
            'all_branches' => true,
        ]);
        $staff = \App\Models\User::create([
            'name' => 'Kasir Kroya',
            'email' => 'staff-att@rentalin.test',
            'password' => 'password',
            'role' => 'admin_toko',
            'branch_id' => $branch->id,
        ]);

        // Non-owner cannot open or save attendance settings
        $this->actingAs($staff)->get(route('settings.index', ['tab' => 'absensi']))->assertForbidden();
        $this->actingAs($staff)->post(route('settings.attendance'), [
            'default_in' => '09:00',
            'default_out' => '21:00',
        ])->assertForbidden();

        // Owner sets default hours, Apps Script URL, and custom schedule for staff
        $scriptUrl = 'https://script.google.com/macros/s/demo-absen/exec';
        $this->actingAs($owner)->post(route('settings.attendance'), [
            'default_in' => '09:00',
            'default_out' => '21:00',
            'apps_script_url' => $scriptUrl,
            'user_in' => [$staff->id => '08:30'],
            'user_out' => [$staff->id => '17:30'],
        ])->assertRedirect(route('settings.index', ['tab' => 'absensi']));

        $staff->refresh();
        $this->assertSame('08:30', $staff->effectiveAttendanceIn());
        $this->assertSame('17:30', $staff->effectiveAttendanceOut());
        $this->assertSame('09:00', $owner->effectiveAttendanceIn());

        $this->actingAs($staff)->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('Absen Masuk')
            ->assertSee('08:30');

        \Illuminate\Support\Facades\Http::fake([
            $scriptUrl => \Illuminate\Support\Facades\Http::response([
                'ok' => true,
                'photo_url' => 'https://drive.google.com/file/d/abc123/view',
            ], 200),
        ]);

        $dummyB64 = 'data:image/jpeg;base64,'.base64_encode('fake-jpeg-bytes');

        // Zero tolerance: 08:30:01 is Telat 1 mnt
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-29 08:30:01', 'Asia/Jakarta'));
        $this->actingAs($staff)->post(route('attendance.store'), [
            'type' => 'in',
            'latitude' => -7.4245,
            'longitude' => 109.2302,
            'location_text' => 'Purwokerto Selatan',
            'photo_base64' => $dummyB64,
        ])->assertRedirect(route('attendance.index'));

        $inLog = \App\Models\AttendanceLog::where('user_id', $staff->id)->where('type', 'in')->firstOrFail();
        $this->assertSame('telat', $inLog->status);
        $this->assertSame(1, $inLog->diff_minutes);
        $this->assertSame('https://drive.google.com/file/d/abc123/view', $inLog->photo_url);
        $this->assertTrue($inLog->sheet_synced);

        // Zero tolerance: 17:29:50 is Pulang Awal 1 mnt
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-29 17:29:50', 'Asia/Jakarta'));
        $this->actingAs($staff)->post(route('attendance.store'), [
            'type' => 'out',
            'latitude' => -7.4245,
            'longitude' => 109.2302,
            'location_text' => 'Purwokerto Selatan',
            'photo_base64' => $dummyB64,
        ])->assertRedirect(route('attendance.index'));

        $outLog = \App\Models\AttendanceLog::where('user_id', $staff->id)->where('type', 'out')->firstOrFail();
        $this->assertSame('pulang_awal', $outLog->status);
        $this->assertSame(1, $outLog->diff_minutes);

        \Carbon\Carbon::setTestNow();

        \Illuminate\Support\Facades\Http::assertSentCount(2);

        // Visibility & branch scoping check: Branch B staff + Supervisor scoped to Kroya only
        $branchB = \App\Models\Branch::create(['name' => 'Cilacap', 'code' => 'CLC', 'is_active' => true]);
        $staffB = \App\Models\User::create([
            'name' => 'Kasir Cilacap',
            'email' => 'staffb-att@rentalin.test',
            'password' => 'password',
            'role' => 'admin_toko',
            'branch_id' => $branchB->id,
        ]);
        \App\Models\AttendanceLog::create([
            'user_id' => $staffB->id,
            'branch_id' => $branchB->id,
            'work_date' => '2026-12-29',
            'type' => 'in',
            'scheduled_time' => '09:00',
            'actual_time' => '08:55:00',
            'status' => 'tepat_waktu',
            'diff_minutes' => 0,
            'latitude' => -7.72,
            'longitude' => 109.01,
            'location_text' => 'Cilacap Kota',
            'photo_url' => null,
            'sheet_synced' => true,
        ]);

        $supervisorKroya = \App\Models\User::create([
            'name' => 'Supervisor Kroya',
            'email' => 'sup-att@rentalin.test',
            'password' => 'password',
            'role' => 'supervisor',
        ]);
        $supervisorKroya->branches()->sync([$branch->id]);

        // Owner sees both Kroya and Cilacap logs
        $this->actingAs($owner)->get(route('attendance.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Data Absensi Karyawan')
            ->assertSee('Kasir Kroya')
            ->assertSee('Kasir Cilacap');

        // Supervisor Kroya sees Kroya ONLY (even if tampering ?user_id=staffB)
        $this->actingAs($supervisorKroya)->get(route('attendance.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Kasir Kroya')
            ->assertDontSee('Kasir Cilacap');

        $this->actingAs($supervisorKroya)->get(route('attendance.index', ['from' => '2026-12-01', 'to' => '2026-12-31', 'user_id' => $staffB->id]))
            ->assertOk()
            ->assertDontSee('Kasir Cilacap');

        // Admin Toko only sees own history, never other staff
        $this->actingAs($staffB)->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('Riwayat Absensi Saya')
            ->assertDontSee('Kasir Kroya');
    }

    public function test_calendar_date_snap_unit_ordering_dp_balance_and_safe_top(): void
    {
        Branch::where('code', 'PWT')->update(['qris_static' => $this->staticQris()]);

        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();

        // Tambahkan iPhone XR -> harus muncul sebelum iPhone 11 di kalender
        $xrUnit = Unit::create(['branch_id' => $pwt->id, 'name' => 'iPhone XR Hitam', 'daily_rate' => 60000, 'status' => 'ready']);
        $ip13Unit = Unit::where('name', 'iPhone 13 Pink #2')->firstOrFail();

        // Pesanan mulai jam 12:00 selama 24 jam + DP Rp 50.000 dari total Rp 100.000
        $dayStart = now()->addDays(4)->startOfDay();
        $pickup = $dayStart->copy()->setTime(12, 0);
        $return = $dayStart->copy()->addDay()->setTime(12, 0);

        $this->actingAs($adminPwt)->post(route('bookings.store'), [
            'unit_id' => $ip13Unit->id,
            'customer_name' => 'Bayu DP50',
            'customer_phone' => '081234009988',
            'pickup_at' => $pickup->format('Y-m-d\TH:i'),
            'return_at' => $return->format('Y-m-d\TH:i'),
            'daily_rate' => 100000,
            'dp_amount' => 50000,
        ]);

        $booking = Booking::where('customer_name', 'Bayu DP50')->firstOrFail();
        $this->assertSame(100000, (int) $booking->total_amount);
        $this->assertSame(50000, (int) $booking->dp_amount);
        $this->assertSame(50000, $booking->remainingAmount());

        // QRIS dinamis hanya menagih sisa kurang Rp 50.000
        $dynamic50k = Qris::toDynamic($this->staticQris(), 50000);
        $this->actingAs($adminPwt)->get(route('bookings.pay', $booking))
            ->assertOk()
            ->assertSee('Sudah DP')
            ->assertSee('Kurang Bayar')
            ->assertSee('Rp 50.000')
            ->assertSee($dynamic50k);

        $this->get(route('invoice.public', $booking->invoice_token))
            ->assertOk()
            ->assertSee('Kurang Bayar')
            ->assertSee($dynamic50k);

        // Kalender snap di tanggal penuh (0% offset di tanggal mulai, 28.5714% lebar untuk 2 hari) & unit XR sebelum 11 & topbar safe-area
        $calRes = $this->actingAs($adminPwt)->get(route('bookings.index', ['start' => $dayStart->toDateString()]));
        $calRes->assertOk()
            ->assertSee('ios-topbar', false)
            ->assertSee('DP Rp 50.000')
            ->assertSee('Kurang Rp 50.000')
            ->assertSee('left: calc(0.0000% + 2px); width: calc(28.5714% - 4px);', false);

        $html = $calRes->getContent();
        $posXr = strpos($html, 'iPhone XR Hitam');
        $pos11 = strpos($html, 'iPhone 11 128GB Hitam #1');
        $pos13 = strpos($html, 'iPhone 13 Pink #2');
        $pos15 = strpos($html, 'iPhone 15 Pro Natural');
        $this->assertNotFalse($posXr);
        $this->assertTrue($posXr < $pos11 && $pos11 < $pos13 && $pos13 < $pos15, 'Unit ordering failed on calendar');

        // Owner ACC pelunasan -> tercatat DP 50rb + Pelunasan QRIS 50rb = total 100rb
        $this->actingAs($owner)->post(route('bookings.pay.approve', $booking))->assertRedirect();
        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertDatabaseHas('money_notes', ['booking_id' => $booking->id, 'amount' => 50000, 'payment_method' => 'DP']);
        $this->assertDatabaseHas('money_notes', ['booking_id' => $booking->id, 'amount' => 50000, 'payment_method' => 'QRIS']);
    }
}
