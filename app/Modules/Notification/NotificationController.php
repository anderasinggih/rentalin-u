<?php

namespace App\Modules\Notification;

use App\Core\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function due(Request $request): JsonResponse
    {
        $leadMins = max(5, min(360, (int) $request->query('lead', 60)));
        $now = now();
        $limit = $now->copy()->addMinutes($leadMins);

        $bookings = BranchContext::applyScope(
            Booking::query()->with(['unit', 'branch'])->whereIn('status', ['booked', 'active'])
        )->get();

        $items = [];

        foreach ($bookings as $booking) {
            if ($booking->status === 'booked' && $booking->pickup_at->lte($limit) && $booking->pickup_at->gte($now->copy()->subHours(4))) {
                $diffMin = (int) round($now->diffInMinutes($booking->pickup_at, false));
                $items[] = [
                    'key' => 'P-'.$booking->id,
                    'booking_id' => $booking->id,
                    'type' => 'Ambil',
                    'next_status' => 'active',
                    'action_label' => 'Diambil',
                    'diff_min' => $diffMin,
                    'customer' => $booking->customer_name,
                    'unit' => $booking->unit?->name ?? '-',
                    'branch' => $booking->branch?->name ?? '',
                    'schedule' => $booking->pickup_at->format('d M, H:i'),
                    'status_url' => route('bookings.status', $booking),
                ];
            }

            if ($booking->status === 'active' && $booking->return_at->lte($limit)) {
                $diffMin = (int) round($now->diffInMinutes($booking->return_at, false));
                $items[] = [
                    'key' => 'R-'.$booking->id,
                    'booking_id' => $booking->id,
                    'type' => 'Kembali',
                    'next_status' => 'returned',
                    'action_label' => 'Kembali',
                    'diff_min' => $diffMin,
                    'customer' => $booking->customer_name,
                    'unit' => $booking->unit?->name ?? '-',
                    'branch' => $booking->branch?->name ?? '',
                    'schedule' => $booking->return_at->format('d M, H:i'),
                    'status_url' => route('bookings.status', $booking),
                ];
            }
        }

        usort($items, fn ($a, $b) => $a['diff_min'] <=> $b['diff_min']);

        return response()->json(['items' => $items]);
    }
}
