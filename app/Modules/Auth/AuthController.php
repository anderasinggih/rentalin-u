<?php

namespace App\Modules\Auth;

use App\Core\ActivityRecorder;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\MoneyNote;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('bookings.index');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email atau password salah.'])->onlyInput('email');
        }

        if (Auth::user()->isAdminToko() && Auth::user()->branch && ! Auth::user()->branch->is_active) {
            Auth::logout();

            return back()->withErrors(['email' => 'Cabang Anda sedang dinonaktifkan. Hubungi Administrator.'])->onlyInput('email');
        }

        if (($user = Auth::user())->isOwner() && ! $user->hasAllBranches() && $user->branches()->exists() && ! $user->branches()->where('is_active', true)->exists()) {
            Auth::logout();

            return back()->withErrors(['email' => 'Semua cabang akun Anda sedang dinonaktifkan. Hubungi Administrator.'])->onlyInput('email');
        }

        if ($user->isSupervisor() && ! $user->hasAllBranches() && $user->branches()->exists() && ! $user->branches()->where('is_active', true)->exists()) {
            Auth::logout();

            return back()->withErrors(['email' => 'Semua cabang akun Anda sedang dinonaktifkan. Hubungi Owner.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        ActivityRecorder::record('auth.login', Auth::user()->name.' masuk ke dashboard', Auth::user()->branch_id);

        return redirect()->intended(route('bookings.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function switchBranch(Request $request): RedirectResponse
    {
        if (! Auth::user()->hasBranchScopeSwitcher()) {
            abort(403);
        }

        $branchId = $request->input('branch_id');

        if (is_numeric($branchId)) {
            $id = (int) $branchId;
            if (! Auth::user()->canAccessBranch($id)) {
                abort(403, 'Cabang tidak termasuk dalam akses akun Anda.');
            }
            session(['owner_branch_id' => $id]);
        } else {
            session(['owner_branch_id' => null]);
        }

        return back();
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        if (! Auth::user()->isAdministrator()) {
            abort(403, 'Hanya Administrator yang dapat menambah cabang.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:16', 'unique:branches,code'],
        ]);

        $branch = Branch::create([
            'name' => trim($data['name']),
            'code' => strtoupper(trim($data['code'])),
            'is_active' => true,
        ]);

        ActivityRecorder::record('branch.created', "Menambah cabang baru: {$branch->name} ({$branch->code})", $branch->id);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Cabang {$branch->name} ditambahkan.");
    }

    public function updateBranch(Request $request, Branch $branch): RedirectResponse
    {
        if (! Auth::user()->canAccessBranch($branch->id)) {
            abort(403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:16', 'unique:branches,code,'.$branch->id],
        ]);

        $branch->update([
            'name' => trim($data['name']),
            'code' => strtoupper(trim($data['code'])),
        ]);

        ActivityRecorder::record('branch.updated', "Mengubah data cabang {$branch->name} ({$branch->code})", $branch->id);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Cabang {$branch->name} diperbarui.");
    }

    public function toggleBranch(Branch $branch): RedirectResponse
    {
        if (! Auth::user()->isAdministrator()) {
            abort(403, 'Hanya Administrator yang dapat mengaktifkan atau menonaktifkan cabang.');
        }

        if ($branch->is_active && Branch::query()->where('is_active', true)->count() <= 1) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])
                ->withErrors(['branch' => 'Minimal harus ada 1 cabang aktif.']);
        }

        $branch->update(['is_active' => ! $branch->is_active]);
        $state = $branch->is_active ? 'diaktifkan' : 'dinonaktifkan';

        ActivityRecorder::record('branch.toggled', "Cabang {$branch->name} {$state}", $branch->id);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Cabang {$branch->name} {$state}.");
    }

    public function destroyBranch(Branch $branch): RedirectResponse
    {
        if (! Auth::user()->isAdministrator()) {
            abort(403, 'Hanya Administrator yang dapat menghapus cabang.');
        }

        if (Branch::query()->count() <= 1) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])
                ->withErrors(['branch' => 'Minimal harus tersisa 1 cabang aktif.']);
        }

        $name = $branch->name;
        $code = $branch->code;
        $ownerId = (int) Auth::id();

        if ((int) session('owner_branch_id') === (int) $branch->id) {
            session()->forget('owner_branch_id');
        }

        DB::transaction(function () use ($branch, $ownerId) {
            $branchUserIds = $branch->users()
                ->where('id', '!=', $ownerId)
                ->where('role', '!=', 'owner')
                ->pluck('id');

            $branch->moneyNotes()->delete();
            $branch->bookings()->delete();
            $branch->units()->delete();

            if ($branchUserIds->isNotEmpty()) {
                MoneyNote::query()->whereIn('created_by', $branchUserIds)->update(['created_by' => $ownerId]);
                Booking::query()->whereIn('created_by', $branchUserIds)->update(['created_by' => $ownerId]);
                User::query()->whereIn('id', $branchUserIds)->delete();
            }

            User::query()->where('branch_id', $branch->id)->update(['branch_id' => null]);
            $branch->delete();
        });

        ActivityRecorder::record('branch.deleted', "Menghapus cabang {$name} ({$code})", null);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Cabang {$name} berhasil dihapus.");
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $actor = Auth::user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', 'in:administrator,owner,supervisor,admin_toko'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'all_branches' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        if ($data['role'] === 'administrator') {
            if (! $actor->isAdministrator()) {
                abort(403, 'Hanya Administrator yang dapat membuat akun Administrator.');
            }

            $user = User::create([
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'password' => $data['password'],
                'role' => 'administrator',
                'branch_id' => null,
                'all_branches' => true,
            ]);

            ActivityRecorder::record('user.created', "Membuat akun {$user->name} (administrator)", null);

            return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$user->name} berhasil dibuat.");
        }

        if (! $actor->hasAllBranches() && $data['role'] === 'owner') {
            abort(403, 'Hanya Owner Semua Cabang atau Administrator yang dapat membuat akun Owner.');
        }

        if (in_array($data['role'], ['owner', 'supervisor'], true)) {
            $allBranches = $actor->hasAllBranches() && $request->boolean('all_branches');
            $branchIds = array_values(array_unique(array_map('intval', $data['branch_ids'] ?? [])));

            foreach ($branchIds as $bid) {
                if (! $actor->canAccessBranch($bid)) {
                    abort(403, 'Cabang tidak termasuk dalam akses Anda.');
                }
            }

            if (! $allBranches && empty($branchIds)) {
                return redirect()->route('settings.index', ['tab' => 'cabang'])
                    ->withErrors(['branch_ids' => 'Pilih minimal 1 cabang atau centang Semua Cabang.'])
                    ->withInput();
            }

            $user = User::create([
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'password' => $data['password'],
                'role' => $data['role'],
                'branch_id' => null,
                'all_branches' => $allBranches,
            ]);

            $user->branches()->sync($allBranches ? [] : $branchIds);
            $scopeTxt = $allBranches
                ? 'Semua Cabang'
                : $user->branches()->pluck('name')->implode(', ');

            ActivityRecorder::record('user.created', "Membuat akun {$user->name} ({$data['role']} - {$scopeTxt})", $allBranches ? null : ($branchIds[0] ?? null));

            return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$user->name} berhasil dibuat.");
        }

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : 0;
        if (! $branchId) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])->withErrors(['branch_id' => 'Admin Toko wajib terasosiasi ke cabang.']);
        }
        if (! $actor->canAccessBranch($branchId)) {
            abort(403, 'Cabang tidak termasuk dalam akses Anda.');
        }

        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
            'role' => 'admin_toko',
            'branch_id' => $branchId,
            'all_branches' => false,
        ]);

        $branchName = $user->branch?->name ?? '-';
        ActivityRecorder::record('user.created', "Membuat akun {$user->name} (admin_toko - {$branchName})", $branchId);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$user->name} berhasil dibuat.");
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $actor = Auth::user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'role' => ['required', 'in:administrator,owner,supervisor,admin_toko'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'all_branches' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        if (! $actor->isAdministrator() && ($user->isAdministrator() || $data['role'] === 'administrator')) {
            abort(403, 'Hanya Administrator yang dapat mengelola akun Administrator.');
        }

        if (! $actor->hasAllBranches()) {
            if ($user->isOwner() || $data['role'] === 'owner') {
                abort(403);
            }
            if ($user->isAdminToko() && ! ($user->branch_id && $actor->canAccessBranch($user->branch_id))) {
                abort(403);
            }
            if ($user->isSupervisor()) {
                $targetBranches = $user->branches()->pluck('branches.id');
                if ($user->all_branches || $targetBranches->contains(fn ($id) => ! $actor->canAccessBranch((int) $id))) {
                    abort(403);
                }
            }
        }

        if ((int) $user->id === (int) $actor->id && $user->isAdministrator() && $data['role'] !== 'administrator') {
            return redirect()->route('settings.index', ['tab' => 'cabang'])
                ->withErrors(['role' => 'Tidak bisa menurunkan role Administrator Anda sendiri.']);
        }

        if ((int) $user->id === (int) $actor->id && $user->role === 'owner' && $data['role'] !== 'owner') {
            return redirect()->route('settings.index', ['tab' => 'cabang'])
                ->withErrors(['role' => 'Tidak bisa menurunkan role akun Anda sendiri.']);
        }

        if ($data['role'] === 'administrator') {
            $user->update([
                'name' => trim($data['name']),
                'role' => 'administrator',
                'branch_id' => null,
                'all_branches' => true,
            ]);
            $user->branches()->sync([]);

            ActivityRecorder::record('user.updated', "Memperbarui akun {$user->name} (administrator)", null);

            return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$user->name} diperbarui.");
        }

        if (in_array($data['role'], ['owner', 'supervisor'], true)) {
            $allBranches = $actor->hasAllBranches() && $request->boolean('all_branches');
            $branchIds = array_values(array_unique(array_map('intval', $data['branch_ids'] ?? [])));

            foreach ($branchIds as $bid) {
                if (! $actor->canAccessBranch($bid)) {
                    abort(403);
                }
            }

            if (! $allBranches && empty($branchIds)) {
                return redirect()->route('settings.index', ['tab' => 'cabang'])
                    ->withErrors(['branch_ids' => 'Pilih minimal 1 cabang atau centang Semua Cabang.']);
            }

            $user->update([
                'name' => trim($data['name']),
                'role' => $data['role'],
                'branch_id' => null,
                'all_branches' => $allBranches,
            ]);
            $user->branches()->sync($allBranches ? [] : $branchIds);

            $scopeTxt = $allBranches ? 'Semua Cabang' : $user->branches()->pluck('name')->implode(', ');
            ActivityRecorder::record('user.updated', "Memperbarui akses akun {$user->name} ({$data['role']} - {$scopeTxt})", null);

            return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akses akun {$user->name} diperbarui.");
        }

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : 0;
        if (! $branchId) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])->withErrors(['branch_id' => 'Admin Toko wajib terasosiasi ke cabang.']);
        }
        if (! $actor->canAccessBranch($branchId)) {
            abort(403);
        }

        $user->update([
            'name' => trim($data['name']),
            'role' => 'admin_toko',
            'branch_id' => $branchId,
            'all_branches' => false,
        ]);
        $user->branches()->sync([]);

        ActivityRecorder::record('user.updated', "Memperbarui akun {$user->name} (admin_toko - ".($user->branch?->name ?? '-').')', $branchId);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$user->name} diperbarui.");
    }

    public function destroyUser(User $user): RedirectResponse
    {
        $actor = Auth::user();

        if ((int) $user->id === (int) $actor->id) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])
                ->withErrors(['user' => 'Tidak bisa menghapus akun Anda sendiri yang sedang digunakan.']);
        }

        if (! $actor->isAdministrator() && $user->isAdministrator()) {
            abort(403, 'Hanya Administrator yang dapat menghapus akun Administrator.');
        }

        if (! $actor->hasAllBranches()) {
            if ($user->isOwner()) {
                abort(403);
            }
            if ($user->isAdminToko() && ! ($user->branch_id && $actor->canAccessBranch($user->branch_id))) {
                abort(403);
            }
            if ($user->isSupervisor()) {
                $targetBranches = $user->branches()->pluck('branches.id');
                if ($user->all_branches || $targetBranches->contains(fn ($id) => ! $actor->canAccessBranch((int) $id))) {
                    abort(403);
                }
            }
        }

        $name = $user->name;
        $email = $user->email;
        $ownerId = (int) $actor->id;

        DB::transaction(function () use ($user, $ownerId) {
            MoneyNote::query()->where('created_by', $user->id)->update(['created_by' => $ownerId]);
            Booking::query()->where('created_by', $user->id)->update(['created_by' => $ownerId]);
            $user->delete();
        });

        ActivityRecorder::record('user.deleted', "Menghapus akun {$name} ({$email})", null);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$name} dihapus.");
    }
}
