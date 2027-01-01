<?php

namespace App\Modules\Settings;

use App\Core\ActivityRecorder;
use App\Core\BranchContext;
use App\Core\Qris;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $tab = (string) $request->query('tab', 'unit');

        if (in_array($tab, ['qris', 'cabang', 'absensi'], true) && ! $user->isOwner()) {
            abort(403);
        }

        if (! in_array($tab, ['unit', 'voucher', 'cabang', 'qris', 'absensi'], true)) {
            $tab = 'unit';
        }

        $activeBranchId = BranchContext::activeBranchId($user);

        $unitSearch = trim((string) $request->query('uq', ''));
        $unitStatus = (string) $request->query('us', 'all');
        $unitBranch = $user->hasBranchScopeSwitcher() && is_numeric($request->query('ub')) ? (int) $request->query('ub') : null;
        if ($unitBranch !== null && ! $user->canAccessBranch($unitBranch)) {
            abort(403);
        }

        $unitsQuery = BranchContext::applyScope(
            Unit::query()
                ->with(['branch', 'bookings' => fn ($q) => $q->where('status', 'active')])
                ->orderBy('branch_id')
                ->orderBy('name'),
            'branch_id',
            $user
        );

        $unitTotal = (clone $unitsQuery)->count();

        if ($unitSearch !== '') {
            $unitsQuery->where('name', 'like', "%{$unitSearch}%");
        }
        if ($unitBranch !== null) {
            $unitsQuery->where('branch_id', $unitBranch);
        }
        if ($unitStatus === 'maintenance') {
            $unitsQuery->where('status', 'maintenance');
        } elseif ($unitStatus === 'rented') {
            $unitsQuery->where('status', 'ready')->whereHas('bookings', fn ($q) => $q->where('status', 'active'));
        } elseif ($unitStatus === 'ready') {
            $unitsQuery->where('status', 'ready')->whereDoesntHave('bookings', fn ($q) => $q->where('status', 'active'));
        } else {
            $unitStatus = 'all';
        }

        $units = Unit::sortForDisplay(
            $unitsQuery->get(),
            $user->hasBranchScopeSwitcher() && $activeBranchId === null && $unitBranch === null
        );

        $allowedBranchIds = $user->accessibleBranchIds();
        $vouchersQuery = Voucher::query()->with('branches:id,name,code')->orderByDesc('id');
        if ($activeBranchId !== null) {
            $vouchersQuery->where(function ($q) use ($activeBranchId) {
                $q->where('apply_all_branches', true)
                    ->orWhereHas('branches', fn ($bq) => $bq->where('branches.id', $activeBranchId));
            });
        } elseif ($allowedBranchIds !== null) {
            $vouchersQuery->where(function ($q) use ($allowedBranchIds) {
                $q->where('apply_all_branches', true)
                    ->orWhereHas('branches', fn ($bq) => $bq->whereIn('branches.id', $allowedBranchIds ?: [-1]));
            });
        }

        $branches = BranchContext::accessibleBranchesQuery($user)
            ->withCount(['units', 'bookings', 'users'])
            ->get();

        $qrisBranches = $user->isOwner()
            ? $branches->map(function (Branch $b) {
                $ok = Qris::isValid((string) $b->qris_static);

                return ['branch' => $b, 'ready' => $ok, 'merchant' => $ok ? Qris::merchantName((string) $b->qris_static) : null];
            })
            : collect();

        $users = collect();
        if ($user->isOwner()) {
            $usersQuery = User::query()->with(['branch', 'branches:id,name,code'])->orderBy('role')->orderBy('name');
            if (! $user->isAdministrator()) {
                $usersQuery->where('role', '!=', 'administrator');
            }
            if (! $user->hasAllBranches()) {
                $usersQuery->where(function ($q) use ($user, $allowedBranchIds) {
                    $q->where('id', $user->id)
                        ->orWhere(function ($sub) use ($allowedBranchIds) {
                            $sub->where('role', 'admin_toko')->whereIn('branch_id', $allowedBranchIds ?: [-1]);
                        })
                        ->orWhere(function ($sub) use ($allowedBranchIds) {
                            $sub->where('role', 'supervisor')
                                ->where('all_branches', false)
                                ->whereHas('branches', fn ($bq) => $bq->whereIn('branches.id', $allowedBranchIds ?: [-1]))
                                ->whereDoesntHave('branches', fn ($bq) => $bq->whereNotIn('branches.id', $allowedBranchIds ?: [-1]));
                        });
                });
            }
            $users = $usersQuery->get();
        }

        return view('settings.index', [
            'tab' => $tab,
            'unitTotal' => $unitTotal,
            'units' => $units,
            'unitSearch' => $unitSearch,
            'unitStatus' => $unitStatus,
            'unitBranch' => $unitBranch,
            'vouchers' => $vouchersQuery->get(),
            'branches' => $branches,
            'users' => $users,
            'activeBranchId' => $activeBranchId,
            'qrisBranches' => $qrisBranches,
            'attendanceDefaultIn' => Setting::get('attendance.default_in', '09:00'),
            'attendanceDefaultOut' => Setting::get('attendance.default_out', '21:00'),
            'attendanceAppsScriptUrl' => Setting::get('attendance.apps_script_url', ''),
        ]);
    }

    public function saveAttendance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_in' => ['required', 'date_format:H:i'],
            'default_out' => ['required', 'date_format:H:i'],
            'apps_script_url' => ['nullable', 'url', 'max:500'],
            'user_in' => ['nullable', 'array'],
            'user_in.*' => ['nullable', 'date_format:H:i'],
            'user_out' => ['nullable', 'array'],
            'user_out.*' => ['nullable', 'date_format:H:i'],
        ]);

        Setting::put('attendance.default_in', $data['default_in']);
        Setting::put('attendance.default_out', $data['default_out']);
        Setting::put('attendance.apps_script_url', ! empty($data['apps_script_url']) ? trim($data['apps_script_url']) : null);

        $actor = Auth::user();
        $allowedBranchIds = $actor->accessibleBranchIds();
        $userIn = $data['user_in'] ?? [];
        $userOut = $data['user_out'] ?? [];
        $userIds = array_unique(array_merge(array_keys($userIn), array_keys($userOut)));

        foreach ($userIds as $uid) {
            if (! is_numeric($uid)) {
                continue;
            }
            $target = User::query()->find((int) $uid);
            if (! $target) {
                continue;
            }
            if (! $actor->isAdministrator() && $target->isAdministrator()) {
                continue;
            }
            if ($allowedBranchIds !== null) {
                $targetBranches = $target->accessibleBranchIds();
                if ($targetBranches === null || array_diff($targetBranches, $allowedBranchIds) !== []) {
                    continue;
                }
            }

            $inVal = trim((string) ($userIn[$uid] ?? ''));
            $outVal = trim((string) ($userOut[$uid] ?? ''));
            $target->update([
                'attendance_in_time' => $inVal !== '' ? $inVal : null,
                'attendance_out_time' => $outVal !== '' ? $outVal : null,
            ]);
        }

        ActivityRecorder::record('settings.attendance', "Memperbarui jadwal absensi ({$data['default_in']} - {$data['default_out']})");

        return redirect()
            ->route('settings.index', ['tab' => 'absensi'])
            ->with('status', 'Pengaturan absensi & jam kerja disimpan.');
    }

    public function saveQris(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'qris_payload' => ['required', 'string', 'max:2000'],
        ]);

        $branch = Branch::query()->findOrFail($data['branch_id']);
        if (! Auth::user()->canAccessBranch($branch->id)) {
            abort(403);
        }

        $payload = trim($data['qris_payload']);

        if (! Qris::isValid($payload)) {
            return redirect()
                ->route('settings.index', ['tab' => 'qris'])
                ->withErrors(['qris_payload' => 'Kode QRIS tidak valid (harus diawali 000201 dan CRC benar). Pastikan gambar QRIS statis jelas terbaca.'])
                ->withInput();
        }

        $branch->update(['qris_static' => $payload]);

        ActivityRecorder::record('settings.qris', "Memperbarui QRIS cabang {$branch->name} (".(Qris::merchantName($payload) ?? '-').')', $branch->id);

        return redirect()
            ->route('settings.index', ['tab' => 'qris'])
            ->with('status', "QRIS cabang {$branch->name} disimpan. Pembayaran cabang ini kini memakai QRIS dinamis miliknya.");
    }

    public function deleteQris(Branch $branch): RedirectResponse
    {
        if (! Auth::user()->canAccessBranch($branch->id)) {
            abort(403);
        }

        $branch->update(['qris_static' => null]);

        ActivityRecorder::record('settings.qris', "Menghapus QRIS cabang {$branch->name}", $branch->id);

        return redirect()
            ->route('settings.index', ['tab' => 'qris'])
            ->with('status', "QRIS cabang {$branch->name} dihapus.");
    }
}
