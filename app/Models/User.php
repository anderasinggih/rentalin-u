<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['branch_id', 'name', 'email', 'password', 'role', 'all_branches', 'attendance_in_time', 'attendance_out_time'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'all_branches' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user');
    }

    public function isAdministrator(): bool
    {
        return $this->role === 'administrator';
    }

    /**
     * Hak manajerial (Owner klien dan Administrator platform).
     */
    public function isOwner(): bool
    {
        return in_array($this->role, ['administrator', 'owner'], true);
    }

    public function isSupervisor(): bool
    {
        return $this->role === 'supervisor';
    }

    public function isAdminToko(): bool
    {
        return $this->role === 'admin_toko';
    }

    /**
     * Role yang bisa mengakses filter lintas cabang (Owner, Administrator, Supervisor).
     */
    public function hasBranchScopeSwitcher(): bool
    {
        return $this->isOwner() || $this->isSupervisor();
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'administrator' => 'Administrator',
            'owner' => 'Owner',
            'supervisor' => 'Supervisor',
            default => 'Admin Toko',
        };
    }

    public function hasAllBranches(): bool
    {
        if ($this->isAdministrator()) {
            return true;
        }

        if ($this->isOwner() || $this->isSupervisor()) {
            return (bool) $this->all_branches;
        }

        return false;
    }

    /**
     * Daftar ID cabang yang boleh diakses user.
     * null berarti bebas mengakses seluruh cabang.
     *
     * @return array<int>|null
     */
    public function accessibleBranchIds(): ?array
    {
        if ($this->hasAllBranches()) {
            return null;
        }

        if ($this->isOwner() || $this->isSupervisor()) {
            return $this->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
        }

        return $this->branch_id ? [(int) $this->branch_id] : [];
    }

    public function canAccessBranch(int $branchId): bool
    {
        $ids = $this->accessibleBranchIds();

        return $ids === null || in_array($branchId, $ids, true);
    }

    public function effectiveAttendanceIn(): string
    {
        return $this->attendance_in_time ?: (Setting::get('attendance.default_in', '09:00') ?: '09:00');
    }

    public function effectiveAttendanceOut(): string
    {
        return $this->attendance_out_time ?: (Setting::get('attendance.default_out', '21:00') ?: '21:00');
    }
}
