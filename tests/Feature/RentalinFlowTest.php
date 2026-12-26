<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\MoneyNote;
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

    public function test_login_and_logout_flow(): void
    {
        $this->post(route('login.attempt'), [
            'email' => 'owner@rentalin.test',
            'password' => 'password',
        ])->assertRedirect(route('bookings.index'));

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

        // Owner sees Recap All Branches and can drill down to a single branch
        $this->actingAs($owner)->get(route('recap.index', ['branch' => 'all']))
            ->assertOk()
            ->assertSee('Total Semua Cabang')
            ->assertSee('Purwokerto')
            ->assertSee('Yogyakarta');

        $pwt = Branch::where('code', 'PWT')->firstOrFail();
        $this->actingAs($owner)->get(route('recap.index', ['branch' => $pwt->id]))
            ->assertOk()
            ->assertSee('Tampilkan Semua Cabang');
    }

    public function test_owner_and_branch_admin_activity_log_isolation_and_search(): void
    {
        $owner = User::where('email', 'owner@rentalin.test')->firstOrFail();
        $adminPwt = User::where('email', 'pwt@rentalin.test')->firstOrFail();

        // Owner sees all activities and can search
        $this->actingAs($owner)->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Dimas Pratama')
            ->assertSee('Alya Kusuma');

        $this->actingAs($owner)->get(route('activity.index', ['q' => 'Alya']))
            ->assertOk()
            ->assertSee('Alya Kusuma')
            ->assertDontSee('Dimas Pratama');

        // Branch admin ONLY sees their own branch activity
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

        // Create Unit & toggle maintenance & delete unused unit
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

        // Deleting a unit that has bookings is blocked (RESTRICT)
        $usedUnit = Unit::where('name', 'iPhone 13 Pink #1')->firstOrFail();
        $this->actingAs($owner)->delete(route('units.destroy', $usedUnit))->assertSessionHasErrors('unit');
        $this->assertDatabaseHas('units', ['id' => $usedUnit->id]);

        // Create Multi-Branch Voucher (Purwokerto + Yogyakarta only)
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

        // Toggle & delete voucher
        $this->actingAs($owner)->patch(route('vouchers.toggle', $voucher))->assertRedirect();
        $this->assertFalse($voucher->fresh()->is_active);
        $this->actingAs($owner)->delete(route('vouchers.destroy', $voucher))->assertRedirect();
        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_booking_voucher_calculation_overlap_invoice_wa_and_finance(): void
    {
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
            'auto_cash' => 1,
            'payment_method' => 'QRIS',
        ])->assertRedirect(route('bookings.index'));

        $booking = Booking::where('customer_name', 'Rina Amelia')->firstOrFail();
        $this->assertSame(200000, (int) $booking->subtotal);
        $this->assertSame(20000, (int) $booking->discount_amount);
        $this->assertSame(180000, (int) $booking->total_amount);

        // Auto-recorded in Money Notes
        $this->assertDatabaseHas('money_notes', ['booking_id' => $booking->id, 'amount' => 180000, 'type' => 'income']);

        // Overlap rejected
        $this->actingAs($adminPwt)->post(route('bookings.store'), [
            'unit_id' => $unit->id,
            'customer_name' => 'Bentrok User',
            'pickup_at' => $pickup->copy()->addHours(2)->format('Y-m-d\TH:i'),
            'return_at' => $return->copy()->subHours(2)->format('Y-m-d\TH:i'),
            'daily_rate' => 100000,
        ])->assertSessionHasErrors('unit_id');

        // Public Invoice URL loads without auth & includes wa.me share
        $this->get(route('invoice.public', $booking->invoice_token))
            ->assertOk()
            ->assertSee('Rina Amelia')
            ->assertSee('https://wa.me/6281299887766');

        // Cross-branch forbidden for admin_toko
        $jogBooking = Booking::where('customer_name', 'Alya Kusuma')->firstOrFail();
        $this->actingAs($adminPwt)->patch(route('bookings.status', $jogBooking), ['status' => 'active'])->assertForbidden();

        $jogNote = MoneyNote::where('branch_id', $jogBooking->branch_id)->firstOrFail();
        $this->actingAs($adminPwt)->delete(route('finance.destroy', $jogNote))->assertForbidden();

        // Finance create & delete on own branch
        $this->actingAs($adminPwt)->post(route('finance.store'), [
            'type' => 'expense',
            'amount' => 15000,
            'payment_method' => 'Tunai',
            'note' => 'Beli lakban packing',
        ])->assertRedirect();

        $note = MoneyNote::where('note', 'Beli lakban packing')->firstOrFail();
        $this->actingAs($adminPwt)->delete(route('finance.destroy', $note))->assertRedirect();
        $this->assertDatabaseMissing('money_notes', ['id' => $note->id]);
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
}
