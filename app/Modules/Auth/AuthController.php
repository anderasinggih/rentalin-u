<?php

namespace App\Modules\Auth;

use App\Core\ActivityRecorder;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
}
