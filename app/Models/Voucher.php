<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'discount_type', 'discount_value', 'max_discount',
    'min_duration_hours', 'quota', 'used_count', 'starts_at', 'ends_at',
    'apply_all_branches', 'is_active',
])]
class Voucher extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'apply_all_branches' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_voucher');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function appliesToBranch(int $branchId): bool
    {
        if ($this->apply_all_branches) {
            return true;
        }

        return $this->branches->contains('id', $branchId);
    }

    public function valueLabel(): string
    {
        if ($this->discount_type === 'fixed') {
            return 'Potongan Rp '.number_format($this->discount_value, 0, ',', '.');
        }
        if ($this->discount_type === 'percent') {
            $max = $this->max_discount ? ' (maks Rp '.number_format($this->max_discount, 0, ',', '.').')' : '';

            return "Diskon {$this->discount_value}%{$max}";
        }

        return "Gratis {$this->discount_value} jam";
    }

    public function calculateDiscount(int $subtotal, int $dailyRate, int $hours): int
    {
        if (! $this->is_active) {
            return 0;
        }
        if ($this->quota !== null && $this->used_count >= $this->quota) {
            return 0;
        }
        if ($this->min_duration_hours && $hours < $this->min_duration_hours) {
            return 0;
        }

        if ($this->discount_type === 'fixed') {
            return min($subtotal, (int) $this->discount_value);
        }

        if ($this->discount_type === 'percent') {
            $disc = (int) round($subtotal * ($this->discount_value / 100));

            return $this->max_discount ? min($disc, (int) $this->max_discount) : $disc;
        }

        $freeHours = min($hours, (int) $this->discount_value);

        return (int) (round((($dailyRate / 24) * $freeHours) / 500) * 500);
    }
}
