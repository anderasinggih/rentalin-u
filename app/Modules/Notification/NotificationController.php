<?php

namespace App\Modules\Notification;

use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function due(Request $request): JsonResponse
    {
        $user = Auth::user();
        $leadMins = max(5, min(360, (int) $request->query('lead', 60)));
        $now = now();
        $limit = $now->copy()->addMinutes($leadMins);

        $bookings = BranchContext::applyScope(
            Booking::query()->with(['unit', 'branch'])->whereIn('status', ['booked', 'active'])
        )->get();

        $items = [];

        foreach ($bookings as $booking) {
            // 1. Khusus Owner: pengajuan pembayaran QRIS yang menunggu ACC selalu tampil di notifikasi
            if ($user->isOwner() && $booking->status === 'booked' && $booking->payment_status === 'waiting') {
                $reqTime = $booking->payment_requested_at ?? $booking->created_at ?? $now;
                $diffMin = (int) round($now->diffInMinutes($reqTime, false));
                $items[] = [
                    'key' => 'ACC-'.$booking->id,
                    'booking_id' => $booking->id,
                    'type' => 'ACC',
                    'badge_class' => 'badge-warning',
                    'action_type' => 'post',
                    'action_url' => route('bookings.pay.approve', $booking),
                    'action_label' => 'ACC Bayar',
                    'diff_min' => min(0, $diffMin),
                    'customer' => $booking->customer_name,
                    'unit' => ($booking->unit?->name ?? '-').' • Rp '.number_format($booking->total_amount, 0, ',', '.'),
                    'branch' => $booking->branch?->name ?? '',
                    'schedule' => 'Menunggu ACC',
                ];

                continue;
            }

            // 2. Pengingat jadwal pengambilan
            if ($booking->status === 'booked' && $booking->pickup_at->lte($limit) && $booking->pickup_at->gte($now->copy()->subHours(4))) {
                $diffMin = (int) round($now->diffInMinutes($booking->pickup_at, false));

                if ($booking->payment_status === 'paid') {
                    $items[] = [
                        'key' => 'P-'.$booking->id,
                        'booking_id' => $booking->id,
                        'type' => 'Ambil',
                        'badge_class' => 'badge-success',
                        'action_type' => 'patch_status',
                        'action_url' => route('bookings.status', $booking),
                        'next_status' => 'active',
                        'action_label' => 'Diambil',
                        'diff_min' => $diffMin,
                        'customer' => $booking->customer_name,
                        'unit' => $booking->unit?->name ?? '-',
                        'branch' => $booking->branch?->name ?? '',
                        'schedule' => $booking->pickup_at->format('d M, H:i'),
                    ];
                } else {
                    // Belum lunas -> arahkan ke halaman pembayaran, jangan tampilkan tombol Diambil
                    $items[] = [
                        'key' => 'PAY-'.$booking->id,
                        'booking_id' => $booking->id,
                        'type' => $booking->payment_status === 'waiting' ? 'Tunggu ACC' : 'Belum Bayar',
                        'badge_class' => $booking->payment_status === 'waiting' ? 'badge-warning' : 'badge-error',
                        'action_type' => 'link',
                        'action_url' => route('bookings.pay', $booking),
                        'action_label' => $booking->payment_status === 'waiting' ? 'Detail' : 'Bayar QRIS',
                        'diff_min' => $diffMin,
                        'customer' => $booking->customer_name,
                        'unit' => $booking->unit?->name ?? '-',
                        'branch' => $booking->branch?->name ?? '',
                        'schedule' => $booking->pickup_at->format('d M, H:i'),
                    ];
                }
            }

            // 3. Pengingat jadwal pengembalian (hanya pesanan yang sudah diambil / active)
            if ($booking->status === 'active' && $booking->return_at->lte($limit)) {
                $diffMin = (int) round($now->diffInMinutes($booking->return_at, false));
                $items[] = [
                    'key' => 'R-'.$booking->id,
                    'booking_id' => $booking->id,
                    'type' => 'Kembali',
                    'badge_class' => 'badge-error',
                    'action_type' => 'patch_status',
                    'action_url' => route('bookings.status', $booking),
                    'next_status' => 'returned',
                    'action_label' => 'Kembali',
                    'diff_min' => $diffMin,
                    'customer' => $booking->customer_name,
                    'unit' => $booking->unit?->name ?? '-',
                    'branch' => $booking->branch?->name ?? '',
                    'schedule' => $booking->return_at->format('d M, H:i'),
                ];
            }
        }

        usort($items, fn ($a, $b) => $a['diff_min'] <=> $b['diff_min']);

        return response()->json(['items' => $items]);
    }
}
