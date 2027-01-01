<?php

namespace App\Modules\Booking;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Core\Pricing;
use App\Core\Qris;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\MoneyNote;
use App\Models\Unit;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $startParam = $request->query('start');
        try {
            $windowStart = $startParam ? Carbon::parse($startParam)->startOfDay() : now()->subDay()->startOfDay();
        } catch (\Throwable) {
            $windowStart = now()->subDay()->startOfDay();
        }
        $windowEnd = $windowStart->copy()->addDays(7);

        $days = collect(range(0, 6))->map(fn (int $i) => $windowStart->copy()->addDays($i));

        $units = Unit::sortForDisplay(
            BranchContext::applyScope(Unit::query()->with('branch'))->get(),
            $user->hasBranchScopeSwitcher() && BranchContext::activeBranchId($user) === null
        );

        $calendarBookings = BranchContext::applyScope(
            Booking::query()
                ->where('status', '!=', 'cancelled')
                ->where('pickup_at', '<', $windowEnd)
                ->where('return_at', '>', $windowStart)
                ->orderBy('pickup_at')
        )->get()->groupBy('unit_id');

        $statusFilter = $request->query('status', 'open');
        $payFilter = $request->query('pay') === 'waiting' ? 'waiting' : null;
        $search = trim((string) $request->query('q', ''));

        $bookingsQuery = BranchContext::applyScope(
            Booking::query()->with(['branch', 'unit', 'voucher'])
        );

        if ($payFilter === 'waiting') {
            $bookingsQuery->where('payment_status', 'waiting');
        } elseif ($statusFilter === 'open') {
            $bookingsQuery->whereIn('status', ['booked', 'active']);
        } elseif (in_array($statusFilter, ['booked', 'active', 'returned', 'cancelled'], true)) {
            $bookingsQuery->where('status', $statusFilter);
        }

        if ($search !== '') {
            $bookingsQuery->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhereHas('unit', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        }

        $bookings = $bookingsQuery->orderBy('pickup_at')->get();

        $waitingCount = BranchContext::applyScope(
            Booking::query()->where('payment_status', 'waiting')
        )->count();

        $allReadyUnits = Unit::sortForDisplay(
            BranchContext::applyScope(
                Unit::query()->where('status', 'ready')->whereHas('branch', fn ($q) => $q->where('is_active', true))
            )->get(),
            false
        );

        $vouchers = Voucher::query()
            ->with('branches:id,name')
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (Voucher $v) => [
                'id' => $v->id,
                'code' => $v->code,
                'name' => $v->name,
                'discount_type' => $v->discount_type,
                'discount_value' => $v->discount_value,
                'max_discount' => $v->max_discount,
                'min_duration_hours' => $v->min_duration_hours,
                'quota' => $v->quota,
                'used_count' => $v->used_count,
                'apply_all_branches' => $v->apply_all_branches,
                'branch_ids' => $v->branches->pluck('id')->all(),
                'is_multiple' => $v->is_multiple,
                'label' => $v->valueLabel(),
            ]);

        return view('bookings.index', [
            'days' => $days,
            'windowStart' => $windowStart,
            'windowEnd' => $windowEnd,
            'units' => $units,
            'calendarBookings' => $calendarBookings,
            'bookings' => $bookings,
            'statusFilter' => $statusFilter,
            'payFilter' => $payFilter,
            'waitingCount' => $waitingCount,
            'qrisBranchIds' => BranchContext::accessibleBranchesQuery($user)->whereNotNull('qris_static')->get()
                ->filter(fn (Branch $b) => Qris::isValid((string) $b->qris_static))->pluck('id')->values(),
            'search' => $search,
            'readyUnitsJson' => $allReadyUnits->map(fn (Unit $u) => [
                'id' => $u->id,
                'branch_id' => $u->branch_id,
                'name' => $u->name,
                'daily_rate' => $u->daily_rate,
                'half_day_rate' => $u->half_day_rate,
            ])->values(),
            'vouchersJson' => $vouchers->values(),
            'branches' => BranchContext::accessibleBranchesQuery($user, true)->get(),
            'activeBranchId' => BranchContext::activeBranchId($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'voucher_id' => ['nullable', 'exists:vouchers,id'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'pickup_at' => ['required', 'date'],
            'return_at' => ['required', 'date', 'after:pickup_at'],
            'daily_rate' => ['required', 'integer', 'min:0'],
            'half_day_rate' => ['nullable', 'integer', 'min:0'],
            'dp_amount' => ['nullable', 'integer', 'min:0'],
            'raw_text' => ['nullable', 'string'],
        ]);

        $unit = Unit::query()->findOrFail($data['unit_id']);
        $user = Auth::user();

        if (! $user->canAccessBranch($unit->branch_id)) {
            abort(403, 'Unit bukan milik cabang Anda.');
        }

        if ($unit->branch && ! $unit->branch->is_active) {
            return back()->withErrors(['unit_id' => 'Cabang unit ini sedang dinonaktifkan.'])->withInput();
        }

        $pickupAt = Carbon::parse($data['pickup_at']);
        $returnAt = Carbon::parse($data['return_at']);

        // Relational schedule overlap check
        $conflict = Booking::query()
            ->where('unit_id', $unit->id)
            ->whereIn('status', ['booked', 'active'])
            ->where('pickup_at', '<', $returnAt)
            ->where('return_at', '>', $pickupAt)
            ->first();

        if ($conflict) {
            return back()
                ->withErrors(['unit_id' => "Jadwal bentrok dengan pesanan {$conflict->customer_name} ({$conflict->pickup_at->format('d M H:i')} - {$conflict->return_at->format('d M H:i')})."])
                ->withInput();
        }

        $hours = max(1, (int) round($pickupAt->diffInMinutes($returnAt) / 60));
        $dailyRate = (int) $data['daily_rate'];
        $halfDayRate = ! empty($data['half_day_rate']) ? (int) $data['half_day_rate'] : null;
        $subtotal = Pricing::subtotal($hours, $dailyRate, $halfDayRate);
        $discount = 0;
        $appliedVoucher = null;

        if (! empty($data['voucher_id'])) {
            $voucher = Voucher::query()->with('branches:id')->find($data['voucher_id']);
            if ($voucher && $voucher->appliesToBranch($unit->branch_id)) {
                $calc = $voucher->calculateDiscount($subtotal, $dailyRate, $hours);
                if ($calc > 0) {
                    $discount = $calc;
                    $appliedVoucher = $voucher;
                    $voucher->increment('used_count');
                }
            }
        }

        $total = max(0, $subtotal - $discount);
        $dpAmount = min($total, max(0, (int) ($data['dp_amount'] ?? 0)));
        $remaining = max(0, $total - $dpAmount);
        $branchCode = strtolower($unit->branch?->code ?? 'rn');
        $token = 'inv-'.$branchCode.'-'.Str::lower(Str::random(8));

        $initialPayStatus = 'unpaid';
        $paidAt = null;
        $approvedBy = null;
        if ($total === 0) {
            $initialPayStatus = 'paid';
            $paidAt = now();
        } elseif ($remaining === 0) {
            if ($user->isOwner()) {
                $initialPayStatus = 'paid';
                $paidAt = now();
                $approvedBy = $user->id;
            } else {
                $initialPayStatus = 'waiting';
            }
        }

        $booking = Booking::create([
            'invoice_token' => $token,
            'branch_id' => $unit->branch_id,
            'unit_id' => $unit->id,
            'voucher_id' => $appliedVoucher?->id,
            'created_by' => $user->id,
            'customer_name' => trim($data['customer_name']),
            'customer_phone' => ! empty($data['customer_phone']) ? trim($data['customer_phone']) : null,
            'pickup_at' => $pickupAt,
            'return_at' => $returnAt,
            'daily_rate' => $dailyRate,
            'half_day_rate' => $halfDayRate,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'dp_amount' => $dpAmount,
            'total_amount' => $total,
            'status' => 'booked',
            'payment_status' => $initialPayStatus,
            'payment_requested_at' => $initialPayStatus === 'waiting' ? now() : null,
            'paid_at' => $paidAt,
            'approved_by' => $approvedBy,
            'raw_text' => $data['raw_text'] ?? null,
        ]);

        if ($initialPayStatus === 'paid' && $total > 0) {
            MoneyNote::create([
                'branch_id' => $unit->branch_id,
                'booking_id' => $booking->id,
                'created_by' => $user->id,
                'type' => 'income',
                'amount' => $total,
                'payment_method' => 'DP',
                'trans_date' => now()->toDateString(),
                'note' => 'DP Lunas '.$unit->name.' - '.$booking->customer_name,
            ]);
        }

        ActivityRecorder::record(
            'booking.created',
            "Membuat pesanan {$booking->customer_name} ({$unit->name}) total Rp ".number_format($total, 0, ',', '.').($dpAmount > 0 ? ' (DP Rp '.number_format($dpAmount, 0, ',', '.').')' : ''),
            $unit->branch_id
        );

        // Semua sisa pembayaran lewat QRIS dinamis: langsung arahkan ke halaman bayar.
        if ($remaining > 0) {
            return redirect()->route('bookings.pay', $booking)
                ->with('status', "Pesanan {$booking->customer_name} tersimpan. Kurang Rp ".number_format($remaining, 0, ',', '.').' — silakan lanjutkan pembayaran QRIS.');
        }

        return redirect()->route('bookings.index')->with('status', "Pesanan {$booking->customer_name} tersimpan.");
    }

    public function pay(Booking $booking): View
    {
        $this->authorizeBranch($booking);
        $booking->load(['branch', 'unit', 'voucher', 'approver']);

        $static = (string) ($booking->branch?->qris_static ?? '');
        $qrisReady = Qris::isValid($static);
        $payload = null;
        $remaining = $booking->remainingAmount();

        if ($qrisReady && $booking->payment_status !== 'paid' && $remaining > 0) {
            $payload = Qris::toDynamic($static, $remaining);
        }

        return view('bookings.pay', [
            'booking' => $booking,
            'qrisReady' => $qrisReady,
            'qrisPayload' => $payload,
            'merchant' => $qrisReady ? Qris::merchantName($static) : null,
        ]);
    }

    public function requestPayment(Booking $booking): RedirectResponse
    {
        $this->authorizeBranch($booking);

        if ($booking->payment_status !== 'unpaid') {
            return back();
        }

        $booking->update([
            'payment_status' => 'waiting',
            'payment_requested_at' => now(),
        ]);

        $remaining = $booking->remainingAmount();

        ActivityRecorder::record(
            'payment.requested',
            "Mengajukan ACC pembayaran QRIS {$booking->customer_name} (Rp ".number_format($remaining, 0, ',', '.').')',
            $booking->branch_id
        );

        return back()->with('status', 'Pembayaran diajukan, menunggu ACC Owner.');
    }

    public function approvePayment(Booking $booking): RedirectResponse
    {
        $this->authorizeBranch($booking);

        if ($booking->payment_status === 'paid') {
            return back()->with('status', 'Pembayaran sudah berstatus lunas.');
        }

        $booking->loadMissing('unit');
        $remaining = $booking->remainingAmount();

        DB::transaction(function () use ($booking, $remaining) {
            $booking->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
                'approved_by' => Auth::id(),
            ]);

            if ($booking->total_amount > 0 && ! $booking->moneyNotes()->where('type', 'income')->exists()) {
                if ($booking->dp_amount > 0 && $remaining > 0) {
                    MoneyNote::create([
                        'branch_id' => $booking->branch_id,
                        'booking_id' => $booking->id,
                        'created_by' => Auth::id(),
                        'type' => 'income',
                        'amount' => (int) $booking->dp_amount,
                        'payment_method' => 'DP',
                        'trans_date' => now()->toDateString(),
                        'note' => 'DP '.($booking->unit?->name ?? '').' - '.$booking->customer_name,
                    ]);
                    MoneyNote::create([
                        'branch_id' => $booking->branch_id,
                        'booking_id' => $booking->id,
                        'created_by' => Auth::id(),
                        'type' => 'income',
                        'amount' => $remaining,
                        'payment_method' => 'QRIS',
                        'trans_date' => now()->toDateString(),
                        'note' => 'Pelunasan QRIS '.($booking->unit?->name ?? '').' - '.$booking->customer_name,
                    ]);
                } else {
                    MoneyNote::create([
                        'branch_id' => $booking->branch_id,
                        'booking_id' => $booking->id,
                        'created_by' => Auth::id(),
                        'type' => 'income',
                        'amount' => (int) $booking->total_amount,
                        'payment_method' => $booking->dp_amount >= $booking->total_amount ? 'DP' : 'QRIS',
                        'trans_date' => now()->toDateString(),
                        'note' => 'Pembayaran '.($booking->dp_amount >= $booking->total_amount ? 'DP ' : 'QRIS ').($booking->unit?->name ?? '').' - '.$booking->customer_name,
                    ]);
                }
            }
        });

        ActivityRecorder::record(
            'payment.approved',
            "ACC pembayaran QRIS {$booking->customer_name} (Rp ".number_format($remaining > 0 ? $remaining : $booking->total_amount, 0, ',', '.').')',
            $booking->branch_id
        );

        return redirect()->route('bookings.index')
            ->with('status', "Pembayaran {$booking->customer_name} di-ACC dan dicatat ke keuangan. Unit kini siap diambil.");
    }

    public function rejectPayment(Booking $booking): RedirectResponse
    {
        $this->authorizeBranch($booking);

        if ($booking->payment_status !== 'waiting') {
            return back();
        }

        $booking->update([
            'payment_status' => 'unpaid',
            'payment_requested_at' => null,
        ]);

        ActivityRecorder::record(
            'payment.rejected',
            "Menolak pembayaran QRIS {$booking->customer_name}, status kembali Belum Bayar",
            $booking->branch_id
        );

        return back()->with('status', "Pembayaran {$booking->customer_name} ditolak.");
    }

    public function updateStatus(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeBranch($booking);

        $data = $request->validate([
            'status' => ['required', 'in:booked,active,returned,cancelled'],
        ]);

        if (in_array($data['status'], ['active', 'returned'], true) && $booking->payment_status !== 'paid') {
            return back()->withErrors([
                'status' => 'Pembayaran belum di-ACC Owner. Selesaikan pembayaran terlebih dahulu sebelum unit diambil.',
            ]);
        }

        if ($data['status'] === 'returned' && $booking->status !== 'active') {
            return back()->withErrors([
                'status' => 'Unit belum berstatus sedang disewa.',
            ]);
        }

        $booking->update(['status' => $data['status']]);
        $labels = ['booked' => 'Booking', 'active' => 'Sedang Disewa', 'returned' => 'Selesai Dikembalikan', 'cancelled' => 'Dibatalkan'];
        $statusLabel = $labels[$data['status']] ?? $data['status'];

        ActivityRecorder::record(
            'booking.status',
            "Mengubah status pesanan {$booking->customer_name} ({$booking->unit?->name}) menjadi {$statusLabel}",
            $booking->branch_id
        );

        return back()->with('status', "Status {$booking->customer_name} diperbarui ke {$statusLabel}.");
    }

    public function destroy(Booking $booking): RedirectResponse
    {
        $this->authorizeBranch($booking);

        $desc = "Menghapus pesanan {$booking->customer_name} ({$booking->unit?->name})";
        $branchId = $booking->branch_id;
        $booking->delete();

        ActivityRecorder::record('booking.deleted', $desc, $branchId);

        return back()->with('status', 'Pesanan dihapus.');
    }

    public function publicInvoice(string $token): View
    {
        $booking = Booking::query()
            ->with(['branch', 'unit', 'voucher'])
            ->where('invoice_token', $token)
            ->firstOrFail();

        $static = (string) ($booking->branch?->qris_static ?? '');
        $qrisPayload = null;
        $remaining = $booking->remainingAmount();

        if ($booking->payment_status === 'unpaid'
            && $booking->status !== 'cancelled'
            && $remaining > 0
            && Qris::isValid($static)) {
            $qrisPayload = Qris::toDynamic($static, $remaining);
        }

        return view('invoice.show', [
            'booking' => $booking,
            'qrisPayload' => $qrisPayload,
            'merchant' => $qrisPayload ? Qris::merchantName($static) : null,
        ]);
    }

    private function authorizeBranch(Booking $booking): void
    {
        if (! Auth::user()->canAccessBranch($booking->branch_id)) {
            abort(403);
        }
    }
}
