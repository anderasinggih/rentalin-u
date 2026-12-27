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

            return back()->withErrors(['email' => 'Cabang Anda sedang dinonaktifkan. Hubungi Owner.'])->onlyInput('email');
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
        $branchId = $request->input('branch_id');
        session(['owner_branch_id' => is_numeric($branchId) ? (int) $branchId : null]);

        return back();
    }

    public function storeBranch(Request $request): RedirectResponse
    {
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
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', 'in:owner,admin_toko'],
            'branch_id' => ['nullable', 'exists:branches,id'],
        ]);

        $branchId = $data['role'] === 'owner' ? null : (int) $data['branch_id'];
        if ($data['role'] === 'admin_toko' && ! $branchId) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])->withErrors(['branch_id' => 'Admin Toko wajib terasosiasi ke cabang.']);
        }

        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
            'role' => $data['role'],
            'branch_id' => $branchId,
        ]);

        $branchName = $user->branch?->name ?? 'Semua Cabang';
        ActivityRecorder::record('user.created', "Membuat akun {$user->name} ({$user->role} - {$branchName})", $branchId);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$user->name} berhasil dibuat.");
    }

    public function destroyUser(User $user): RedirectResponse
    {
        if ((int) $user->id === (int) Auth::id()) {
            return redirect()->route('settings.index', ['tab' => 'cabang'])
                ->withErrors(['user' => 'Tidak bisa menghapus akun Anda sendiri yang sedang digunakan.']);
        }

        $name = $user->name;
        $email = $user->email;
        $ownerId = (int) Auth::id();

        DB::transaction(function () use ($user, $ownerId) {
            MoneyNote::query()->where('created_by', $user->id)->update(['created_by' => $ownerId]);
            Booking::query()->where('created_by', $user->id)->update(['created_by' => $ownerId]);
            $user->delete();
        });

        ActivityRecorder::record('user.deleted', "Menghapus akun {$name} ({$email})", null);

        return redirect()->route('settings.index', ['tab' => 'cabang'])->with('status', "Akun {$name} dihapus.");
    }
}
