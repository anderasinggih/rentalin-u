<?php

namespace App\Modules\Admin;

use App\Core\ActivityRecorder;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\CustomerProfile;
use App\Models\MoneyNote;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $month = (string) $request->query('month', now()->format('Y-m'));
        try {
            $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $monthStart = now()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth();

        $branchQuery = trim((string) $request->query('bq', ''));
        $billingFilter = (string) $request->query('bs', 'all');

        $branches = Branch::query()
            ->with(['assignedOwners:id,name,email'])
            ->withCount(['units', 'users'])
            ->orderBy('name')
            ->get();

        $monthBookings = Booking::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('pickup_at', [$monthStart, $monthEnd])
            ->get();

        $monthNotes = MoneyNote::query()
            ->where('type', 'income')
            ->whereBetween('trans_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get();

        $lastBookingByBranch = Booking::query()
            ->selectRaw('branch_id, MAX(created_at) as last_at')
            ->groupBy('branch_id')
            ->pluck('last_at', 'branch_id');

        $lastActivityByBranch = ActivityLog::query()
            ->whereNotNull('branch_id')
            ->selectRaw('branch_id, MAX(created_at) as last_at')
            ->groupBy('branch_id')
            ->pluck('last_at', 'branch_id');

        $branchRows = $branches->map(function (Branch $branch) use ($monthBookings, $monthNotes, $lastBookingByBranch, $lastActivityByBranch) {
            $bOrders = $monthBookings->where('branch_id', $branch->id);
            $bIncome = (int) $monthNotes->where('branch_id', $branch->id)->sum('amount');
            $lastOrderAt = $lastBookingByBranch->get($branch->id);
            $lastLogAt = $lastActivityByBranch->get($branch->id);

            $lastActive = collect([$lastOrderAt, $lastLogAt])
                ->filter()
                ->map(fn ($dt) => Carbon::parse($dt))
                ->sortDesc()
                ->first();

            $isOverdue = $branch->next_billing_at && $branch->next_billing_at->isPast() && $branch->billing_status !== 'suspended';

            return [
                'branch' => $branch,
                'orders' => $bOrders->count(),
                'gmv' => (int) $bOrders->sum('total_amount'),
                'income' => $bIncome,
                'last_active' => $lastActive,
                'is_idle' => $lastActive ? $lastActive->lt(now()->subDays(7)) : true,
                'is_overdue' => $isOverdue,
                'owners' => $branch->assignedOwners->pluck('name')->implode(', '),
            ];
        });

        $mrr = (int) $branches->where('is_active', true)->sum('monthly_fee');
        $activeBranchCount = $branches->where('is_active', true)->count();
        $dueOrSuspendedCount = $branchRows->filter(fn ($r) => $r['is_overdue'] || in_array($r['branch']->billing_status, ['due', 'suspended'], true) || ! $r['branch']->is_active)->count();

        $filteredBranches = $branchRows->filter(function (array $row) use ($branchQuery, $billingFilter) {
            /** @var Branch $br */
            $br = $row['branch'];
            if ($branchQuery !== '') {
                $hay = mb_strtolower($br->name.' '.$br->code.' '.$br->pic_name.' '.$br->pic_phone.' '.$br->crm_notes);
                if (! str_contains($hay, mb_strtolower($branchQuery))) {
                    return false;
                }
            }
            if ($billingFilter !== 'all') {
                if ($billingFilter === 'overdue') {
                    return $row['is_overdue'] || $br->billing_status === 'due';
                }

                return $br->billing_status === $billingFilter;
            }

            return true;
        })->values();

        // CRM Profiling Penyewa (agregasi lintas cabang)
        $custQuery = trim((string) $request->query('cq', ''));
        $custSegment = (string) $request->query('cs', 'all');
        $custBranch = is_numeric($request->query('cb')) ? (int) $request->query('cb') : null;

        $savedProfiles = CustomerProfile::query()->get()->keyBy('identifier');
        $allBookings = Booking::query()
            ->with(['branch:id,name,code', 'unit:id,name'])
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('pickup_at')
            ->get();

        $customerGroups = [];
        foreach ($allBookings as $b) {
            $id = CustomerProfile::normalizeIdentifier($b->customer_phone, $b->customer_name);
            if (! isset($customerGroups[$id])) {
                $customerGroups[$id] = [
                    'identifier' => $id,
                    'name' => $b->customer_name,
                    'phone' => $b->customer_phone,
                    'orders' => 0,
                    'total_spend' => 0,
                    'unpaid' => 0,
                    'last_rent_at' => $b->pickup_at,
                    'branch_ids' => [],
                    'branches' => [],
                    'units' => [],
                ];
            }

            $g = &$customerGroups[$id];
            $g['orders']++;
            $g['total_spend'] += (int) $b->total_amount;
            if ($b->payment_status !== 'paid') {
                $g['unpaid']++;
            }
            if (! $g['phone'] && $b->customer_phone) {
                $g['phone'] = $b->customer_phone;
            }
            if ($b->branch) {
                $g['branch_ids'][$b->branch_id] = true;
                $g['branches'][$b->branch->name] = ($g['branches'][$b->branch->name] ?? 0) + 1;
            }
            if ($b->unit) {
                $g['units'][$b->unit->name] = ($g['units'][$b->unit->name] ?? 0) + 1;
            }
            unset($g);
        }

        $customers = collect($customerGroups)->map(function (array $g) use ($savedProfiles) {
            $prof = $savedProfiles->get($g['identifier']);
            arsort($g['units']);
            arsort($g['branches']);

            return [
                'identifier' => $g['identifier'],
                'name' => $prof?->display_name ?: $g['name'],
                'phone' => $prof?->phone ?: $g['phone'],
                'wa_url' => CustomerProfile::waUrl($prof?->phone ?: $g['phone'], $prof?->display_name ?: $g['name']),
                'segment' => $prof?->segment ?? 'reguler',
                'notes' => $prof?->notes,
                'orders' => $g['orders'],
                'total_spend' => $g['total_spend'],
                'unpaid' => $g['unpaid'],
                'last_rent_at' => $g['last_rent_at'],
                'branch_ids' => array_keys($g['branch_ids']),
                'branches_label' => implode(', ', array_keys($g['branches'])) ?: '-',
                'top_unit' => array_key_first($g['units']) ?? '-',
            ];
        })->sortByDesc('total_spend')->values();

        $totalCustomers = $customers->count();
        $repeatCustomers = $customers->where('orders', '>=', 2)->count();

        $filteredCustomers = $customers->filter(function (array $c) use ($custQuery, $custSegment, $custBranch) {
            if ($custQuery !== '') {
                $hay = mb_strtolower($c['name'].' '.($c['phone'] ?? '').' '.($c['notes'] ?? '').' '.$c['top_unit']);
                if (! str_contains($hay, mb_strtolower($custQuery))) {
                    return false;
                }
            }
            if ($custSegment !== 'all' && $c['segment'] !== $custSegment) {
                return false;
            }
            if ($custBranch !== null && ! in_array($custBranch, $c['branch_ids'], true)) {
                return false;
            }

            return true;
        })->values();

        return view('admin.analytics', [
            'month' => $month,
            'branchQuery' => $branchQuery,
            'billingFilter' => $billingFilter,
            'branches' => $branches,
            'branchRows' => $filteredBranches,
            'activeBranchCount' => $activeBranchCount,
            'totalBranchCount' => $branches->count(),
            'dueOrSuspendedCount' => $dueOrSuspendedCount,
            'mrr' => $mrr,
            'platformOrders' => $monthBookings->count(),
            'platformGmv' => (int) $monthBookings->sum('total_amount'),
            'platformIncome' => (int) $monthNotes->sum('amount'),
            'totalCustomers' => $totalCustomers,
            'repeatCustomers' => $repeatCustomers,
            'custQuery' => $custQuery,
            'custSegment' => $custSegment,
            'custBranch' => $custBranch,
            'customers' => $filteredCustomers,
        ]);
    }

    public function updateBranchCrm(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validate([
            'pic_name' => ['nullable', 'string', 'max:120'],
            'pic_phone' => ['nullable', 'string', 'max:30'],
            'monthly_fee' => ['required', 'integer', 'min:0'],
            'billing_status' => ['required', 'in:trial,active,due,suspended'],
            'next_billing_at' => ['nullable', 'date'],
            'crm_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $nextActive = $data['billing_status'] === 'suspended' ? false : ($branch->billing_status === 'suspended' ? true : $branch->is_active);

        $branch->update([
            'pic_name' => $data['pic_name'] ? trim($data['pic_name']) : null,
            'pic_phone' => $data['pic_phone'] ? trim($data['pic_phone']) : null,
            'monthly_fee' => (int) $data['monthly_fee'],
            'billing_status' => $data['billing_status'],
            'next_billing_at' => $data['next_billing_at'] ?? null,
            'crm_notes' => $data['crm_notes'] ? trim($data['crm_notes']) : null,
            'is_active' => $nextActive,
        ]);

        ActivityRecorder::record('admin.branch_crm', "Memperbarui CRM klien cabang {$branch->name} ({$branch->billing_status})", $branch->id);

        return redirect()->route('admin.analytics')->with('status', "CRM cabang {$branch->name} disimpan.");
    }

    public function renewBranch(Branch $branch): RedirectResponse
    {
        $base = $branch->next_billing_at && $branch->next_billing_at->isFuture()
            ? $branch->next_billing_at
            : now();

        $nextDue = $base->copy()->addMonth()->toDateString();

        $branch->update([
            'billing_status' => 'active',
            'is_active' => true,
            'next_billing_at' => $nextDue,
        ]);

        ActivityRecorder::record('admin.branch_renew', "Perpanjang langganan cabang {$branch->name} s/d {$nextDue}", $branch->id);

        return redirect()->route('admin.analytics')->with('status', "Langganan cabang {$branch->name} diperpanjang sampai {$nextDue}.");
    }

    public function upsertCustomerProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:160'],
            'display_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'segment' => ['required', 'in:reguler,vip,watchlist'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        CustomerProfile::query()->updateOrCreate(
            ['identifier' => $data['identifier']],
            [
                'display_name' => trim($data['display_name']),
                'phone' => $data['phone'] ? trim($data['phone']) : null,
                'segment' => $data['segment'],
                'notes' => $data['notes'] ? trim($data['notes']) : null,
                'updated_by' => Auth::id(),
            ]
        );

        ActivityRecorder::record('admin.customer_crm', "Memperbarui profil CRM penyewa {$data['display_name']} ({$data['segment']})", null);

        return redirect()->route('admin.analytics')->with('status', "Profil penyewa {$data['display_name']} disimpan.");
    }
}
